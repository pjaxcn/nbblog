<?php
/**
 * 数据转移：把 emlog / Z-Blog PHP / WordPress 的数据映射到 nbblog
 *
 * 两步走：先 collect() 解析成统一结构（预览用），再 import() 写库
 */

declare(strict_types=1);

namespace NbPlugin\DataMigrate;

use Nb\Core\DB;

final class Importer
{
    public const SOURCES = [
        'wordpress' => 'WordPress',
        'zblog'     => 'Z-Blog PHP',
        'emlog'     => 'emlog',
    ];

    private string $source;

    private int $authorId;

    public function __construct(string $source, int $authorId)
    {
        $this->source   = $source;
        $this->authorId = $authorId;
    }

    // ------------------------------------------------------------ 解析（预览）

    /**
     * @return array{categories:array, posts:array, comments:array, skipped:array}
     */
    public function collect(string $file): array
    {
        $ext = strtolower((string) pathinfo($file, PATHINFO_EXTENSION));

        if ($ext === 'xml') {
            return $this->fromWxr($file);
        }

        $sql = (string) file_get_contents($file);

        if ($sql === '') {
            throw new \RuntimeException('文件是空的');
        }

        $dump = SqlDump::parse($sql);

        if ($dump->rowCount() === 0) {
            throw new \RuntimeException('没有从 SQL 里解析出任何数据，请确认是数据库导出的 .sql 文件');
        }

        return match ($this->source) {
            'wordpress' => $this->fromWordPress($dump),
            'zblog'     => $this->fromZBlog($dump),
            'emlog'     => $this->fromEmlog($dump),
            default     => throw new \RuntimeException('不支持的来源'),
        };
    }

    // ------------------------------------------------------------ WordPress

    private function fromWordPress(SqlDump $dump): array
    {
        $posts    = $dump->table('wp_posts', 'posts');
        $terms    = $dump->table('wp_terms', 'terms');
        $taxonomy = $dump->table('wp_term_taxonomy', 'term_taxonomy');
        $rel      = $dump->table('wp_term_relationships', 'term_relationships');
        $comments = $dump->table('wp_comments', 'comments');

        if ($posts === []) {
            throw new \RuntimeException('没找到 WordPress 的文章表（wp_posts），请检查导出的数据库是否完整');
        }

        // term_id => ['name','slug','taxonomy']
        $termMap = [];

        foreach ($terms as $term) {
            $termMap[(int) ($term['term_id'] ?? 0)] = [
                'name' => (string) ($term['name'] ?? ''),
                'slug' => (string) ($term['slug'] ?? ''),
            ];
        }

        $taxMap = [];

        foreach ($taxonomy as $row) {
            $termId = (int) ($row['term_id'] ?? 0);
            $taxMap[(int) ($row['term_taxonomy_id'] ?? 0)] = [
                'term_id'  => $termId,
                'taxonomy' => (string) ($row['taxonomy'] ?? ''),
                'name'     => $termMap[$termId]['name'] ?? '',
                'slug'     => $termMap[$termId]['slug'] ?? '',
            ];
        }

        // object_id => ['category' => name, 'tags' => []]
        $objectTax = [];

        foreach ($rel as $row) {
            $objectId = (int) ($row['object_id'] ?? 0);
            $taxId    = (int) ($row['term_taxonomy_id'] ?? 0);
            $tax      = $taxMap[$taxId] ?? null;

            if ($objectId <= 0 || $tax === null || $tax['name'] === '') {
                continue;
            }

            if ($tax['taxonomy'] === 'category') {
                $objectTax[$objectId]['category'] = $tax['name'];
                $objectTax[$objectId]['category_slug'] = $tax['slug'];
            } elseif ($tax['taxonomy'] === 'post_tag') {
                $objectTax[$objectId]['tags'][] = $tax['name'];
            }
        }

        $out = ['categories' => [], 'posts' => [], 'comments' => [], 'skipped' => []];

        // 所有分类（含没有文章的）
        foreach ($taxMap as $tax) {
            if ($tax['taxonomy'] === 'category' && $tax['name'] !== '') {
                $out['categories'][$tax['name']] = [
                    'name'        => $tax['name'],
                    'slug'        => $tax['slug'] !== '' ? $tax['slug'] : $this->slug($tax['name']),
                    'description' => '',
                ];
            }
        }

        $postMap = [];

        foreach ($posts as $post) {
            $type   = (string) ($post['post_type'] ?? '');
            $status = (string) ($post['post_status'] ?? '');

            if ($type !== 'post' && $type !== 'page') {
                continue;
            }

            if (!in_array($status, ['publish', 'draft', 'pending'], true)) {
                continue;
            }

            $id    = (int) ($post['ID'] ?? $post['id'] ?? 0);
            $title = trim((string) ($post['post_title'] ?? ''));
            $body  = (string) ($post['post_content'] ?? '');

            if ($title === '' && trim($body) === '') {
                $out['skipped'][] = '空文章 #' . $id;
                continue;
            }

            if ($type === 'page') {
                continue;
            }

            $slug = trim((string) ($post['post_name'] ?? ''));
            $date = (string) ($post['post_date'] ?? $post['post_date_gmt'] ?? '');

            $postMap[$id] = $title;

            $out['posts'][] = [
                'title'        => $title !== '' ? $title : '无标题',
                'slug'         => $slug !== '' ? $slug : $this->slug($title, $id),
                'content'      => $body,
                'excerpt'      => (string) ($post['post_excerpt'] ?? ''),
                'created_at'   => $this->datetime($date),
                'category'     => (string) ($objectTax[$id]['category'] ?? ''),
                'category_slug' => (string) ($objectTax[$id]['category_slug'] ?? ''),
                'tags'         => array_values(array_unique((array) ($objectTax[$id]['tags'] ?? []))),
                'views'        => 0,
                'source_id'    => $id,
                'status'       => $status === 'publish' ? 'publish' : 'draft',
            ];
        }

        foreach ($comments as $comment) {
            $postId = (int) ($comment['comment_post_ID'] ?? 0);
            $body   = trim((string) ($comment['comment_content'] ?? ''));

            if ($body === '' || !isset($postMap[$postId])) {
                continue;
            }

            if ((string) ($comment['comment_approved'] ?? '') === '0') {
                continue;
            }

            $out['comments'][] = [
                'post_slug'  => '',
                'post_id'    => $postId,
                'author'     => (string) (($comment['comment_author'] ?? '') ?: '匿名'),
                'email'      => (string) ($comment['comment_author_email'] ?? ''),
                'website'    => (string) ($comment['comment_author_url'] ?? ''),
                'content'    => $body,
                'created_at' => $this->datetime((string) ($comment['comment_date'] ?? '')),
            ];
        }

        return $this->finish($out, $postMap);
    }

