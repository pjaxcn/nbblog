<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\HttpException;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\ContentModel;
use Nb\Model\TopicModel;

/**
 * 话题列表
 */
final class TopicController
{
    public function show(Request $request, string $slug): Response
    {
        $topic = TopicModel::findBySlug($slug);

        if ($topic === null) {
            throw new HttpException(404, '话题不存在');
        }

        $page    = max(1, $request->int('page', 1));
        $perPage = max(1, (int) setting('site.per_page', 10));
        $ids     = TopicModel::contentIds((int) $topic['id']);
        $list    = ContentModel::paginate(['content_ids' => $ids], $page, $perPage);

        return View::render('list', [
            'title'      => '#' . $topic['name'] . ' · ' . (string) setting('site.name', 'nbblog'),
            'heading'    => '#' . $topic['name'],
            'subheading' => '该话题下共 ' . (int) $topic['content_count'] . ' 篇内容',
            'items'      => $list['items'],
            'pager'      => $list['pager'],
            'page_kind'  => 'topic',
        ]);
    }
}
