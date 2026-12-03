<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;

/**
 * 分类
 */
final class CategoryModel
{
    /** 全部分类（附已发布内容数） */
    public static function all(): array
    {
        $rows = DB::table('categories')
            ->where('status', 1)
            ->orderBy('sort', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();

        if ($rows === []) {
            return [];
        }

        $counts = [];
        $stats  = DB::select(
            'SELECT `category_id`, COUNT(*) AS c FROM `' . DB::tableName('contents') . '`'
            . ' WHERE `status` = ? GROUP BY `category_id`',
            [ContentModel::STATUS_PUBLISH]
        );

        foreach ($stats as $row) {
            $counts[(int) $row['category_id']] = (int) $row['c'];
        }

        foreach ($rows as &$row) {
            $row['count'] = $counts[(int) $row['id']] ?? 0;
            $row['url']   = url('/category/' . $row['slug']);
        }
        unset($row);

        return $rows;
    }

    /** 一级分类（parent_id = 0），用于前台主导航 */
    public static function topLevel(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (array $row): bool => (int) ($row['parent_id'] ?? 0) === 0
        ));
    }

    public static function findBySlug(string $slug): ?array
    {
        if ($slug === '') {
            return null;
        }

        $row = DB::table('categories')
            ->where('status', 1)
            ->whereRaw('(`slug` = ? OR `id` = ?)', [$slug, (int) $slug])
            ->first();

        if ($row === null) {
            return null;
        }

        $row['url'] = url('/category/' . $row['slug']);

        return $row;
    }

    // ======================================================== 后台

    /** 后台全部分类（含隐藏） */
    public static function adminAll(): array
    {
        $rows = DB::table('categories')->orderBy('sort', 'ASC')->orderBy('id', 'ASC')->get();

        if ($rows === []) {
            return [];
        }

        $counts = [];
        $stats  = DB::select(
            'SELECT `category_id`, COUNT(*) AS c FROM `' . DB::tableName('contents') . '`'
            . ' WHERE `status` <> ? GROUP BY `category_id`',
            ['trash']
        );

        foreach ($stats as $row) {
            $counts[(int) $row['category_id']] = (int) $row['c'];
        }

        foreach ($rows as &$row) {
            $row['count'] = $counts[(int) $row['id']] ?? 0;
            $row['url']   = url('/category/' . $row['slug']);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array{ok:bool, message:string, id:int}
     */
    public static function save(array $data, int $id = 0): array
    {
        $name = trim((string) ($data['name'] ?? ''));

        if ($name === '') {
            return ['ok' => false, 'message' => '分类名称不能为空', 'id' => $id];
        }

        $slug = trim((string) ($data['slug'] ?? ''));

        if ($slug === '') {
            $slug = \Nb\Core\Str::slug($name);
        }

        if ($slug === '') {
            $slug = 'cat-' . date('YmdHis');
        }

        $slug = self::uniqueSlug($slug, $id);

        $row = [
            'parent_id'   => (int) ($data['parent_id'] ?? 0),
            'name'        => mb_substr($name, 0, 50),
            'slug'        => mb_substr($slug, 0, 80),
            'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 255),
            'icon'        => mb_substr(trim((string) ($data['icon'] ?? '')), 0, 50),
            'sort'        => (int) ($data['sort'] ?? 0),
            'status'      => (int) ($data['status'] ?? 1) === 1 ? 1 : 0,
            'update_time' => date('Y-m-d H:i:s'),
        ];

        if ($id > 0) {
            DB::table('categories')->where('id', $id)->update($row);

            return ['ok' => true, 'message' => '分类已更新', 'id' => $id];
        }

        $row['create_time'] = date('Y-m-d H:i:s');
        $newId              = DB::table('categories')->insert($row);

        return ['ok' => true, 'message' => '分类已创建', 'id' => $newId];
    }

    /** 删除分类：其下内容归入未分类 */
    public static function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        DB::table('contents')->where('category_id', $id)->update([
            'category_id' => 0,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        return DB::table('categories')->where('id', $id)->delete() >= 0;
    }

    public static function find(int $id): ?array
    {
        return $id <= 0 ? null : DB::table('categories')->where('id', $id)->first();
    }

    public static function uniqueSlug(string $slug, int $excludeId = 0): string
    {
        $base      = mb_substr($slug, 0, 70);
        $candidate = $base;
        $index     = 1;

        while (true) {
            $query = DB::table('categories')->where('slug', $candidate);

            if ($excludeId > 0) {
                $query->whereRaw('`id` <> ?', [$excludeId]);
            }

            if ($query->count() === 0) {
                return $candidate;
            }

            $index++;
            $candidate = $base . '-' . $index;
        }
    }
}