    // ------------------------------------------------------------ Z-Blog PHP

    private function fromZBlog(SqlDump $dump): array
    {
        $posts      = $dump->table('zbp_post', 'post');
        $categories = $dump->table('zbp_category', 'category');
        $tags       = $dump->table('zbp_tag', 'tag');
        $comments   = $dump->table('zbp_comment', 'comment');

        if ($posts === []) {
            throw new \RuntimeException('没找到 Z-Blog 的文章表（zbp_post），请确认导出的数据库是否正确');
        }

        $catMap  = [];
        $tagName = [];

        foreach ($categories as $cat) {
            $name = trim((string) ($cat['cate_Name'] ?? ''));
            $id   = (int) ($cat['cate_ID'] ?? 0);

            if ($name === '') {
                continue;
            }

            $catMap[$id] = $name;
        }

        foreach ($tags as $tag) {
            $id = (int) ($tag['tag_ID'] ?? 0);

            if ($id > 0) {
                $tagName[$id] = trim((string) ($tag['tag_Name'] ?? ''));
            }
        }

        $out = ['categories' => [], 'posts' => [], 'comments' => [], 'skipped' => []];

        foreach ($catMap as $name) {
            $out['categories'][$name] = ['name' => $name, 'slug' => $this->slug($name), 'description' => ''];
        }

        $postMap = [];

        foreach ($posts as $post) {
            $status = (int) ($post['log_Status'] ?? 0);

            if ($status !== 0) {
                continue;   // 只导入已发布
            }

            $id    = (int) ($post['log_ID'] ?? 0);
            $title = trim((string) ($post['log_Title'] ?? ''));
            $body  = (string) ($post['log_Content'] ?? '');

            if ($title === '' && trim($body) === '') {
                continue;
            }

            $postMap[$id] = $title;

            // 标签：log_Tag 是 "{1}{2}{3}" 形式
            $tagIds = [];
            $rawTag = (string) ($post['log_Tag'] ?? '');

            if (preg_match_all('/\{(\d+)\}/', $rawTag, $m)) {
                $tagIds = array_map('intval', $m[1]);
            } elseif (trim($rawTag) !== '') {
                $tagIds = array_map('intval', array_filter(explode(',', $rawTag)));
            }

            $names = [];

            foreach ($tagIds as $tagId) {
                if (($tagName[$tagId] ?? '') !== '') {
                    $names[] = $tagName[$tagId];
                }
            }

            $out['posts'][] = [
                'title'         => $title !== '' ? $title : '无标题',
                'slug'          => (string) (($post['log_Alias'] ?? '') ?: $this->slug($title, $id)),
                'content'       => $body,
                'excerpt'       => (string) ($post['log_Intro'] ?? ''),
                'created_at'    => $this->datetime((string) ($post['log_PostTime'] ?? '')),
                'category'      => $catMap[(int) ($post['log_CateID'] ?? 0)] ?? '',
                'category_slug' => '',
                'tags'          => array_values(array_unique($names)),
                'views'         => (int) ($post['log_ViewNums'] ?? 0),
                'source_id'     => $id,
                'status'        => 'publish',
            ];
        }

        foreach ($comments as $comment) {
            $postId = (int) ($comment['comm_LogID'] ?? 0);
            $body   = trim((string) ($comment['comm_Content'] ?? ''));

            if ($body === '' || !isset($postMap[$postId])) {
                continue;
            }

            $out['comments'][] = [
                'post_slug'  => '',
                'post_id'    => $postId,
                'author'     => (string) (($comment['comm_Name'] ?? '') ?: '匿名'),
                'email'      => (string) ($comment['comm_Email'] ?? ''),
                'website'    => (string) ($comment['comm_HomePage'] ?? ''),
                'content'    => $body,
                'created_at' => $this->datetime((string) ($comment['comm_PostTime'] ?? '')),
            ];
        }

        return $this->finish($out, $postMap);
    }

