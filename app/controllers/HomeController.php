<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Hook;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\ContentModel;

/**
 * 前台首页：文章 + 笔记混排列表
 */
final class HomeController
{
    public function index(Request $request): Response
    {
        $page    = max(1, $request->int('page', 1));
        $perPage = max(1, (int) setting('site.per_page', 10));
        $type    = $request->str('type');

        $filters = in_array($type, ['post', 'note'], true) ? ['type' => $type] : [];
        $list    = ContentModel::paginate($filters, $page, $perPage);

        return View::render('index', [
            'title'     => Hook::filter('content.title', (string) setting('site.name', 'nbblog')),
            'items'     => $list['items'],
            'pager'     => $list['pager'],
            'page_kind' => 'home',
            'active'    => $type,
        ]);
    }
}
