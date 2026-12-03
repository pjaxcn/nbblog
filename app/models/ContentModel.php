<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;
use Nb\Core\QueryBuilder;
use Nb\Core\Str;

/**
 * 内容（文章 + 笔记）
 */
final class ContentModel
{
    public const STATUS_PUBLISH = 'publish';

    /** 构造查询（仅已发布） */
    public static function query(array $filters = []): QueryBuilder
    {
        $query = DB::table('contents')->where('status', self::STATUS_PUBLISH);

        if (!empty($filters['type'])) {
            $query->where('type', (string) $filters['type']);
        }

        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (!empty($filters['author_id'])) {
            $query->where('author_id', (int) $filters['author_id']);
        }

        if (!empty($filters['keyword'])) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']) . '%';
            $query->whereRaw('(`title` LIKE ? OR `excerpt` LIKE ? OR `content` LIKE ?)', [$keyword, $keyword, $keyword]);
        }

        if (!empty($filters['year_month'])) {
            $query->whereRaw('DATE_FORMAT(`published_at`, "%Y-%m") = ?', [(string) $filters['year_month']]);
        }

        if (!empty($filters['year'])) {
            $query->whereRaw('YEAR(`published_at`) = ?', [(int) $filters['year']]);
        }

        if (!empty($filters['content_ids'])) {
            $query->whereIn('id', (array) $filters['content_ids']);
        }

