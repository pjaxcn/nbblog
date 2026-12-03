<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\HttpException;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\UserModel;

/**
 * 后台用户管理
 */
final class UserController
{
    public function index(Request $request): Response
    {
        $filters = [
            'keyword' => $request->str('keyword'),
            'role_id' => $request->int('role_id'),
        ];

        $list  = UserModel::paginate($filters, max(1, $request->int('page', 1)), 20);
        $editId = $request->int('id');
        $edit   = $editId > 0 ? UserModel::find($editId) : null;

        // 已启用的第三方登录插件 → 可解绑的平台
        $providers = self::loginProviders();

        // 各用户已绑定的第三方账号
        $bindings = [];

        if ($providers !== []) {
            try {
                foreach (DB::table('user_oauth')->get() as $row) {
                    $uid = (int) ($row['user_id'] ?? 0);
                    $p   = (string) ($row['provider'] ?? '');

                    if ($uid > 0 && isset($providers[$p])) {
                        $bindings[$uid][$p] = [
                            'nickname' => (string) ($row['nickname'] ?? ''),
                            'time'     => (string) ($row['create_time'] ?? ''),
                        ];
                    }
                }
            } catch (\Throwable) {
                $bindings = [];
            }
        }

        return View::render('admin/user/index', [
            'title'     => '用户管理',
            'items'     => $list['items'],
            'pager'     => $list['pager'],
            'filters'   => $filters,
            'roles'     => UserModel::roles(),
            'edit'      => $edit,
            'providers' => $providers,
            'bindings'  => $bindings,
        ], 'admin/layout');
    }

    /** 已启用的第三方登录插件（provider => 显示名） */
    private static function loginProviders(): array
    {
        $map = [
            'qq-login'     => ['qq', 'QQ'],
            'wechat-login' => ['wechat', '微信'],
            'github-login' => ['github', 'GitHub'],
        ];

        $enabled = [];

        try {
            foreach (DB::table('plugins')->where('status', 1)->get() as $row) {
                $id = (string) ($row['plugin_id'] ?? '');

                if (isset($map[$id]) && is_dir(NB_ROOT . '/plugins/' . $id)) {
                    $enabled[$map[$id][0]] = $map[$id][1];
                }
            }
        } catch (\Throwable) {
            return [];
        }

        return $enabled;
    }

    /** 解绑某用户的第三方登录（支持 AJAX） */
    public function unbind(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        $userId    = $request->int('user_id');
        $providers = self::loginProviders();

        $fail = static function (string $message) use ($ajax, $userId): Response {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => $message]);
            }

            flash('error', $message);

            return Response::redirect(url('/admin/users' . ($userId > 0 ? '?id=' . $userId : '')));
        };

        if (!csrf_verify()) {
            return $fail('页面已过期，请刷新后重试');
        }

        $provider = (string) $request->str('provider');

        if ($userId <= 0 || !isset($providers[$provider])) {
            return $fail('参数有误，或该平台插件未启用');
        }

        try {
            $deleted = DB::table('user_oauth')
                ->where('user_id', $userId)
                ->where('provider', $provider)
                ->delete();

            if ($deleted > 0) {
                Log::info('后台解绑第三方登录', [
                    'user_id'  => $userId,
                    'provider' => $provider,
                    'admin'    => Auth::id(),
                ]);
            } else {
                return $fail('这个用户没有绑定 ' . $providers[$provider]);
            }
        } catch (\Throwable) {
            return $fail('解绑失败，请稍后重试');
        }

        if ($ajax) {
            return Response::json([
                'code' => 0,
                'msg'  => '已解绑 ' . $providers[$provider] . ' 账号',
                'data' => ['user_id' => $userId, 'provider' => $provider, 'bound' => false],
            ]);
        }

        flash('success', '已解绑 ' . $providers[$provider] . ' 账号');

        return Response::redirect(url('/admin/users?id=' . $userId));
    }

    public function save(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/users'));
        }

        $id     = $request->int('id');
        $result = UserModel::save([
            'username' => $request->str('username'),
            'nickname' => $request->str('nickname'),
            'email'    => $request->str('email'),
            'avatar'   => $request->str('avatar'),
            'password' => (string) $request->post('password', ''),
            'role_id'  => $request->int('role_id'),
            'status'   => $request->int('status', 1),
        ], $id);

        // 修改了自己密码时，同步当前会话
        if ($result['ok'] && $id > 0 && $id === Auth::id() && $request->str('password') !== '') {
            $fresh = UserModel::find($id);
            if ($fresh !== null) {
                $_SESSION['auth_version'] = (int) $fresh['auth_version'];
                Auth::refresh();
            }
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('保存用户', ['id' => $result['id'], 'operator' => Auth::id()]);
        }

        return Response::redirect(url('/admin/users'));
    }

    public function delete(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/users'));
        }

        $result = UserModel::delete($request->int('id'), Auth::id());

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('删除用户', ['id' => $request->int('id'), 'operator' => Auth::id()]);
        }

        return Response::redirect(url('/admin/users'));
    }

    public function profile(Request $request, string $id): Response
    {
        $user = UserModel::find((int) $id);

        if ($user === null) {
            throw new HttpException(404, '用户不存在');
        }

        return Response::json([
            'id'       => (int) $user['id'],
            'username' => $user['username'],
            'nickname' => $user['nickname'],
            'email'    => $user['email'],
            'role_id'  => (int) $user['role_id'],
            'status'   => (int) $user['status'],
        ]);
    }
}