    // ------------------------------------------------------------ emlog

    private function fromEmlog(SqlDump $dump): array
    {
        $posts      = $dump->table('blog', 'emlog_blog');
        $categories = $dump->table('sort', 'emlog_sort');
        $tags       = $dump->table('tag', 'emlog_tag');
        $comments   = $dump->table('comment', 'emlog_comment');

        if ($posts === []) {
            throw new \RuntimeException('没找到 emlog 的文章表（emlog_blog），请确认导出的数据库是否正确');
        }

        $catMap = [];

        foreach ($categories as $cat) {
            $name = trim((string) ($cat['sortname'] ?? ''));

            if ($name === '') {
                continue;
            }

            $catMap[(int) ($cat['sid'] ?? 0)] = $name;
        }

        // 标签：tid / tagname / gid（文章 id）
        $tagByPost = [];

        foreach ($tags as $tag) {
            $gid  = (int) ($tag['gid'] ?? 0);
            $name = trim((string) ($tag['tagname'] ?? ''));

            if ($gid > 0 && $name !== '') {
                $tagByPost[$gid][] = $name;
            }
        }

        $out = ['categories' => [], 'posts' => [], 'comments' => [], 'skipped' => []];

        foreach ($catMap as $name) {
            $out['categories'][$name] = ['name' => $name, 'slug' => $this->slug($name), 'description' => ''];
        }

        $postMap = [];

        foreach ($posts as $post) {
            $hide = (string) ($post['hide'] ?? 'n');

            if ($hide === 'y') {
                continue;   // 私密文章跳过
            }

            $id    = (int) ($post['gid'] ?? 0);
            $title = trim((string) ($post['title'] ?? ''));
            $body  = (string) ($post['content'] ?? '');

            if ($title === '' && trim($body) === '') {
                continue;
            }

            $postMap[$id] = $title;

            $out['posts'][] = [
                'title'         => $title !== '' ? $title : '无标题',
                'slug'          => (string) (($post['alias'] ?? '') ?: $this->slug($title, $id)),
                'content'       => $body,
                'excerpt'       => (string) ($post['excerpt'] ?? ''),
                'created_at'    => $this->datetime((string) ($post['date'] ?? '')),
                'category'      => $catMap[(int) ($post['sortid'] ?? 0)] ?? '',
                'category_slug' => '',
                'tags'          => array_values(array_unique($tagByPost[$id] ?? [])),
                'views'         => (int) ($post['views'] ?? 0),
                'source_id'     => $id,
                'status'        => 'publish',
            ];
        }

        foreach ($comments as $comment) {
            $postId = (int) ($comment['gid'] ?? 0);
            $body   = trim((string) ($comment['comment'] ?? ''));

            if ($body === '' || !isset($postMap[$postId])) {
                continue;
            }

            if ((string) ($comment['hide'] ?? 'n') === 'y') {
                continue;
            }

            $out['comments'][] = [
                'post_slug'  => '',
                'post_id'    => $postId,
                'author'     => (string) (($comment['poster'] ?? '') ?: '匿名'),
                'email'      => (string) ($comment['mail'] ?? ''),
                'website'    => (string) ($comment['url'] ?? ''),
                'content'    => $body,
                'created_at' => $this->datetime((string) ($comment['date'] ?? '')),
            ];
        }

        return $this->finish($out, $postMap);
    }

