<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 登录态、权限点校验
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }

        self::$loaded = true;
        $id = (int) ($_SESSION['uid'] ?? 0);

        if ($id <= 0) {
            return self::$user = null;
        }

        try {
            $user = DB::table('users')->where('id', $id)->first();
        } catch (\Throwable $e) {
            Log::error('读取登录用户失败', ['message' => $e->getMessage()]);
            return self::$user = null;
        }

        if (!$user || (int) $user['status'] !== 1) {
            self::logout();
            return self::$user = null;
        }

        // 会话版本校验：改密或强制下线后旧会话失效
        if ((int) ($_SESSION['auth_version'] ?? 0) !== (int) ($user['auth_version'] ?? 0)) {
            self::logout();
            return self::$user = null;
        }

        return self::$user = $user + [
            'role'        => null,
            'permissions' => [],
            'is_super'    => false,
        ];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** 清空缓存，下次调用重新读取用户 */
    public static function refresh(): void
    {
        self::$user   = null;
        self::$loaded = false;
    }

    public static function guest(): bool
    {
        return !self::check();
    }

    public static function id(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    /**
     * 账号密码校验（支持用户名或邮箱）
     */
    public static function attempt(string $account, string $password): bool
    {
        $account = trim($account);

        if ($account === '' || $password === '') {
            return false;
        }

        // 先按用户名匹配，命中就用它；没有再按邮箱匹配（避免用户名与别人的邮箱撞车时取错账号）
        $user = DB::table('users')->where('username', $account)->first();

        if ($user === null) {
            $user = DB::table('users')->where('email', $account)->first();
        }

        if (!$user || !password_verify($password, (string) $user['password'])) {
            return false;
        }

        if ((int) $user['status'] !== 1) {
            return false;
        }

        self::login($user);

        return true;
    }

    public static function login(array $user): void
    {
        $authVersion = (int) ($user['auth_version'] ?? 0);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['uid']          = (int) $user['id'];
        $_SESSION['auth_version'] = $authVersion;

        self::$user   = null;
        self::$loaded = false;

        try {
            DB::table('users')->where('id', (int) $user['id'])->update([
                'last_login_time' => date('Y-m-d H:i:s'),
                'last_login_ip'   => Request::capture()->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('更新登录信息失败', ['message' => $e->getMessage()]);
        }

        Hook::run('user.login', ['user' => $user]);
    }

    public static function logout(): void
    {
        $user = self::$user;
        unset($_SESSION['uid'], $_SESSION['auth_version']);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        self::$user   = null;
        self::$loaded = false;

        Hook::run('user.logout', ['user' => $user]);
    }

    /** 是否拥有某权限点 */
    public static function can(string $permission): bool
    {
        $user = self::user();

        if (!$user) {
            return false;
        }

        $role = null;
        try {
            $role = DB::table('roles')->where('id', (int) ($user['role_id'] ?? 0))->first();
        } catch (\Throwable) {
            return false;
        }

        if (!$role) {
            return false;
        }

        if ((int) $role['is_super'] === 1) {
            return true;
        }

        $permissions = json_decode((string) ($role['permissions'] ?? '[]'), true) ?: [];

        return in_array($permission, $permissions, true);
    }

    public static function isSuper(): bool
    {
        $role = null;
        $user = self::user();

        if (!$user) {
            return false;
        }

        try {
            $role = DB::table('roles')->where('id', (int) ($user['role_id'] ?? 0))->first();
        } catch (\Throwable) {
            return false;
        }

        return $role !== null && (int) $role['is_super'] === 1;
    }

    /** 登录中间件（后台 / 前台通用） */
    public static function middleware(string $permission = '', string $loginPath = '/admin/login'): callable
    {
        return static function (Request $request) use ($permission, $loginPath): ?Response {
            if (self::guest()) {
                $next = urlencode($request->path());

                return $request->wantsJson()
                    ? Response::json(['code' => 401, 'msg' => '请先登录'], 401)
                    : Response::redirect(url($loginPath . '?next=' . $next));
            }

            if ($permission !== '' && !self::can($permission)) {
                return $request->wantsJson()
                    ? Response::json(['code' => 403, 'msg' => '没有权限'], 403)
                    : Response::html('<h1>403</h1><p>没有访问权限</p>', 403);
            }

            return null;
        };
    }
}
