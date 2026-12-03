<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;
use Nb\Core\Str;

/**
 * 用户与角色
 */
final class UserModel
{
    public static function roles(): array
    {
        return DB::table('roles')->orderBy('sort', 'ASC')->get();
    }

    public static function paginate(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $query = DB::table('users');

        if (!empty($filters['keyword'])) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']) . '%';
            $query->whereRaw('(`username` LIKE ? OR `nickname` LIKE ? OR `email` LIKE ?)', [$keyword, $keyword, $keyword]);
        }

        if (!empty($filters['role_id'])) {
            $query->where('role_id', (int) $filters['role_id']);
        }

        $total = $query->count();

        $items = $total === 0 ? [] : $query
            ->orderBy('id', 'ASC')
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->get();

        $roles = [];
        foreach (self::roles() as $role) {
            $roles[(int) $role['id']] = $role;
        }

        foreach ($items as &$item) {
            unset($item['password']);
            $role               = $roles[(int) $item['role_id']] ?? null;
            $item['role_name']  = (string) ($role['name'] ?? '未分配');
            $item['is_super']   = $role !== null && (int) $role['is_super'] === 1;
            $item['initial']    = mb_substr((string) ($item['nickname'] !== '' ? $item['nickname'] : $item['username']), 0, 1);
            $item['last_login'] = $item['last_login_time'] === null
                ? '从未登录'
                : Str::ago((string) $item['last_login_time']);
        }
        unset($item);

        return [
            'items' => $items,
            'pager' => [
                'total'    => $total,
                'page'     => $page,
                'per_page' => $perPage,
                'pages'    => (int) ceil($total / $perPage),
            ],
        ];
    }

    public static function find(int $id): ?array
    {
        return $id <= 0 ? null : DB::table('users')->where('id', $id)->first();
    }

    /**
     * 新建 / 更新用户
     *
     * @return array{ok:bool, message:string, id:int}
     */
    public static function save(array $data, int $id = 0): array
    {
        $username = trim((string) ($data['username'] ?? ''));
        $nickname = trim((string) ($data['nickname'] ?? ''));
        $email    = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $roleId   = (int) ($data['role_id'] ?? 0);
        $status   = (int) ($data['status'] ?? 1) === 1 ? 1 : 0;

        if ($id === 0) {
            if (!preg_match('/^[A-Za-z0-9_\-\x{4e00}-\x{9fa5}]{2,20}$/u', $username)) {
                return ['ok' => false, 'message' => '用户名需为 2–20 位字母、数字、下划线或中文', 'id' => 0];
            }
            if (strlen($password) < 6) {
                return ['ok' => false, 'message' => '初始密码至少 6 位', 'id' => 0];
            }
        } elseif ($password !== '' && strlen($password) < 6) {
            return ['ok' => false, 'message' => '新密码至少 6 位', 'id' => $id];
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '邮箱格式不正确', 'id' => $id];
        }

        if ($nickname === '') {
            $nickname = $id > 0 ? (string) ($data['username'] ?? '') : $username;
        }

        if ($id > 0 && $roleId === 0) {
            $current = self::find($id);
            $roleId  = (int) ($current['role_id'] ?? 0);
        }

        if ($roleId === 0) {
            $roleId = (int) (DB::table('roles')->where('slug', 'member')->value('id') ?: 4);
        }

        // 唯一性检查
        if ($id === 0) {
            $exists = DB::table('users')->where('username', $username)->count();
            if ($exists > 0) {
                return ['ok' => false, 'message' => '用户名已存在', 'id' => 0];
            }
        }

        if ($email !== '') {
            $query = DB::table('users')->where('email', $email);
            if ($id > 0) {
                $query->whereRaw('`id` <> ?', [$id]);
            }
            if ($query->count() > 0) {
                return ['ok' => false, 'message' => '邮箱已被其他账号使用', 'id' => $id];
            }
        }

        $row = [
            'nickname'    => mb_substr($nickname, 0, 50),
            'email'       => mb_substr($email, 0, 120),
            'role_id'     => $roleId,
            'status'      => $status,
            'update_time' => date('Y-m-d H:i:s'),
        ];

        // 后台可以顺手改头像；留空表示不动（避免误清掉用户自己传的）
        $avatar = mb_substr(trim((string) ($data['avatar'] ?? '')), 0, 255);

        if ($avatar !== '') {
            if (!preg_match('#^(https?://|/)#i', $avatar)) {
                return ['ok' => false, 'message' => '头像需以 http(s):// 或 / 开头', 'id' => $id];
            }

            $row['avatar'] = $avatar;
        }

        if ($password !== '') {
            $row['password']     = password_hash($password, PASSWORD_DEFAULT);
            $row['auth_version'] = DB::table('users')->where('id', $id)->count() > 0
                ? (int) (self::find($id)['auth_version'] ?? 0) + 1
                : 0;
        }

        if ($id > 0) {
            DB::table('users')->where('id', $id)->update($row);

            return ['ok' => true, 'message' => '已保存', 'id' => $id];
        }

        $row['username']    = mb_substr($username, 0, 50);
        $row['avatar']      = '';
        $row['bio']         = '';
        $row['create_time'] = date('Y-m-d H:i:s');
        $row['auth_version'] = 0;

        $newId = DB::table('users')->insert($row);

        return ['ok' => true, 'message' => '用户已创建', 'id' => $newId];
    }

    /** 删除用户（不能删自己、不能删超级管理员） */
    public static function delete(int $id, int $operatorId): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'message' => '参数错误'];
        }

        if ($id === $operatorId) {
            return ['ok' => false, 'message' => '不能删除当前登录的账号'];
        }

        $user = self::find($id);

        if ($user === null) {
            return ['ok' => false, 'message' => '用户不存在'];
        }

        $role = DB::table('roles')->where('id', (int) $user['role_id'])->first();

        if ($role !== null && (int) $role['is_super'] === 1) {
            return ['ok' => false, 'message' => '不能删除超级管理员'];
        }

        DB::table('users')->where('id', $id)->delete();
        DB::table('comments')->where('user_id', $id)->update(['user_id' => 0]);

        return ['ok' => true, 'message' => '用户已删除'];
    }
}