    // ------------------------------------------------------------ WXR（WordPress 导出 XML）

    private function fromWxr(string $file): array
    {
        $xml = @simplexml_load_file($file, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NOERROR);

        if ($xml === false) {
            throw new \RuntimeException('XML 解析失败，请确认是 WordPress 导出的 .xml 文件');
        }

        $ns      = $xml->getNamespaces(true);
        $content = $ns['content'] ?? 'http://purl.org/rss/1.0/modules/content/';
        $dc      = $ns['dc'] ?? 'http://purl.org/dc/elements/1.1/';

        $out = ['categories' => [], 'posts' => [], 'comments' => [], 'skipped' => []];

        foreach ($xml->channel->item as $item) {
            $itemNs = $item->getNamespaces(true);
            $c      = $item->children($itemNs['content'] ?? $content);
            $d      = $item->children($itemNs['dc'] ?? $dc);

            $cats = [];

            foreach ($item->category as $cat) {
                $domain = (string) $cat['domain'];
                $name   = trim((string) $cat);

                if ($name === '') {
                    continue;
                }

                if ($domain === 'category') {
                    $out['categories'][$name] = ['name' => $name, 'slug' => $this->slug($name), 'description' => ''];
                    $cats['category'] = $name;
                } elseif ($domain === 'post_tag') {
                    $cats['tags'][] = $name;
                }
            }

            $type = (string) $item->children($itemNs['wp'] ?? 'http://wordpress.org/export/1.2/')->post_type;

            if ($type !== '' && $type !== 'post') {
                continue;
            }

            $title = trim((string) $item->title);
            $body  = (string) ($c->encoded ?? '');
            $date  = (string) $item->pubDate;

            if ($title === '' && trim($body) === '') {
                continue;
            }

            $slug = '';
            $link = (string) $item->link;

            if ($link !== '' && preg_match('#/([^/]+)/?$#', $link, $m)) {
                $slug = $m[1];
            }

            $status = strtolower((string) $item->children($itemNs['wp'] ?? 'http://wordpress.org/export/1.2/')->status);
            $out['posts'][] = [
                'title'         => $title !== '' ? $title : '无标题',
                'slug'          => $slug !== '' ? $slug : $this->slug($title, count($out['posts']) + 1),
                'content'       => $body,
                'excerpt'       => (string) $item->children($itemNs['excerpt'] ?? 'http://wordpress.org/export/1.2/excerpt/')->encoded,
                'created_at'    => $this->datetime($date),
                'category'      => (string) ($cats['category'] ?? ''),
                'category_slug' => '',
                'tags'          => array_values(array_unique((array) ($cats['tags'] ?? []))),
                'views'         => 0,
                'source_id'     => count($out['posts']) + 1,
                'status'        => $status === 'draft' ? 'draft' : 'publish',
            ];
        }

        return $this->finish($out, []);
    }

    // ------------------------------------------------------------ 工具

