<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\HttpException;
use Nb\Core\Markdown;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\PageModel;

/**
 * 独立页面：/{slug}
 */
final class PageController
{
    /** /archives：归档作为独立页面处理（slug = archives） */
    public function showArchive(Request $request): Response
    {
        return $this->show($request, 'archives');
    }

    public function show(Request $request, string $slug): Response
    {
        $page = PageModel::findBySlug($slug);

        if ($page === null) {
            throw new HttpException(404, '页面不存在');
        }

        $markdown     = new Markdown();
        $page['body'] = $markdown->parse((string) $page['content']);

        // 页面模板由主题提供：themes/{主题}/pages/{模板}.php，主题没有则回落到通用 page.php
        $template = trim((string) ($page['template'] ?? 'default'));
        $view     = 'page';

        if ($template !== '' && $template !== 'default' && View::path('pages/' . $template) !== null) {
            $view = 'pages/' . $template;
        } elseif (View::path('pages/' . (string) $page['slug']) !== null) {
            // 模板留空或默认时，按页面别名自动匹配主题内模板（about / links 等）
            $view = 'pages/' . (string) $page['slug'];
        }

        return View::render($view, [
            'title'     => ($page['seo_title'] !== '' ? $page['seo_title'] : $page['title'])
                . ' · ' . (string) setting('site.name', 'nbblog'),
            'page_item' => $page,
            'toc'       => $markdown->toc(),
            'page_kind' => 'page',
            'page_template' => $template,
        ]);
    }
}
