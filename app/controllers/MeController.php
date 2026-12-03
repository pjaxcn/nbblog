<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\CommentModel;
use Nb\Core\Str;

/**
 * 个人中心
 */
final class MeController
{
    public function index(Request $request): Response
    {
        $user = Auth::user();

        return View::render('me/index', [
            'title'     => '个人中心',
            'me'        => $user,
            'comments'  => CommentModel::byUser((int) $user['id'], 20),
            'favorites' => self::favorites((int) $user['id'], 20),
            'likes'     => self::likes((int) $user['id'], 20),
            'joined'    => Str::ago((string) ($user['create_time'] ?? '')),
            'oauth'     => self::oauth($user),
        ]);
    }

    /** 第三方账号绑定状态（只列已启用的插件） */
    private static function oauth(array $user): array
    {
        $providers = [
            'qq'     => ['plugin' => 'qq-login', 'name' => 'QQ'],
            'wechat' => ['plugin' => 'wechat-login', 'name' => '微信'],
            'github' => ['plugin' => 'github-login', 'name' => 'GitHub'],
        ];

        try {
            $enabled = \Nb\Model\PluginModel::enabledIds();
        } catch (\Throwable) {
            $enabled = [];
        }

        $bound = [];

        try {
            foreach (DB::table('user_oauth')->where('user_id', (int) $user['id'])->get() as $row) {
                $bound[(string) $row['provider']] = $row;
            }
        } catch (\Throwable) {
            $bound = [];
        }

        $result = [];

        foreach ($providers as $key => $meta) {
            if (!in_array($meta['plugin'], $enabled, true)) {
                continue;
            }

            $result[$key] = [
                'name'     => $meta['name'],
                'bound'    => isset($bound[$key]),
                'nickname' => (string) ($bound[$key]['nickname'] ?? ''),
                'time'     => (string) ($bound[$key]['create_time'] ?? ''),
            ];
        }

        return $result;
    }

    /** 解绑第三方账号（支持 AJAX） */
    public function unbind(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        $fail = static function (string $message) use ($ajax): Response {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => $message]);
            }

            flash('error', $message);

            return Response::redirect(url('/me'));
        };

        $user = Auth::user();

        if (!csrf_verify()) {
            return $fail('页面已过期，请刷新后重试');
        }

        $provider = (string) $request->str('provider');

        if (!in_array($provider, ['qq', 'wechat', 'github'], true)) {
            return $fail('不支持的平台');
        }

        try {
            DB::table('user_oauth')
                ->where('user_id', (int) $user['id'])
                ->where('provider', $provider)
                ->delete();
        } catch (\Throwable) {
            return $fail('解绑失败，请稍后重试');
        }

        Log::info('解绑第三方账号', ['user' => (int) $user['id'], 'provider' => $provider]);

        if ($ajax) {
            return Response::json([
                'code' => 0,
                'msg'  => '已解绑',
                'data' => ['provider' => $provider, 'bound' => false],
            ]);
        }

        flash('success', '已解绑，下次可用该平台重新绑定或注册新账号');

        return Response::redirect(url('/me'));
    }

    /** 我点赞过的内容 */
    private static function likes(int $userId, int $limit = 20): array
    {
        try {
            $rows = DB::select(
                'SELECT l.create_time, c.id, c.title, c.slug, c.type FROM `' . DB::tableName('content_likes') . '` l'
                . ' INNER JOIN `' . DB::tableName('contents') . '` c ON c.id = l.content_id'
                . ' WHERE l.user_id = ? ORDER BY l.id DESC LIMIT ' . max(1, $limit),
                [$userId]
            );
        } catch (\Throwable) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['url']        = \Nb\Model\ContentModel::url($row);
            $row['date']       = \Nb\Model\ContentModel::formatDate((string) $row['create_time']);
            $row['type_label'] = ($row['type'] ?? 'note') === 'post' ? '文章' : '笔记';
        }
        unset($row);

        return $rows;
    }

    /** 我收藏的内容 */
    private static function favorites(int $userId, int $limit = 20): array
    {
        try {
            $rows = DB::select(
                'SELECT f.create_time, c.id, c.title, c.slug, c.type FROM `' . DB::tableName('content_favorites') . '` f'
                . ' INNER JOIN `' . DB::tableName('contents') . '` c ON c.id = f.content_id'
                . ' WHERE f.user_id = ? ORDER BY f.id DESC LIMIT ' . max(1, $limit),
                [$userId]
            );
        } catch (\Throwable) {
            return [];
        }

        foreach ($rows as &$row) {
            $row['url']        = \Nb\Model\ContentModel::url($row);
            $row['date']       = \Nb\Model\ContentModel::formatDate((string) $row['create_time']);
            $row['type_label'] = ($row['type'] ?? 'note') === 'post' ? '文章' : '笔记';
        }
        unset($row);

        return $rows;
    }

    public function updateProfile(Request $request): Response
    {
        $user = Auth::user();

        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');
            return Response::redirect(url('/me'));
        }

        $nickname = mb_substr(trim($request->str('nickname')), 0, 50);
        $email    = mb_substr(trim($request->str('email')), 0, 120);
        $bio      = mb_substr(trim($request->str('bio')), 0, 255);
        $avatar   = mb_substr(trim($request->str('avatar')), 0, 255);

        if ($nickname === '') {
            flash('error', '昵称不能为空');
            return Response::redirect(url('/me'));
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', '邮箱格式不正确');
            return Response::redirect(url('/me'));
        }

        $exists = DB::table('users')
            ->where('email', $email)
            ->whereRaw('`id` <> ?', [(int) $user['id']])
            ->count();

        if ($exists > 0) {
            flash('error', '该邮箱已被其他账号使用');
            return Response::redirect(url('/me'));
        }

        if ($avatar !== '' && !preg_match('#^(https?://|/)#i', $avatar)) {
            flash('error', '头像地址需以 http(s):// 或 / 开头');
            return Response::redirect(url('/me'));
        }

        DB::table('users')->where('id', (int) $user['id'])->update([
            'nickname'    => $nickname,
            'email'       => $email,
            'bio'         => $bio,
            'avatar'      => $avatar,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        Auth::refresh();
        flash('success', '资料已保存');
        Log::info('用户更新资料', ['id' => $user['id']]);

        return Response::redirect(url('/me'));
    }

    public function updatePassword(Request $request): Response
    {
        $user = Auth::user();

        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');
            return Response::redirect(url('/me'));
        }

        $current = (string) $request->post('current_password', '');
        $new     = (string) $request->post('new_password', '');
        $confirm = (string) $request->post('confirm_password', '');

        if (!password_verify($current, (string) $user['password'])) {
            flash('error', '当前密码不正确');
            return Response::redirect(url('/me'));
        }

        if (strlen($new) < 6) {
            flash('error', '新密码至少 6 位');
            return Response::redirect(url('/me'));
        }

        if ($new !== $confirm) {
            flash('error', '两次输入的新密码不一致');
            return Response::redirect(url('/me'));
        }

        $version = (int) ($user['auth_version'] ?? 0) + 1;

        DB::table('users')->where('id', (int) $user['id'])->update([
            'password'     => password_hash($new, PASSWORD_DEFAULT),
            'auth_version' => $version,
            'update_time'  => date('Y-m-d H:i:s'),
        ]);

        // 当前会话同步新版本号，其他设备上的旧会话失效
        $_SESSION['auth_version'] = $version;
        Auth::refresh();

        flash('success', '密码已更新，其他设备需重新登录');
        Log::info('用户修改密码', ['id' => $user['id']]);

        return Response::redirect(url('/me'));
    }
}
