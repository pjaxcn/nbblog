<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;

/**
 * 独立页面
 */
final class PageModel
{
    public static function findBySlug(string $slug): ?array
    {
        if ($slug === '') {
            return null;
        }

        $page = DB::table('pages')
            ->where('status', 'publish')
            ->whereRaw('(`slug` = ? OR `id` = ?)', [$slug, (int) $slug])
            ->first();

        if ($page === null) {
            return null;
        }

        $page['url'] = url('/' . $page['slug']);

        return $page;
    }

    /** 导航中展示的页面 */
    public static function navigation(): array
    {
        $pages = DB::table('pages')
            ->where('status', 'publish')
            ->where('in_nav', 1)
            ->orderBy('sort', 'ASC')
            ->select('id', 'title', 'slug', 'icon')
            ->get();

        foreach ($pages as &$page) {
            $page['url'] = url('/' . $page['slug']);
        }
        unset($page);

        return $pages;
    }

    // ======================================================== 后台

    public static function adminPaginate(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $query = DB::table('pages');

        if (!empty($filters['keyword'])) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']) . '%';
            $query->whereRaw('(`title` LIKE ? OR `slug` LIKE ?)', [$keyword, $keyword]);
        }

        if (!empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }

        $total = $query->count();

        $items = $total === 0 ? [] : $query
            ->orderBy('sort', 'ASC')
            ->orderBy('id', 'ASC')
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->get();

        foreach ($items as &$item) {
            $item['url']     = url('/' . $item['slug']);
            $item['date']    = ContentModel::formatDate((string) ($item['update_time'] ?? $item['create_time'] ?? ''));
            $item['in_nav']  = (int) $item['in_nav'];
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
        return $id <= 0 ? null : DB::table('pages')->where('id', $id)->first();
    }

    /**
     * 新建 / 更新独立页面
     *
     * @return array{ok:bool, message:string, id:int}
     */
    public static function save(array $data, int $id = 0): array
    {
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            return ['ok' => false, 'message' => '页面标题不能为空', 'id' => $id];
        }

        $slug = trim((string) ($data['slug'] ?? ''));

        if ($slug === '') {
            $slug = \Nb\Core\Str::slug($title);
        }

        if ($slug === '') {
            $slug = 'page-' . date('YmdHis');
        }

        $slug = self::uniqueSlug($slug, $id);

        $status = in_array($data['status'] ?? 'publish', ['publish', 'draft', 'private'], true)
            ? (string) $data['status']
            : 'publish';

        $row = [
            'title'           => mb_substr($title, 0, 120),
            'slug'            => mb_substr($slug, 0, 120),
            'content'         => (string) ($data['content'] ?? ''),
            'template'        => mb_substr(trim((string) ($data['template'] ?? 'default')), 0, 30),
            'status'          => $status,
            'in_nav'          => (int) ($data['in_nav'] ?? 0) === 1 ? 1 : 0,
            'icon'            => mb_substr(trim((string) ($data['icon'] ?? '')), 0, 30),
            'sort'            => (int) ($data['sort'] ?? 0),
            'seo_title'       => mb_substr(trim((string) ($data['seo_title'] ?? '')), 0, 200),
            'seo_description' => mb_substr(trim((string) ($data['seo_description'] ?? '')), 0, 255),
            'update_time'     => date('Y-m-d H:i:s'),
        ];

        if ($id > 0) {
            DB::table('pages')->where('id', $id)->update($row);

            return ['ok' => true, 'message' => '页面已保存', 'id' => $id];
        }

        $row['views']       = 0;
        $row['create_time'] = date('Y-m-d H:i:s');

        $newId = DB::table('pages')->insert($row);

        return ['ok' => true, 'message' => '页面已创建', 'id' => $newId];
    }

    public static function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return DB::table('pages')->where('id', $id)->delete() >= 0;
    }

    public static function uniqueSlug(string $slug, int $excludeId = 0): string
    {
        $base      = mb_substr($slug, 0, 110);
        $candidate = $base;
        $index     = 1;

        while (true) {
            $query = DB::table('pages')->where('slug', $candidate);

            if ($excludeId > 0) {
                $query->whereRaw('`id` <> ?', [$excludeId]);
            }

            if ($query->count() === 0) {
                return $candidate;
            }

            $index++;
            $candidate = $base . '-' . $index;

            if ($index > 200) {
                return $base . '-' . time();
            }
        }
    }
}
