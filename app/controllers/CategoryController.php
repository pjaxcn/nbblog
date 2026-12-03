<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\HttpException;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\CategoryModel;
use Nb\Model\ContentModel;

/**
 * 分类列表
 */
final class CategoryController
{
    public function show(Request $request, string $slug): Response
    {
        $category = CategoryModel::findBySlug($slug);

        if ($category === null) {
            throw new HttpException(404, '分类不存在');
        }

        $page    = max(1, $request->int('page', 1));
        $perPage = max(1, (int) setting('site.per_page', 10));
        $list    = ContentModel::paginate(['category_id' => (int) $category['id']], $page, $perPage);

        return View::render('list', [
            'title'      => $category['name'] . ' · ' . (string) setting('site.name', 'nbblog'),
            'heading'    => $category['name'],
            'subheading' => (string) $category['description'],
            'items'      => $list['items'],
            'pager'      => $list['pager'],
            'page_kind'  => 'category',
        ]);
    }
}
