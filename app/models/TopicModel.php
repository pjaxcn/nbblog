<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;

/**
 * 话题
 */
final class TopicModel
{
    /**
     * 同步某篇内容的话题（按名字，逗号分隔或数组）
     *
     * @param array<int, string> $names
     */
    public static function sync(int $contentId, array $names): void
    {
        if ($contentId <= 0) {
            return;
        }

        try {
            DB::table('content_topic')->where('content_id', $contentId)->delete();

            $clean = [];

            foreach ($names as $name) {
                $name = trim((string) $name);

                if ($name === '') {
                    continue;
                }

                $clean[mb_substr($name, 0, 50)] = true;
            }

            foreach (array_keys($clean) as $name) {
                $row = DB::table('topics')->where('name', $name)->first();

                if ($row === null) {
                    $slug = \Nb\Core\Str::slug($name);

                    if ($slug === '') {
                        $slug = 't-' . substr(md5($name), 0, 8);
                    }

                    if (DB::table('topics')->where('slug', $slug)->count() > 0) {
                        $slug .= '-' . substr(md5($name), 0, 4);
                    }

                    $topicId = DB::table('topics')->insert([
                        'name'          => $name,
                        'slug'          => mb_substr($slug, 0, 80),
                        'content_count' => 0,
                        'create_time'   => date('Y-m-d H:i:s'),
                    ]);
                } else {
                    $topicId = (int) $row['id'];
                }

                DB::table('content_topic')->insert([
                    'content_id' => $contentId,
                    'topic_id'   => $topicId,
                ]);
            }

            // 重算话题计数
            DB::statement(
                'UPDATE `' . DB::tableName('topics') . '` SET `content_count` = ('
                . 'SELECT COUNT(*) FROM `' . DB::tableName('content_topic') . '` WHERE `topic_id` = `' . DB::tableName('topics') . '`.`id`)'
            );
        } catch (\Throwable $e) {
            // 话题同步失败不影响内容保存，但记日志便于排查
            \Nb\Core\Log::error('话题同步失败', ['content' => $contentId, 'message' => $e->getMessage()]);
        }
    }

    /** 某篇内容的话题名（逗号分隔） */
    public static function namesOf(int $contentId): string
    {
        if ($contentId <= 0) {
            return '';
        }

        try {
            $rows = DB::select(
                'SELECT t.name FROM `' . DB::tableName('content_topic') . '` ct'
                . ' INNER JOIN `' . DB::tableName('topics') . '` t ON t.id = ct.topic_id'
                . ' WHERE ct.content_id = ? ORDER BY t.id ASC',
                [$contentId]
            );
        } catch (\Throwable) {
            return '';
        }

        return implode(',', array_map(static fn (array $row): string => (string) $row['name'], $rows));
    }

    public static function all(int $limit = 0): array
    {
        $query = DB::table('topics')->orderBy('content_count', 'DESC')->orderBy('id', 'ASC');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $rows = $query->get();

        foreach ($rows as &$row) {
            $row['count'] = (int) ($row['content_count'] ?? 0);
            $row['url']   = url('/topic/' . $row['slug']);
        }
        unset($row);

        return $rows;
    }

    public static function findBySlug(string $slug): ?array
    {
        if ($slug === '') {
            return null;
        }

        $row = DB::table('topics')->whereRaw('(`slug` = ? OR `id` = ?)', [$slug, (int) $slug])->first();

        if ($row === null) {
            return null;
        }

        $row['url'] = url('/topic/' . $row['slug']);

        return $row;
    }

    /** 某话题下的内容 id 列表 */
    public static function contentIds(int $topicId): array
    {
        $rows = DB::table('content_topic')->where('topic_id', $topicId)->select('content_id')->get();

        return array_map(static fn (array $row): int => (int) $row['content_id'], $rows);
    }
}
