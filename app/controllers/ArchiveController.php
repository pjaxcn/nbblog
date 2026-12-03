<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Markdown;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\ContentModel;
use Nb\Model\PageModel;

/**
 * 归档月份视图：/archives/YYYY-MM
 * （归档总览 /archives 由独立页面 PageController 渲染，模板是 pages/archives.php）
 */
final class ArchiveController
{
    public function month(Request $request, string $month): Response
    {
        $page    = max(1, $request->int('page', 1));
        $perPage = max(1, (int) setting('site.per_page', 20));
        $list    = ContentModel::paginate(['year_month' => $month], $page, $perPage);

        // 月份视图与总览共用同一份页面正文（后台「独立页面 → 文章归档」里维护）
        $pageRow = null;

        try {
            $pageRow = PageModel::findBySlug('archives');
        } catch (\Throwable) {
            $pageRow = null;
        }

        $body = '';

        if ($pageRow !== null) {
            $markdown = new Markdown();
            $body     = $markdown->parse((string) ($pageRow['content'] ?? ''));
        }

        return View::render('pages/archives', [
            'title'     => $month . ' 归档 · ' . (string) setting('site.name', 'nbblog'),
            'page_item' => [
                'title'       => (string) ($pageRow['title'] ?? '文章归档'),
                'body'        => $body,
                'seo_title'   => (string) ($pageRow['seo_title'] ?? ''),
                'views'       => (int) ($pageRow['views'] ?? 0),
                'template'    => 'archives',
            ],
            'month'     => $month,
            'items'     => $list['items'],
            'pager'     => $list['pager'],
            'page_kind' => 'archives',
        ]);
    }
}