    /** 分类去重、评论挂到 slug */
    private function finish(array $out, array $postMap): array
    {
        $out['categories'] = array_values($out['categories'] ?? []);

        // 评论按文章 id 对上 slug
        $slugById = [];

        foreach ($out['posts'] as $index => $post) {
            $slugById[(int) $post['source_id']] = (string) $post['slug'];
            $out['posts'][$index]['tags'] = array_values(array_unique(array_filter((array) $post['tags'])));
        }

        $comments = [];

        foreach ($out['comments'] ?? [] as $comment) {
            $slug = $slugById[(int) $comment['post_id']] ?? '';

            if ($slug === '') {
                continue;
            }

            $comment['post_slug'] = $slug;
            unset($comment['post_id']);
            $comments[] = $comment;
        }

        $out['comments'] = $comments;

        return $out;
    }

    private function datetime(string $value): string
    {
        $value = trim($value);

        if ($value === '' || $value === '0') {
            return date('Y-m-d H:i:s');
        }

        if (is_numeric($value)) {
            // emlog / zblog 用时间戳
            return date('Y-m-d H:i:s', (int) $value);
        }

        $time = strtotime($value);

        return $time !== false ? date('Y-m-d H:i:s', $time) : date('Y-m-d H:i:s');
    }

    private function slug(string $text, int $fallback = 0): string
    {
        $slug = '';

        try {
            $slug = (string) \Nb\Core\Str::slug($text);
        } catch (\Throwable) {
            $slug = '';
        }

        $slug = preg_replace('/[^A-Za-z0-9\-_]/', '', $slug) ?: '';

        if ($slug === '') {
            $slug = 'post-' . ($fallback > 0 ? $fallback : substr(md5($text . microtime()), 0, 6));
        }

        return mb_substr($slug, 0, 180);
    }

    // ------------------------------------------------------------ 写库

