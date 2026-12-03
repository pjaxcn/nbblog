<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Hook;
use Nb\Core\HttpException;
use Nb\Core\Markdown;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\Str;
use Nb\Core\View;
use Nb\Model\CommentModel;
use Nb\Model\ContentModel;

/**
 * 内容详情（文章 / 笔记）
 */
final class ContentController
{
    public function post(Request $request, string $slug): Response
    {
        return $this->show($request, 'post', $slug);
    }

    /**
     * 笔记没有详情页：旧链接统一回首页（笔记内容直接显示在时间线卡片里）
     */
    public function note(Request $request, string $slug): Response
    {
        return Response::redirect(url('/'));
    }

    private function show(Request $request, string $type, string $slug): Response
    {
        $item = ContentModel::findBySlug($slug, $type);

        if ($item === null) {
            throw new HttpException(404, '内容不存在或已下线');
        }

        ContentModel::incrementViews((int) $item['id']);

        $markdown = new Markdown();
        $body     = $markdown->parse((string) $item['content']);
        $toc      = $markdown->toc();

        $item['body'] = Hook::filter('content.body', $body, ['id' => $item['id']]);
        $item['toc']  = Hook::filter('content.toc', $toc, ['id' => $item['id']]);
        $item['reading_time'] = self::readingTime((string) $item['content']);

        $neighbours = ContentModel::neighbours($item);
        $related    = ContentModel::related($item, 4);
        $comments   = CommentModel::tree((int) $item['id']);

        return View::render('content', [
            'title'         => $item['title'] . ' · ' . (string) setting('site.name', 'nbblog'),
            'item'          => $item,
            'prev'          => $neighbours['prev'],
            'next'          => $neighbours['next'],
            'related'       => $related,
            'comments'      => $comments,
            'comment_count' => CommentModel::count((int) $item['id']),
            'page_kind'     => $type,
        ]);
    }

    private static function readingTime(string $content): int
    {
        $words = (int) (mb_strlen(trim(strip_tags($content))) / 300);

        return max(1, $words);
    }
}
