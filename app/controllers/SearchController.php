<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\ContentModel;

/**
 * 搜索
 */
final class SearchController
{
    public function index(Request $request): Response
    {
        $keyword = mb_substr(trim($request->str('q')), 0, 60);
        $page    = max(1, $request->int('page', 1));
        $perPage = max(1, (int) setting('site.per_page', 10));

        $list = $keyword === ''
            ? ['items' => [], 'pager' => ['total' => 0, 'page' => 1, 'per_page' => $perPage, 'pages' => 0]]
            : ContentModel::paginate(['keyword' => $keyword], $page, $perPage);

        return View::render('list', [
            'title'      => ($keyword === '' ? '搜索' : '搜索：' . $keyword) . ' · ' . (string) setting('site.name', 'nbblog'),
            'heading'    => '搜索',
            'subheading' => $keyword === ''
                ? '输入关键词搜索文章与笔记'
                : '关键词「' . $keyword . '」共找到 ' . $list['pager']['total'] . ' 条结果',
            'items'      => $list['items'],
            'pager'      => $list['pager'],
            'page_kind'  => 'search',
            'keyword'    => $keyword,
        ]);
    }
}
