<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\LoginGuard;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\Str;
use Nb\Core\View;

/**
 * 前台登录 / 注册 / 退出
 */
final class AuthController
{
    public function showLogin(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(url('/me'));
        }

        $next = (string) $request->query('next', '/me');

        // 主题声明了 auth_popup 时不再有独立登录页，跳首页自动弹窗
        if ($this->usesPopup()) {
            return $this->authPopup('login', $next);
        }

        return View::render('auth/login', [
            'title'   => '登录',
            'error'   => '',
            'next'    => $this->safeNext($next),
            'account' => '',
        ], 'auth/layout');
    }

    public function login(Request $request): Response
    {
        $account = $request->str('account');
        $next    = $this->safeNext($request->str('next', '/me'));
        $ajax    = $request->wantsJson();
        $ip      = $request->ip();

        if (!csrf_verify()) {
            return $ajax
                ? Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419)
                : $this->loginFailed('页面已过期，请刷新后重试', $next, $account);
        }

        // 1) 锁定检查（锁定期间密码正确也拒绝）
        $lockedFor = LoginGuard::lockedFor($account, $ip);

        if ($lockedFor > 0) {
            $msg = LoginGuard::lockMessage($lockedFor);
            Log::warning('前台登录被锁定', ['account' => $account, 'ip' => $ip, 'left' => $lockedFor]);

            return $ajax
                ? Response::json(['code' => 1, 'msg' => $msg])
                : $this->loginFailed($msg, $next, $account, true);
        }

        // 2) 失败 3 次后必须过算术题
        $needCaptcha = LoginGuard::needsCaptcha($account, $ip);

        if ($needCaptcha && !login_captcha_verify((string) $request->str('captcha'))) {
            // 验证码错也计数，否则故意不填就永远触发不了锁定
            $count = LoginGuard::fail($account, $ip);
            $msg   = $count >= 5 ? LoginGuard::lockMessage(900) : '验证码不正确，请重新计算';

            return $ajax
                ? Response::json(['code' => 1, 'msg' => $msg])
                : $this->loginFailed($msg, $next, $account, true);
        }

        if (Auth::attempt($account, (string) $request->post('password', ''))) {
            LoginGuard::clear($account, $ip);
            Log::info('前台登录成功', ['account' => $account, 'ip' => $ip]);

            return $ajax
                ? Response::json(['code' => 0, 'msg' => '登录成功', 'next' => url($next)])
                : Response::redirect(url($next));
        }

        $count = LoginGuard::fail($account, $ip);
        $msg   = $count >= 5 ? LoginGuard::lockMessage(900) : '账号或密码错误';

        return $ajax
            ? Response::json(['code' => 1, 'msg' => $msg])
            : $this->loginFailed($msg, $next, $account, $count >= 3);
    }

    public function showRegister(Request $request): Response
    {
        if (Auth::check()) {
            return Response::redirect(url('/me'));
        }

        $next = (string) $request->query('next', '/me');

        // 注册关闭时退回登录
        if ((string) setting('user.register_enabled', '0') !== '1') {
            return $this->usesPopup()
                ? $this->authPopup('login', $next)
                : Response::redirect(url('/login'));
        }

        if ($this->usesPopup()) {
            return $this->authPopup('register', $next);
        }

        return View::render('auth/register', [
            'title'   => '注册',
            'closed'  => false,
            'error'   => '',
            'next'    => $this->safeNext($next),
            'account' => '',
            'email'   => '',
        ], 'auth/layout');
    }

    /** 跳到首页并自动打开登录/注册弹窗 */
    private function authPopup(string $tab, string $next, bool $captcha = false): Response
    {
        $next = $this->safeNext($next);
        $url  = url('/') . '?auth=' . $tab . '&next=' . rawurlencode($next);

        // 失败 3 次后弹窗里要多显示一道算术题
        if ($captcha) {
            $url .= '&captcha=1';
        }

        return Response::redirect($url);
    }

    /** 发送注册验证码（邮箱验证开启时） */
    public function sendRegisterCode(Request $request): Response
    {
        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        if ((string) setting('user.register_enabled', '0') !== '1') {
            return Response::json(['code' => 1, 'msg' => '本站未开放注册']);
        }

        if ((string) setting('user.register_verify_email', '0') !== '1') {
            return Response::json(['code' => 1, 'msg' => '本站不需要邮箱验证']);
        }

        $email = trim((string) $request->str('email'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return Response::json(['code' => 1, 'msg' => '请输入正确的邮箱']);
        }

        if (DB::table('users')->where('email', $email)->count() > 0) {
            return Response::json(['code' => 1, 'msg' => '这个邮箱已被注册']);
        }

        $result = \Nb\Model\EmailCodeModel::send($email, \Nb\Model\EmailCodeModel::PURPOSE_REGISTER, $request->ip());

        return Response::json([
            'code' => $result['ok'] ? 0 : 1,
            'msg'  => $result['message'],
        ]);
    }

    public function register(Request $request): Response
    {
        $next    = $this->safeNext($request->str('next', '/me'));
        $account = $request->str('username');
        $email   = $request->str('email');
        $pass    = (string) $request->post('password', '');

        if ((string) setting('user.register_enabled', '0') !== '1') {
            return $request->wantsJson()
                ? Response::json(['code' => 1, 'msg' => '本站未开放注册'])
                : $this->registerFailed('本站未开放注册', $next, $account, $email, true);
        }

        $error = '';

        if (!csrf_verify()) {
            $error = '页面已过期，请刷新后重试';
        } elseif (!preg_match('/^[A-Za-z0-9_\-\x{4e00}-\x{9fa5}]{2,20}$/u', $account)) {
            $error = '用户名需为 2–20 位字母、数字、下划线或中文';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = '请输入正确的邮箱';
        } elseif (strlen($pass) < 6) {
            $error = '密码至少 6 位';
        }

        if ($error === '') {
            $exists = DB::table('users')
                ->whereRaw('`username` = ? OR `email` = ?', [$account, $email])
                ->count();

            if ($exists > 0) {
                $error = '用户名或邮箱已被注册';
            }
        }

        // 邮箱验证：开关开启时必须校验验证码
        if ($error === '' && (string) setting('user.register_verify_email', '0') === '1') {
            $code = (string) preg_replace('/\D/', '', (string) $request->str('code'));

            if (!\Nb\Model\EmailCodeModel::verify($email, $code, \Nb\Model\EmailCodeModel::PURPOSE_REGISTER)) {
                $error = '邮箱验证码不正确或已过期，请重新获取';
            }
        }

        if ($error !== '') {
            return $request->wantsJson()
                ? Response::json(['code' => 1, 'msg' => $error])
                : $this->registerFailed($error, $next, $account, $email);
        }

        $ajax = $request->wantsJson();

        $roleId = (int) (DB::table('roles')->where('slug', 'member')->value('id') ?: 4);

        $userId = DB::table('users')->insert([
            'username'      => $account,
            'email'         => $email,
            'password'      => password_hash($pass, PASSWORD_DEFAULT),
            'nickname'      => $account,
            'role_id'       => $roleId,
            'status'        => 1,
            'auth_version'  => 0,
            'create_time'   => date('Y-m-d H:i:s'),
            'update_time'   => date('Y-m-d H:i:s'),
        ]);

        $user = DB::table('users')->where('id', $userId)->first();

        if ($user !== null) {
            Auth::login($user);
        }

        flash('success', '注册成功，欢迎加入');
        Log::info('新用户注册', ['id' => $userId, 'username' => $account]);

        return $ajax
            ? Response::json(['code' => 0, 'msg' => '注册成功', 'next' => url($next)])
            : Response::redirect(url($next));
    }

    public function logout(Request $request): Response
    {
        Auth::logout();

        // 弹窗 / PJAX 场景用 JSON，前端可以只刷新内容区，不打断播放中的音乐
        if ($request->wantsJson()) {
            return Response::json(['code' => 0, 'msg' => '已退出登录', 'next' => url('/')]);
        }

        flash('success', '已退出登录');

        return Response::redirect(url('/'));
    }

    /** 当前主题是否使用弹窗登录（theme.json 的 auth_popup） */
    private function usesPopup(): bool
    {
        try {
            $meta = \Nb\Model\ThemeModel::meta(\Nb\Model\ThemeModel::active());

            return (bool) ($meta['auth_popup'] ?? false);
        } catch (\Throwable) {
            return false;
        }
    }

    private function loginFailed(string $error, string $next, string $account, bool $needCaptcha = false): Response
    {
        if ($this->usesPopup()) {
            flash('error', $error);

            return $this->authPopup('login', $next, $needCaptcha);
        }

        return View::render('auth/login', [
            'title'       => '登录',
            'error'       => $error,
            'next'        => $this->safeNext($next),
            'account'     => $account,
            'needCaptcha' => $needCaptcha,
        ], 'auth/layout');
    }

    private function registerFailed(string $error, string $next, string $account, string $email, bool $closed = false): Response
    {
        if ($this->usesPopup()) {
            flash('error', $error);

            return $this->authPopup($closed ? 'login' : 'register', $next);
        }

        return View::render('auth/register', [
            'title'   => '注册',
            'closed'  => $closed,
            'error'   => $error,
            'next'    => $this->safeNext($next),
            'account' => $account,
            'email'   => $email,
        ], 'auth/layout');
    }

    private function safeNext(string $next): string
    {
        if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//')) {
            return '/me';
        }

        return $next;
    }
}
