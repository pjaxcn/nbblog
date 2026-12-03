<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;
use Nb\Core\Str;
use Nb\Core\Mailer;

/**
 * 评论
 */
final class CommentModel
{
    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_SPAM     = 'spam';
    public const STATUS_TRASH    = 'trash';

    /** 已通过的评论，按 id 倒序（最新的在最前） */
    public static function approved(int $contentId): array
    {
        if ($contentId <= 0) {
            return [];
        }

        $rows = DB::table('comments')
            ->where('content_id', $contentId)
            ->where('status', self::STATUS_APPROVED)
            ->orderBy('id', 'DESC')
            ->get();

        if ($rows === []) {
            return [];
        }

        $userIds = array_values(array_unique(array_filter(array_map('intval', array_column($rows, 'user_id')))));
        $avatars = [];

        if ($userIds !== []) {
            foreach (DB::table('users')->whereIn('id', $userIds)->select('id', 'avatar', 'nickname')->get() as $user) {
                $avatars[(int) $user['id']] = $user;
            }
        }

        foreach ($rows as &$row) {
            $user            = $avatars[(int) $row['user_id']] ?? null;
            $row['avatar']   = (string) ($user['avatar'] ?? '');
            $row['initial']  = mb_substr(trim((string) $row['nickname']) !== '' ? (string) $row['nickname'] : '匿', 0, 1);
            $row['ago']      = Str::ago((string) ($row['create_time'] ?? ''));
            $row['website']  = (string) ($row['website'] ?? '');
            $row['replies']  = [];
        }
        unset($row);

        return $rows;
    }

    /** 两层结构：顶层评论 + 其下回复 */
    public static function tree(int $contentId): array
    {
        $rows = self::approved($contentId);

        if ($rows === []) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            $items[(int) $row['id']] = $row;
        }

        $groups = [];
        foreach ($items as $row) {
            $parentId = (int) $row['parent_id'];

            if ($parentId === 0) {
                continue;
            }

            // 若父级本身是回复，则挂到其顶层祖先下（避免深层缩进）
            while (isset($items[$parentId]) && (int) $items[$parentId]['parent_id'] !== 0) {
                $parentId = (int) $items[$parentId]['parent_id'];
            }

            $groups[$parentId][] = $row;
        }

        $tree = [];
        foreach ($items as $row) {
            if ((int) $row['parent_id'] !== 0) {
                continue;
            }

            // 顶层按最新在前；楼中楼保持「先回复的在上」的对话顺序
            $row['replies'] = array_reverse($groups[(int) $row['id']] ?? []);
            $tree[]         = $row;
        }

