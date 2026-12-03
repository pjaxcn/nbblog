<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;

/**
 * 友情链接
 */
final class LinkModel
{
    public const STATUS_PENDING  = 0;
    public const STATUS_APPROVED = 1;

    /** 前台展示：已通过，按 sort 排序 */
    public static function approved(int $limit = 200): array
    {
        try {
            return DB::table('links')
                ->where('status', self::STATUS_APPROVED)
                ->orderBy('sort', 'ASC')
                ->orderBy('id', 'ASC')
                ->limit(max(1, $limit))
                ->get();
        } catch (\Throwable) {
            return [];
        }
    }

    /** 后台列表：全部（含待审核） */
    public static function all(int $limit = 200): array
    {
        try {
            return DB::table('links')
                ->orderBy('status', 'ASC')
                ->orderBy('sort', 'ASC')
                ->orderBy('id', 'DESC')
                ->limit(max(1, $limit))
                ->get();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function find(int $id): ?array
    {
        return $id <= 0 ? null : DB::table('links')->where('id', $id)->first();
    }

    /**
     * 前台申请（待审核）
     *
     * @return array{ok:bool, message:string}
     */
    public static function apply(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $url  = trim((string) ($data['url'] ?? ''));
        $desc = trim((string) ($data['description'] ?? ''));
        $mail = trim((string) ($data['email'] ?? ''));

        if ($name === '' || mb_strlen($name) > 50) {
            return ['ok' => false, 'message' => '请填写站点名称（50 字以内）'];
        }

        if (!preg_match('#^https?://#i', $url) || mb_strlen($url) > 255) {
            return ['ok' => false, 'message' => '站点链接需以 http:// 或 https:// 开头'];
        }

        if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '邮箱格式不正确'];
        }

        // 同一地址不重复申请
        try {
            $exists = DB::table('links')->where('url', $url)->count();

            if ($exists > 0) {
                return ['ok' => false, 'message' => '这个站点已经提交过了'];
            }
        } catch (\Throwable) {
            // 忽略
        }

        $description = mb_substr($desc, 0, 100);

        if ($mail !== '') {
            $description .= ($description === '' ? '' : ' ') . '（联系邮箱：' . $mail . '）';
        }

        try {
            DB::table('links')->insert([
                'name'        => mb_substr($name, 0, 50),
                'url'         => $url,
                'description' => mb_substr($description, 0, 120),
                'logo'        => '',
                'sort'        => 999,
                'status'      => self::STATUS_PENDING,
                'create_time' => date('Y-m-d H:i:s'),
                'update_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '提交失败，请稍后再试'];
        }

        return ['ok' => true, 'message' => '申请已提交，审核通过后会出现在这里'];
    }

    /** 后台新增 / 修改（直接通过） */
    public static function save(array $data, int $id = 0): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $url  = trim((string) ($data['url'] ?? ''));

        if ($name === '') {
            return ['ok' => false, 'message' => '请填写站点名称'];
        }

        if (!preg_match('#^https?://#i', $url)) {
            return ['ok' => false, 'message' => '站点链接需以 http:// 或 https:// 开头'];
        }

        $row = [
            'name'        => mb_substr($name, 0, 50),
            'url'         => mb_substr($url, 0, 255),
            'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 120),
            'logo'        => mb_substr(trim((string) ($data['logo'] ?? '')), 0, 255),
            'sort'        => (int) ($data['sort'] ?? 0),
            'status'      => (int) ($data['status'] ?? 1) === 1 ? 1 : 0,
            'update_time' => date('Y-m-d H:i:s'),
        ];

        try {
            if ($id > 0) {
                DB::table('links')->where('id', $id)->update($row);

                return ['ok' => true, 'message' => '友链已更新'];
            }

            $row['create_time'] = date('Y-m-d H:i:s');
            DB::table('links')->insert($row);

            return ['ok' => true, 'message' => '友链已添加'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '保存失败：' . $e->getMessage()];
        }
    }

    public static function approve(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        try {
            DB::table('links')->where('id', $id)->update([
                'status'      => self::STATUS_APPROVED,
                'sort'        => 10,
                'update_time' => date('Y-m-d H:i:s'),
            ]);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        try {
            DB::table('links')->where('id', $id)->delete();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
