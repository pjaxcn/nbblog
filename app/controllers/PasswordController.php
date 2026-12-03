<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\Mailer;
use Nb\Core\Request;
use Nb\Core\Response;

/**
 * 密码找回（邮箱验证码）
 */
final class PasswordController
{
    /** 发送验证码 */
    public function sendCode(Request $request): Response
    {
        if (!$this->verifyToken($request)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
        }

        $email = trim((string) $request->str('email'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::json(['code' => 1, 'msg' => '请输入正确的邮箱']);
        }

        if (!Mailer::enabled()) {
            return Response::json(['code' => 1, 'msg' => '站点尚未配置邮件服务，请联系站长重置密码']);
        }

        // 统一话术，避免枚举邮箱
        $generic = ['code' => 0, 'msg' => '如果该邮箱已注册，验证码已发送，请查收'];

        $user = DB::table('users')->where('email', $email)->first();

        if ($user === null) {
            return Response::json($generic);
        }

        // 限频：60 秒一次、每小时 5 次
        $recent = DB::table('password_resets')
            ->where('email', $email)
            ->whereRaw('`create_time` > ?', [date('Y-m-d H:i:s', time() - 60)])
            ->first();

        if ($recent !== null) {
            return Response::json(['code' => 1, 'msg' => '验证码发送过于频繁，请 60 秒后再试']);
        }

        $hourly = DB::table('password_resets')
            ->where('email', $email)
            ->whereRaw('`create_time` > ?', [date('Y-m-d H:i:s', time() - 3600)])
            ->count();

        if ($hourly >= 5) {
            return Response::json(['code' => 1, 'msg' => '发送次数过多，请稍后再试']);
        }

        $code = (string) random_int(100000, 999999);

        DB::table('password_resets')->insert([
            'email'       => $email,
            'code'        => $code,
            'ip'          => $request->ip(),
            'used'        => 0,
            'expires_at'  => date('Y-m-d H:i:s', time() + 900),
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        $siteName = (string) setting('site.name', 'nbblog');

        $html = Mailer::wrap('重置密码验证码', '<p style="margin:0 0 12px">你好，' . e((string) ($user['nickname'] ?? $user['username'])) . '：</p>'
            . '<p style="margin:0 0 16px">你正在重置 <strong>' . e($siteName) . '</strong> 的账号密码，验证码如下（15 分钟内有效）：</p>'
            . '<div style="text-align:center;margin:8px 0 18px">'
            . '<span style="display:inline-block;padding:12px 22px;border-radius:10px;background:#f1f5ff;color:#2f5cff;font-size:26px;font-weight:700;letter-spacing:6px">' . e($code) . '</span>'
            . '</div>'
            . '<p style="margin:0;color:#6b7280;font-size:13px">如果这不是你本人的操作，请忽略本邮件，账号密码不会改变。</p>');

        $result = Mailer::send($email, '【' . $siteName . '】重置密码验证码', $html);

        if (!$result['ok']) {
            Log::warning('验证码邮件发送失败', ['email' => $email, 'message' => $result['message']]);

            return Response::json(['code' => 1, 'msg' => '邮件发送失败：' . $result['message']]);
        }

        return Response::json($generic);
    }

    /** 用验证码重置密码 */
    public function reset(Request $request): Response
    {
        if (!$this->verifyToken($request)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
        }

        $email    = trim((string) $request->str('email'));
        $code     = preg_replace('/\D/', '', (string) $request->str('code')) ?? '';
        $password = (string) $request->post('password', '');
        $confirm  = (string) $request->post('password_confirm', '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::json(['code' => 1, 'msg' => '请输入正确的邮箱']);
        }

        if (strlen($code) !== 6) {
            return Response::json(['code' => 1, 'msg' => '请输入 6 位验证码']);
        }

        if (strlen($password) < 6) {
            return Response::json(['code' => 1, 'msg' => '新密码至少 6 位']);
        }

        if ($password !== $confirm) {
            return Response::json(['code' => 1, 'msg' => '两次输入的密码不一致']);
        }

        $row = DB::table('password_resets')
            ->where('email', $email)
            ->where('code', $code)
            ->where('used', 0)
            ->orderBy('id', 'DESC')
            ->first();

        if ($row === null) {
            return Response::json(['code' => 1, 'msg' => '验证码不正确']);
        }

        if (strtotime((string) $row['expires_at']) < time()) {
            return Response::json(['code' => 1, 'msg' => '验证码已过期，请重新获取']);
        }

        $user = DB::table('users')->where('email', $email)->first();

        if ($user === null) {
            return Response::json(['code' => 1, 'msg' => '账号不存在']);
        }

        DB::table('users')->where('id', (int) $user['id'])->update([
            'password'     => password_hash($password, PASSWORD_DEFAULT),
            'auth_version' => (int) ($user['auth_version'] ?? 0) + 1,
            'update_time'  => date('Y-m-d H:i:s'),
        ]);

        DB::table('password_resets')->where('id', (int) $row['id'])->update(['used' => 1]);
        DB::table('password_resets')->where('email', $email)->whereRaw('`expires_at` < ?', [date('Y-m-d H:i:s')])->delete();

        Log::info('通过邮箱重置密码', ['user' => $user['id'], 'ip' => $request->ip()]);

        return Response::json([
            'code' => 0,
            'msg'  => '密码已重置，请使用新密码登录',
        ]);
    }

    private function verifyToken(Request $request): bool
    {
        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        return $token !== '' && hash_equals(csrf_token(), $token);
    }
}