        return $tree;
    }

    public static function count(int $contentId): int
    {
        return DB::table('comments')
            ->where('content_id', $contentId)
            ->where('status', self::STATUS_APPROVED)
            ->count();
    }

    /** 某用户最近的评论（个人中心） */
    public static function byUser(int $userId, int $limit = 20): array
    {
        if ($userId <= 0) {
            return [];
        }

        $rows = DB::table('comments')
            ->where('user_id', $userId)
            ->whereIn('status', [self::STATUS_APPROVED, self::STATUS_PENDING])
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->get();

        if ($rows === []) {
            return [];
        }

        $contentIds = array_values(array_unique(array_map('intval', array_column($rows, 'content_id'))));
        $contents   = $contentIds === [] ? [] : DB::table('contents')
            ->whereIn('id', $contentIds)
            ->select('id', 'title', 'slug', 'type')
            ->get();

        $map = [];
        foreach ($contents as $content) {
            $map[(int) $content['id']] = $content;
        }

        foreach ($rows as &$row) {
            $content      = $map[(int) $row['content_id']] ?? null;
            $row['title'] = (string) ($content['title'] ?? '内容已删除');
            $row['url']   = $content === null ? '' : ContentModel::url($content);
            $row['ago']   = Str::ago((string) ($row['create_time'] ?? ''));
        }
        unset($row);

        return $rows;
    }

    /**
     * 新增评论
     *
     * @return array{ok:bool, message:string, id:int}
     */
    public static function create(array $data, int $contentId): array
    {
        $content = (string) ($data['content'] ?? '');

        if (mb_strlen(trim($content)) < 1) {
            return ['ok' => false, 'message' => '评论内容不能为空', 'id' => 0];
        }

        if (mb_strlen($content) > 1000) {
            return ['ok' => false, 'message' => '评论最多 1000 字', 'id' => 0];
        }

        $ip = (string) ($data['ip'] ?? '');

        // 频率限制：同一 IP 的评论间隔与每小时上限
        if ($ip !== '') {
            $interval = max(1, (int) setting('comment.interval', '60'));
            $recent   = DB::table('comments')
                ->where('ip', $ip)
                ->whereRaw('`create_time` > ?', [date('Y-m-d H:i:s', time() - $interval)])
                ->count();

            if ($recent > 0) {
                return ['ok' => false, 'message' => '评论太快了，请 ' . $interval . ' 秒后再试', 'id' => 0];
            }

            $hourlyLimit = (int) setting('comment.hourly_limit', '20');

            if ($hourlyLimit > 0) {
                $hourly = DB::table('comments')
                    ->where('ip', $ip)
                    ->whereRaw('`create_time` > ?', [date('Y-m-d H:i:s', time() - 3600)])
                    ->count();

                if ($hourly >= $hourlyLimit) {
                    return ['ok' => false, 'message' => '本小时评论已达上限，请稍后再试', 'id' => 0];
                }
            }
        }

        // 最少字数（挡掉「顶」「666」这类灌水）
        $minLength = (int) setting('comment.min_length', '1');

        if ($minLength > 1 && mb_strlen(trim($content)) < $minLength) {
            return ['ok' => false, 'message' => '评论至少 ' . $minLength . ' 个字', 'id' => 0];
        }

        // 同一 IP 24 小时内不允许提交完全相同的内容
        if ($ip !== '' && (string) setting('comment.block_repeat', '1') === '1') {
            $duplicate = DB::table('comments')
                ->where('ip', $ip)
                ->where('content', $content)
                ->whereRaw('`create_time` > ?', [date('Y-m-d H:i:s', time() - 86400)])
                ->count();

            if ($duplicate > 0) {
                return ['ok' => false, 'message' => '这条评论刚刚已经发过了', 'id' => 0];
            }
        }

        $sensitive = array_filter(array_map('trim', explode(',', (string) setting('comment.sensitive', ''))));
        foreach ($sensitive as $word) {
            if ($word !== '' && str_contains($content, $word)) {
                return ['ok' => false, 'message' => '评论包含不合适的内容', 'id' => 0];
            }
        }

        $audit  = (string) setting('comment.audit', '1') === '1';
        $status = $audit ? self::STATUS_PENDING : self::STATUS_APPROVED;

        $id = DB::table('comments')->insert([
            'content_id' => $contentId,
            'user_id'    => (int) ($data['user_id'] ?? 0),
            'parent_id'  => (int) ($data['parent_id'] ?? 0),
            'nickname'   => mb_substr((string) ($data['nickname'] ?? '访客'), 0, 50),
            'email'      => mb_substr((string) ($data['email'] ?? ''), 0, 120),
            'website'    => mb_substr((string) ($data['website'] ?? ''), 0, 120),
            'content'    => $content,
            'status'     => $status,
            'ip'         => $ip,
            'user_agent' => mb_substr((string) ($data['user_agent'] ?? ''), 0, 255),
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        DB::statement(
            'UPDATE `' . DB::tableName('contents') . '` SET `comments` = `comments` + 1 WHERE `id` = ?',
            [$contentId]
        );

        // 邮件通知（失败不影响评论本身）
        try {
            if (\Nb\Core\Mailer::enabled()) {
                $target = DB::table('contents')
                    ->where('id', $contentId)
                    ->select('id', 'title', 'slug', 'type', 'author_id')
                    ->first();

                if ($target !== null) {
                    $target['url'] = ContentModel::url($target);

                    $parentRow = (int) ($data['parent_id'] ?? 0) > 0
                        ? DB::table('comments')
                            ->where('id', (int) $data['parent_id'])
                            ->select('id', 'user_id', 'email', 'nickname')
                            ->first()
                        : null;

                    \Nb\Core\Mailer::notifyComment([
                        'nickname' => (string) ($data['nickname'] ?? '访客'),
                        'email'    => (string) ($data['email'] ?? ''),
                        'content'  => $content,
                    ], $target, $parentRow);
                }
            }
        } catch (\Throwable $e) {
            // 忽略邮件异常
        }

        return [
            'ok'      => true,
            'message' => $audit ? '评论已提交，审核通过后显示' : '评论成功',
            'id'      => $id,
        ];
    }

    // ======================================================== 后台

    public static function adminQuery(array $filters = []): \Nb\Core\QueryBuilder
    {
        $query  = DB::table('comments');
        $status = (string) ($filters['status'] ?? '');

        if ($status !== '') {
            $query->where('status', $status);
        }

        if (!empty($filters['keyword'])) {
            $keyword = '%' . str_replace(['%', '_'], ['\%', '\_'], (string) $filters['keyword']) . '%';
            $query->whereRaw('(`content` LIKE ? OR `nickname` LIKE ?)', [$keyword, $keyword]);
        }

        if (!empty($filters['content_id'])) {
            $query->where('content_id', (int) $filters['content_id']);
        }

        return $query;
    }

    public static function adminPaginate(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $total   = self::adminQuery($filters)->count();

        $items = $total === 0 ? [] : self::adminQuery($filters)
            ->orderBy('id', 'DESC')
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->get();

        if ($items !== []) {
            $contentIds = array_values(array_unique(array_map('intval', array_column($items, 'content_id'))));
            $contents   = $contentIds === [] ? [] : DB::table('contents')
                ->whereIn('id', $contentIds)
                ->select('id', 'title', 'slug', 'type')
                ->get();

            $map = [];
            foreach ($contents as $content) {
                $map[(int) $content['id']] = $content;
            }

            $labels = [
                self::STATUS_PENDING  => '待审核',
                self::STATUS_APPROVED => '已通过',
                self::STATUS_SPAM     => '垃圾',
                self::STATUS_TRASH    => '回收站',
            ];

            // 头像：登录用户取 users.avatar，访客显示昵称首字母
            $userIds = array_values(array_unique(array_filter(array_map(
                'intval',
                array_column($items, 'user_id')
            ))));

            $avatars = [];

            if ($userIds !== []) {
                foreach (DB::table('users')->whereIn('id', $userIds)->select('id', 'avatar')->get() as $row) {
                    $avatars[(int) $row['id']] = (string) ($row['avatar'] ?? '');
                }
            }

            foreach ($items as &$item) {
                $content            = $map[(int) $item['content_id']] ?? null;
                $item['title']      = (string) ($content['title'] ?? '内容已删除');
                $item['url']        = $content === null ? '' : ContentModel::url($content);
                $item['ago']        = Str::ago((string) ($item['create_time'] ?? ''));
                $item['status_label'] = $labels[$item['status']] ?? $item['status'];

                $nickname = (string) ($item['nickname'] ?? '');
                $item['avatar']  = $avatars[(int) ($item['user_id'] ?? 0)] ?? '';
                $item['initial'] = mb_substr($nickname !== '' ? $nickname : '匿', 0, 1);
            }
            unset($item);
        }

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

    public static function counts(): array
    {
        $rows   = DB::select(
            'SELECT `status`, COUNT(*) AS c FROM `' . DB::tableName('comments') . '` GROUP BY `status`'
        );

        $counts = [
            'all'      => 0,
            self::STATUS_PENDING  => 0,
            self::STATUS_APPROVED => 0,
            self::STATUS_SPAM     => 0,
            self::STATUS_TRASH    => 0,
        ];

        foreach ($rows as $row) {
            $status                  = (string) $row['status'];
            $counts[$status]         = (int) $row['c'];
            $counts['all']          += (int) $row['c'];
        }

        return $counts;
    }

    public static function setStatus(int $id, string $status): bool
    {
        if ($id <= 0 || !in_array($status, [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_SPAM, self::STATUS_TRASH], true)) {
            return false;
        }

        return DB::table('comments')->where('id', $id)->update([
            'status'      => $status,
            'update_time' => date('Y-m-d H:i:s'),
        ]) >= 0;
    }

    public static function deleteOne(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $comment = DB::table('comments')->where('id', $id)->first();

        if ($comment === null) {
            return false;
        }

        DB::table('comments')->where('id', $id)->delete();

        if ($comment['status'] === self::STATUS_APPROVED) {
            DB::statement(
                'UPDATE `' . DB::tableName('contents') . '` SET `comments` = GREATEST(`comments` - 1, 0) WHERE `id` = ?',
                [(int) $comment['content_id']]
            );
        }

        return true;
    }
}