    /**
     * @return array{categories:int, posts:int, comments:int, tags:int, skipped_posts:int, skipped_comments:int}
     */
    public function import(array $data): array
    {
        $stat = ['categories' => 0, 'posts' => 0, 'comments' => 0, 'tags' => 0, 'skipped_posts' => 0, 'skipped_comments' => 0];

        // 1. 分类
        $categoryIds = [];
        $sort        = 10;

        foreach ((array) ($data['categories'] ?? []) as $category) {
            $name = trim((string) ($category['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $exists = DB::table('categories')->where('name', $name)->first();

            if ($exists !== null) {
                $categoryIds[$name] = (int) $exists['id'];
                continue;
            }

            $slug = trim((string) ($category['slug'] ?? '')) ?: $this->slug($name);

            if (DB::table('categories')->where('slug', $slug)->count() > 0) {
                $slug = $slug . '-' . substr(md5($name . microtime()), 0, 4);
            }

            $categoryIds[$name] = (int) DB::table('categories')->insert([
                'parent_id'   => 0,
                'name'        => mb_substr($name, 0, 50),
                'slug'        => mb_substr($slug, 0, 80),
                'description' => mb_substr((string) ($category['description'] ?? ''), 0, 255),
                'icon'        => '',
                'sort'        => $sort,
                'status'      => 1,
                'create_time' => date('Y-m-d H:i:s'),
                'update_time' => date('Y-m-d H:i:s'),
            ]);

            $sort += 10;
            $stat['categories']++;
        }

        // 2. 文章
        $postIdBySlug = [];

        foreach ((array) ($data['posts'] ?? []) as $post) {
            $title = trim((string) ($post['title'] ?? ''));
            $body  = (string) ($post['content'] ?? '');
            $slug  = trim((string) ($post['slug'] ?? ''));

            if ($title === '' && trim(strip_tags($body)) === '') {
                $stat['skipped_posts']++;
                continue;
            }

            if ($slug === '') {
                $slug = $this->slug($title);
            }

            // slug 冲突就加后缀，避免导入中断
            $finalSlug = $slug;
            $n         = 1;

            while (DB::table('contents')->where('slug', $finalSlug)->count() > 0 && DB::table('contents')->where('slug', $finalSlug)->where('type', 'post')->count() > 0) {
                $finalSlug = $slug . '-' . $n;
                $n++;

                if ($n > 50) {
                    $finalSlug = $slug . '-' . substr(md5(microtime()), 0, 4);
                    break;
                }
            }

            $categoryName = trim((string) ($post['category'] ?? ''));
            $excerpt      = trim((string) ($post['excerpt'] ?? ''));

            if ($excerpt === '') {
                $excerpt = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($body)) ?: ''), 0, 180);
            }

            $contentId = (int) DB::table('contents')->insert([
                'type'          => 'post',
                'title'         => mb_substr($title !== '' ? $title : '无标题', 0, 200),
                'slug'          => mb_substr($finalSlug, 0, 200),
                'excerpt'       => mb_substr($excerpt, 0, 500),
                'content'       => $body,
                'cover'         => '',
                'category_id'   => $categoryIds[$categoryName] ?? 0,
                'author_id'     => $this->authorId,
                'status'        => (string) ($post['status'] ?? 'publish') === 'draft' ? 'draft' : 'publish',
                'template'      => 'default',
                'extra'         => '',
                'is_top'        => 0,
                'allow_comment' => 1,
                'views'         => max(0, (int) ($post['views'] ?? 0)),
                'likes'         => 0,
                'comments'      => 0,
                'word_count'    => mb_strlen(trim(strip_tags($body))),
                'published_at'  => (string) ($post['created_at'] ?? date('Y-m-d H:i:s')),
                'create_time'   => date('Y-m-d H:i:s'),
                'update_time'   => date('Y-m-d H:i:s'),
            ]);

            $stat['posts']++;
            $postIdBySlug[$slug] = $contentId;

            // 标签 → 话题
            foreach ((array) ($post['tags'] ?? []) as $tag) {
                $tag = trim((string) $tag);

                if ($tag === '') {
                    continue;
                }

                $topic = DB::table('topics')->where('name', $tag)->first();
                $topicId = 0;

                if ($topic === null) {
                    $topicSlug = $this->slug($tag);

                    if (DB::table('topics')->where('slug', $topicSlug)->count() > 0) {
                        $topicSlug = $topicSlug . '-' . substr(md5($tag . microtime()), 0, 4);
                    }

                    $topicId = (int) DB::table('topics')->insert([
                        'name'         => mb_substr($tag, 0, 50),
                        'slug'         => mb_substr($topicSlug, 0, 80),
                        'content_count' => 0,
                        'create_time'  => date('Y-m-d H:i:s'),
                    ]);
                    $stat['tags']++;
                } else {
                    $topicId = (int) $topic['id'];
                }

                if ($topicId > 0) {
                    DB::table('content_topic')->insert([
                        'content_id' => $contentId,
                        'topic_id'   => $topicId,
                    ]);

                    DB::statement(
                        'UPDATE `' . DB::tableName('topics') . '` SET `content_count` = ('
                        . 'SELECT COUNT(*) FROM `' . DB::tableName('content_topic') . '` WHERE `topic_id` = ?'
                        . ') WHERE `id` = ?',
                        [$topicId, $topicId]
                    );
                }
            }
        }

        // 3. 评论
        foreach ((array) ($data['comments'] ?? []) as $comment) {
            $slug    = (string) ($comment['post_slug'] ?? '');
            $content = trim((string) ($comment['content'] ?? ''));

            if ($slug === '' || $content === '') {
                $stat['skipped_comments']++;
                continue;
            }

            $contentId = $postIdBySlug[$slug] ?? 0;

            if ($contentId === 0) {
                $row = DB::table('contents')->where('slug', $slug)->first();
                $contentId = (int) ($row['id'] ?? 0);
            }

            if ($contentId === 0) {
                $stat['skipped_comments']++;
                continue;
            }

            DB::table('comments')->insert([
                'content_id' => $contentId,
                'user_id'    => 0,
                'parent_id'  => 0,
                'nickname'   => mb_substr((string) (($comment['author'] ?? '') ?: '匿名'), 0, 50),
                'email'      => mb_substr((string) ($comment['email'] ?? ''), 0, 120),
                'website'    => mb_substr((string) ($comment['website'] ?? ''), 0, 120),
                'content'    => $content,
                'status'     => 'approved',
                'ip'         => '',
                'user_agent' => 'migrated',
                'create_time' => (string) ($comment['created_at'] ?? date('Y-m-d H:i:s')),
                'update_time' => date('Y-m-d H:i:s'),
            ]);

            $stat['comments']++;
            DB::statement(
                'UPDATE `' . DB::tableName('contents') . '` SET `comments` = ('
                . 'SELECT COUNT(*) FROM `' . DB::tableName('comments') . '` WHERE `content_id` = ? AND `status` = ?'
                . ') WHERE `id` = ?',
                [$contentId, 'approved', $contentId]
            );
        }

        return $stat;
    }
}