        return $query;
    }

    /**
     * 分页列表
     *
     * @return array{items: array, pager: array{total:int, page:int, per_page:int, pages:int}}
     */
    public static function paginate(array $filters = [], int $page = 1, int $perPage = 10): array
    {
        $page    = max(1, $page);
        $perPage = max(1, $perPage);

        $total = self::query($filters)->count();

        $items = [];

        if ($total > 0) {
            $items = self::query($filters)
                ->select('id', 'type', 'title', 'slug', 'excerpt', 'content', 'cover', 'category_id',
                    'author_id', 'is_top', 'views', 'likes', 'comments', 'published_at', 'create_time')
                ->orderBy('is_top', 'DESC')
                ->orderBy('published_at', 'DESC')
                ->orderBy('id', 'DESC')
                ->limit($perPage)
                ->offset(($page - 1) * $perPage)
                ->get();
        }

        return [
            'items' => self::decorate($items),
            'pager' => [
                'total'    => $total,
                'page'     => $page,
                'per_page' => $perPage,
                'pages'    => (int) ceil($total / $perPage),
            ],
        ];
    }

    /** 按 slug 或 id 取单篇 */
    public static function findBySlug(string $slug, string $type = ''): ?array
    {
        $query = DB::table('contents')->where('status', self::STATUS_PUBLISH);

        if ($type !== '') {
            $query->where('type', $type);
        }

        $item = $query->whereRaw('(`slug` = ? OR `id` = ?)', [$slug, (int) $slug])->first();

        if ($item === null) {
            return null;
        }

        return self::decorate([$item])[0];
    }

    /** 上一篇 / 下一篇（按发布时间） */
    public static function neighbours(array $item): array
    {
        $published = (string) ($item['published_at'] ?? $item['create_time'] ?? '');

        $prev = DB::table('contents')
            ->where('status', self::STATUS_PUBLISH)
            ->where('type', (string) $item['type'])
            ->whereRaw('`published_at` < ?', [$published])
            ->orderBy('published_at', 'DESC')
            ->select('id', 'type', 'title', 'slug', 'published_at')
            ->first();

        $next = DB::table('contents')
            ->where('status', self::STATUS_PUBLISH)
            ->where('type', (string) $item['type'])
            ->whereRaw('`published_at` > ?', [$published])
            ->orderBy('published_at', 'ASC')
            ->select('id', 'type', 'title', 'slug', 'published_at')
            ->first();

        return [
            'prev' => $prev ? self::decorate([$prev])[0] : null,
            'next' => $next ? self::decorate([$next])[0] : null,
        ];
    }

    /** 同分类推荐（排除当前） */
    public static function related(array $item, int $limit = 4): array
    {
        $categoryId = (int) ($item['category_id'] ?? 0);

        if ($categoryId <= 0) {
            return [];
        }

        $rows = self::query(['category_id' => $categoryId])
            ->whereRaw('`id` <> ?', [(int) $item['id']])
            ->select('id', 'type', 'title', 'slug', 'excerpt', 'content', 'category_id', 'published_at', 'views', 'comments')
            ->orderBy('published_at', 'DESC')
            ->limit($limit)
            ->get();

        return self::decorate($rows);
    }

    public static function incrementViews(int $id): void
    {
        DB::statement('UPDATE `' . DB::tableName('contents') . '` SET `views` = `views` + 1 WHERE `id` = ?', [$id]);
    }

    /** 归档：按年月统计 */
    public static function archives(): array
    {
        return DB::select(
            'SELECT DATE_FORMAT(`published_at`, "%Y-%m") AS ym, COUNT(*) AS c'
            . ' FROM `' . DB::tableName('contents') . '`'
            . ' WHERE `status` = ? AND `published_at` IS NOT NULL'
            . ' GROUP BY ym ORDER BY ym DESC',
            [self::STATUS_PUBLISH]
        );
    }

    /** 站点统计 */
    /**
     * 规范化话题名：去掉首尾标点（不能用 rtrim，它按字节处理会切坏中文）
     */
    private static function cleanTopicName(string $raw): string
    {
        $name = trim($raw);
        $name = (string) preg_replace('/^[#\s]+/u', '', $name);
        $name = (string) preg_replace('/[，。！？、；：,.!?;:）)】》"\'…\s]+$/u', '', $name);
        $name = (string) preg_replace('/^[，。！？、；：,.!?;:（(【《「"\']+/u', '', $name);

        return mb_substr(trim($name), 0, 50);
    }

    /**
     * 从正文里提取 #话题
     *
     * @return array<int, string>
     */
    public static function extractTopics(string $content): array
    {
        if ($content === '' || !str_contains($content, '#')) {
            return [];
        }

        preg_match_all('/#([^\s#<>，。！？、；：,.!?;:（()【】《》「」…]+)/u', $content, $matches);

        $topics = [];

        foreach ($matches[1] ?? [] as $raw) {
            $name = self::cleanTopicName((string) $raw);

            if ($name === '') {
                continue;
            }

            $topics[$name] = true;
        }

        return array_keys($topics);
    }

    /**
     * 把渲染后正文里的 #话题 变成行内话题链接（与旧站一致）
     */
    public static function linkHashtags(string $html): string
    {
        if ($html === '' || !str_contains($html, '#')) {
            return $html;
        }

        return (string) preg_replace_callback('/#([^\s#<>，。！？、；：,.!?;:（()【】《》「」…]+)/u', static function (array $match): string {
            $name = self::cleanTopicName((string) $match[1]);

            if ($name === '') {
                return $match[0];
            }

            return '<a class="chip chip--inline" href="' . url('/topic/' . rawurlencode($name)) . '">' . e($name) . '</a>';
        }, $html);
    }

    /**
     * 归档页：按年份分组的内容列表
     *
     * @return array<string, array<int, array{id:int,title:string,type:string,type_label:string,md:string,url:string}>>
     */
    public static function archiveList(int $limit = 1000): array
    {
        try {
            $rows = DB::table('contents')
                ->where('status', self::STATUS_PUBLISH)
                ->where('type', 'post')
                ->orderBy('published_at', 'DESC')
                ->limit(max(1, $limit))
                ->select('id', 'type', 'title', 'slug', 'published_at', 'create_time')
                ->get();
        } catch (\Throwable) {
            return [];
        }

        $groups = [];

        foreach ($rows as $row) {
            $date = (string) ($row['published_at'] ?? $row['create_time'] ?? '');
            $year = $date !== '' ? substr($date, 0, 4) : '未知';

            $groups[$year][] = [
                'id'         => (int) $row['id'],
                'title'      => (string) $row['title'],
                'type'       => (string) $row['type'],
                'type_label' => ($row['type'] ?? 'note') === 'post' ? '文章' : '笔记',
                'md'         => $date !== '' ? substr($date, 5, 5) : '',
                'url'        => self::url($row),
            ];
        }

        return $groups;
    }

    /**
     * 年度热力图（最近 N 天，按发布/创建日期计数）
     *
     * @return array<int, array{date:string, count:int, level:int}>
     */
    public static function heatmap(int $days = 371): array
    {
        $days = max(7, min(400, $days));
        $map  = [];

        try {
            $rows = DB::select(
                'SELECT DATE(COALESCE(`published_at`, `create_time`)) AS d, COUNT(*) AS c FROM `'
                . DB::tableName('contents') . '` WHERE `status` = ?'
                . ' AND COALESCE(`published_at`, `create_time`) >= ?'
                . ' GROUP BY d',
                [self::STATUS_PUBLISH, date('Y-m-d 00:00:00', strtotime('-' . $days . ' days'))]
            );

            foreach ($rows as $row) {
                $map[(string) $row['d']] = (int) $row['c'];
            }
        } catch (\Throwable) {
            return [];
        }

        $max = $map === [] ? 1 : max(1, ...array_values($map));
        $out = [];
        $start = strtotime('-' . ($days - 1) . ' days');

        for ($i = 0; $i < $days; $i++) {
            $date  = date('Y-m-d', (int) $start + $i * 86400);
            $count = $map[$date] ?? 0;

            $out[] = [
                'date'  => $date,
                'count' => $count,
                'level' => $count === 0 ? 0 : min(4, (int) ceil($count / $max * 4)),
            ];
        }

        return $out;
    }

    /** 站点运行天数（从最早一篇内容算起） */
    public static function runningDays(): int
    {
        try {
            $row = DB::table('contents')
                ->where('status', self::STATUS_PUBLISH)
                ->orderBy('create_time', 'ASC')
                ->select('create_time')
                ->first();
        } catch (\Throwable) {
            return 0;
        }

        if ($row === null || empty($row['create_time'])) {
            return 0;
        }

        return max(1, (int) floor((time() - (int) strtotime((string) $row['create_time'])) / 86400) + 1);
    }

    public static function stats(): array
    {
        $prefix = DB::tableName('contents');

        $row = DB::select(
            'SELECT
                COUNT(*) AS total,
                SUM(`type` = "post") AS posts,
                SUM(`type` = "note") AS notes,
                COALESCE(SUM(`views`), 0) AS views,
                COALESCE(SUM(`comments`), 0) AS comments
             FROM `' . $prefix . '` WHERE `status` = ?',
            [self::STATUS_PUBLISH]
        )[0] ?? [];

        return [
            'total'    => (int) ($row['total'] ?? 0),
            'posts'    => (int) ($row['posts'] ?? 0),
            'notes'    => (int) ($row['notes'] ?? 0),
            'views'    => (int) ($row['views'] ?? 0),
            'comments' => (int) ($row['comments'] ?? 0),
        ];
    }

    /** 内容地址 */
    public static function url(array $item): string
    {
        $slug = (string) ($item['slug'] ?? '') !== '' ? (string) $item['slug'] : (string) ($item['id'] ?? '');

        return url('/' . (($item['type'] ?? 'note') === 'post' ? 'post' : 'note') . '/' . $slug);
    }

    /** 补齐显示字段：地址、分类名、作者名、日期、摘要 */
    public static function decorate(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $categoryIds = array_values(array_unique(array_filter(array_map('intval', array_column($items, 'category_id')))));
        $authorIds   = array_values(array_unique(array_filter(array_map('intval', array_column($items, 'author_id')))));

        $categories = $categoryIds === [] ? [] : DB::table('categories')->whereIn('id', $categoryIds)->get();
        $authors    = $authorIds === [] ? [] : DB::table('users')->whereIn('id', $authorIds)->get();

        $categoryMap = [];
        foreach ($categories as $category) {
            $categoryMap[(int) $category['id']] = $category;
        }

        $authorMap = [];
        foreach ($authors as $author) {
            $authorMap[(int) $author['id']] = $author;
        }

        foreach ($items as &$item) {
            $item['url']           = self::url($item);
            $item['category_name'] = (string) ($categoryMap[(int) $item['category_id']]['name'] ?? '');
            $item['category_slug'] = (string) ($categoryMap[(int) $item['category_id']]['slug'] ?? '');
            $item['author_name']   = (string) ($authorMap[(int) $item['author_id']]['nickname']
                ?? $authorMap[(int) $item['author_id']]['username']
                ?? '');
            $item['date']          = self::formatDate((string) ($item['published_at'] ?? $item['create_time'] ?? ''));
            $item['is_post']       = ($item['type'] ?? 'note') === 'post';
            $item['type_label']    = $item['is_post'] ? '文章' : '笔记';

            if (trim((string) ($item['excerpt'] ?? '')) === '') {
                $item['excerpt'] = Str::excerpt((string) ($item['content'] ?? ''), 120);
            }

            if (!isset($item['ago'])) {
                $item['ago'] = Str::ago((string) ($item['published_at'] ?? $item['create_time'] ?? ''));
            }
        }
        unset($item);

        // 话题（批量查询）
        try {
            $topicIds = array_values(array_map('intval', array_column($items, 'id')));

            $topicRows = $topicIds === [] ? [] : DB::select(
                'SELECT ct.content_id, t.name, t.slug FROM `' . DB::tableName('content_topic') . '` ct'
                . ' INNER JOIN `' . DB::tableName('topics') . '` t ON t.id = ct.topic_id'
                . ' WHERE ct.content_id IN (' . implode(',', array_fill(0, count($topicIds), '?')) . ')'
                . ' ORDER BY t.id ASC',
                $topicIds
            );

            $topicMap = [];

            foreach ($topicRows as $topicRow) {
                $topicMap[(int) $topicRow['content_id']][] = [
                    'name' => (string) $topicRow['name'],
                    'url'  => url('/topic/' . $topicRow['slug']),
                ];
            }

            foreach ($items as &$item) {
                $item['topics'] = $topicMap[(int) $item['id']] ?? [];
            }
            unset($item);
        } catch (\Throwable) {
            // 表未建立时忽略
        }

        // 标记当前访客是否已点赞（批量查询，避免逐条 N+1）
        try {
            $ids  = array_values(array_map('intval', array_column($items, 'id')));
            $hash = like_hash();
            $liked = $ids === [] ? [] : DB::table('content_likes')
                ->whereIn('content_id', $ids)
                ->where('ip_hash', $hash)
                ->get();

            $likedIds = array_map('intval', array_column($liked, 'content_id'));

            foreach ($items as &$item) {
                $item['liked'] = in_array((int) $item['id'], $likedIds, true);
            }
            unset($item);
        } catch (\Throwable) {
            // 表未建立时按未点赞处理
        }

        // 标记登录用户是否已收藏
        try {
            $userId = (int) (\Nb\Core\Auth::id() ?? 0);
            $ids    = array_values(array_map('intval', array_column($items, 'id')));

            if ($userId > 0 && $ids !== []) {
                $favorites = DB::table('content_favorites')
                    ->whereIn('content_id', $ids)
                    ->where('user_id', $userId)
                    ->get();

                $favoriteIds = array_map('intval', array_column($favorites, 'content_id'));

                foreach ($items as &$item) {
                    $item['favorited'] = in_array((int) $item['id'], $favoriteIds, true);
                }
                unset($item);
            }
        } catch (\Throwable) {
            // 表未建立时忽略
        }

        return $items;
    }

    public static function formatDate(string $datetime): string
    {
        $time = strtotime($datetime);

        return $time === false ? '' : date('Y-m-d', $time);
    }

    // ======================================================== 后台相关

    /** 后台查询（默认不含回收站） */
    public static function adminQuery(array $filters = []): QueryBuilder
    {
        $query  = DB::table('contents');
        $status = (string) ($filters['status'] ?? '');

        if ($status === '') {
            $query->where('status', '<>', 'trash');
        } elseif ($status === 'trash') {
            $query->where('status', 'trash');
        } else {
            $query->where('status', $status);
        }

        if (!empty($filters['type'])) {
            $query->where('type', (string) $filters['type']);
        }

        if (!empty($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (!empty($filters['keyword'])) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']) . '%';
            $query->whereRaw('(`title` LIKE ? OR `slug` LIKE ?)', [$keyword, $keyword]);
        }

        if (!empty($filters['author_id'])) {
            $query->where('author_id', (int) $filters['author_id']);
        }

        return $query;
    }

    public static function adminPaginate(array $filters = [], int $page = 1, int $perPage = 15): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $total   = self::adminQuery($filters)->count();

        $items = $total === 0 ? [] : self::adminQuery($filters)
            ->select('id', 'type', 'title', 'slug', 'excerpt', 'cover', 'category_id', 'author_id',
                'status', 'is_top', 'allow_comment', 'views', 'comments', 'published_at', 'create_time', 'update_time')
            ->orderBy('is_top', 'DESC')
            ->orderBy('update_time', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->get();

        $items = self::decorate($items);

        $statusLabels = [
            'draft'   => '草稿',
            'pending' => '待审',
            'publish' => '已发布',
            'private' => '私密',
            'trash'   => '回收站',
        ];

        foreach ($items as &$item) {
            $item['status_label'] = $statusLabels[$item['status']] ?? $item['status'];
            $item['update_date']  = self::formatDate((string) ($item['update_time'] ?? $item['create_time'] ?? ''));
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
        return $id <= 0 ? null : DB::table('contents')->where('id', $id)->first();
    }

    /**
     * 新建 / 更新内容
     *
     * @return array{ok:bool, message:string, id:int}
     */
    public static function save(array $data, int $id = 0): array
    {
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            return ['ok' => false, 'message' => '标题不能为空', 'id' => $id];
        }

        $type   = in_array($data['type'] ?? 'note', ['post', 'note'], true) ? (string) $data['type'] : 'note';
        $status = in_array($data['status'] ?? 'draft', ['draft', 'pending', 'publish', 'private', 'trash'], true)
            ? (string) $data['status']
            : 'draft';

        $content = (string) ($data['content'] ?? '');
        $excerpt = trim((string) ($data['excerpt'] ?? ''));

        if ($excerpt === '') {
            $excerpt = Str::excerpt($content, 120);
        }

        $slug = trim((string) ($data['slug'] ?? ''));

        // 编辑时没传 slug 就沿用原来的，避免保存一次 URL 就变了
        if ($slug === '' && $id > 0) {
            $current = self::find($id);

            if ($current !== null) {
                $slug = (string) ($current['slug'] ?? '');
            }
        }

        if ($slug === '') {
            $slug = Str::slug($title);
        }

        if ($slug === '') {
            $slug = 'c-' . date('YmdHis');
        }

        $slug = self::uniqueSlug($slug, $id);

        $publishedAt = trim((string) ($data['published_at'] ?? ''));

        if ($publishedAt !== '') {
            $publishedAt = str_replace('T', ' ', $publishedAt);

            if (strlen($publishedAt) === 16) {
                $publishedAt .= ':00';
            }
        } elseif ($status === 'publish') {
            $publishedAt = date('Y-m-d H:i:s');
        }

        if ($publishedAt === '') {
            $publishedAt = null;
        }

        $row = [
            'type'          => $type,
            'title'         => mb_substr($title, 0, 200),
            'slug'          => mb_substr($slug, 0, 200),
            'excerpt'       => mb_substr($excerpt, 0, 500),
            'content'       => $content,
            'cover'         => mb_substr(trim((string) ($data['cover'] ?? '')), 0, 255),
            'category_id'   => (int) ($data['category_id'] ?? 0),
            'author_id'     => (int) ($data['author_id'] ?? 0),
            'status'        => $status,
            'template'      => mb_substr(trim((string) ($data['template'] ?? '')), 0, 30),
            'is_top'        => (int) ($data['is_top'] ?? 0) === 1 ? 1 : 0,
            'allow_comment' => (int) ($data['allow_comment'] ?? 1) === 1 ? 1 : 0,
            'word_count'    => mb_strlen(trim(strip_tags($content))),
            'published_at'  => $publishedAt,
            'update_time'   => date('Y-m-d H:i:s'),
        ];

        if ($id > 0) {
            DB::table('contents')->where('id', $id)->update($row);

            if (array_key_exists('topics', $data)) {
                TopicModel::sync($id, (array) $data['topics']);
            }

            return ['ok' => true, 'message' => '已保存', 'id' => $id];
        }

        $row['views']       = 0;
        $row['likes']       = 0;
        $row['comments']    = 0;
        $row['create_time'] = date('Y-m-d H:i:s');

        $newId = DB::table('contents')->insert($row);

        if (array_key_exists('topics', $data)) {
            TopicModel::sync($newId, (array) $data['topics']);
        }

        return ['ok' => true, 'message' => '已创建', 'id' => $newId];
    }

    /** 移入回收站 */
    public static function trash(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return DB::table('contents')->where('id', $id)->update([
            'status'      => 'trash',
            'update_time' => date('Y-m-d H:i:s'),
        ]) >= 0;
    }

    /** 彻底删除 */
    public static function forceDelete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        DB::table('content_topic')->where('content_id', $id)->delete();
        DB::table('comments')->where('content_id', $id)->delete();

        return DB::table('contents')->where('id', $id)->delete() >= 0;
    }

    /**
     * 清空回收站：批量彻底删除 status=trash 的内容
     *
     * @return int 实际删除的条数
     */
    public static function emptyTrash(int $limit = 5000): int
    {
        $rows = DB::table('contents')->where('status', 'trash')->limit($limit)->get();
        $ids  = [];

        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return 0;
        }

        $contentTable = DB::tableName('contents');
        $topicTable   = DB::tableName('content_topic');
        $commentTable = DB::tableName('comments');
        $deleted      = 0;

        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));

            DB::statement('DELETE FROM `' . $topicTable . '` WHERE `content_id` IN (' . $in . ')');
            DB::statement('DELETE FROM `' . $commentTable . '` WHERE `content_id` IN (' . $in . ')');
            $deleted += DB::statement('DELETE FROM `' . $contentTable . '` WHERE `id` IN (' . $in . ')');
        }

        return $deleted;
    }

    /** 切换置顶 */
    public static function toggleTop(int $id): void
    {
        $item = self::find($id);

        if ($item === null) {
            return;
        }

        DB::table('contents')->where('id', $id)->update([
            'is_top'      => (int) $item['is_top'] === 1 ? 0 : 1,
            'update_time' => date('Y-m-d H:i:s'),
        ]);
    }

    /** 生成唯一 slug */
    public static function uniqueSlug(string $slug, int $excludeId = 0): string
    {
        $base    = mb_substr($slug, 0, 180);
        $candidate = $base;
        $index   = 1;

        while (true) {
            $query = DB::table('contents')->where('slug', $candidate);

            if ($excludeId > 0) {
                $query->whereRaw('`id` <> ?', [$excludeId]);
            }

            if ($query->count() === 0) {
                return $candidate;
            }

            $index++;
            $candidate = $base . '-' . $index;

            if ($index > 500) {
                return $base . '-' . time();
            }
        }
    }
}
