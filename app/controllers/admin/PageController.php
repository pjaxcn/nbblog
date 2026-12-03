<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\HttpException;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\PageModel;
use Nb\Model\ThemeModel;

/**
 * 后台独立页面管理
 */
final class PageController
{
    public function index(Request $request): Response
    {
        $filters = [
            'keyword' => $request->str('keyword'),
            'status'  => $request->str('status'),
        ];

        $list = PageModel::adminPaginate($filters, max(1, $request->int('page', 1)), 20);

        return View::render('admin/page/index', [
            'title'   => '独立页面',
            'items'   => $list['items'],
            'pager'   => $list['pager'],
            'filters' => $filters,
        ], 'admin/layout');
    }

    /** 列表里直接切换「导航显示 / 隐藏」 */
    public function toggleNav(Request $request): Response
    {
        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        $id = $request->int('id');

        // 兜底：部分客户端提交的 body 不一定被解析，再从查询串 / 原始 body 里找一次
        if ($id <= 0) {
            $id = (int) ($_GET['id'] ?? 0);
        }

        if ($id <= 0) {
            $raw = (string) file_get_contents('php://input');

            if ($raw !== '') {
                if (str_starts_with(ltrim($raw), '{')) {
                    $decoded = json_decode($raw, true);
                    $id      = (int) ($decoded['id'] ?? 0);
                } else {
                    parse_str($raw, $parsed);
                    $id = (int) ($parsed['id'] ?? 0);
                }
            }
        }

        $page = $id > 0 ? PageModel::find($id) : null;

        if ($page === null) {
            return Response::json(['code' => 1, 'msg' => '页面不存在（id=' . $id . '）'], 404);
        }

        $next = (int) ($page['in_nav'] ?? 0) === 1 ? 0 : 1;

        DB::table('pages')->where('id', $id)->update([
            'in_nav'      => $next,
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        Log::info('切换页面导航显示', ['id' => $id, 'in_nav' => $next, 'user' => Auth::id()]);

        return Response::json([
            'code'   => 0,
            'msg'    => $next === 1 ? '已显示在导航' : '已从导航隐藏',
            'in_nav' => $next,
        ]);
    }

    public function create(Request $request): Response
    {
        return View::render('admin/page/form', [
            'title'         => '新建页面',
            'item'          => null,
            'pageTemplates' => ThemeModel::pageTemplates(),
        ], 'admin/layout');
    }

    public function edit(Request $request, string $id): Response
    {
        $page = PageModel::find((int) $id);

        if ($page === null) {
            throw new HttpException(404, '页面不存在');
        }

        return View::render('admin/page/form', [
            'title'         => '编辑页面',
            'item'          => $page,
            'pageTemplates' => ThemeModel::pageTemplates(),
        ], 'admin/layout');
    }

    public function save(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/pages'));
        }

        $id     = $request->int('id');
        $result = PageModel::save([
            'title'           => $request->str('title'),
            'slug'            => $request->str('slug'),
            'content'         => (string) $request->post('content', ''),
            'template'        => $request->str('template', 'default'),
            'status'          => $request->str('status', 'publish'),
            'in_nav'          => $request->int('in_nav'),
            'icon'            => $request->str('icon'),
            'sort'            => $request->int('sort'),
            'seo_title'       => $request->str('seo_title'),
            'seo_description' => $request->str('seo_description'),
        ], $id);

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if (!$result['ok']) {
            return Response::redirect(url($id > 0 ? '/admin/pages/' . $id . '/edit' : '/admin/pages/create'));
        }

        Log::info('保存独立页面', ['id' => $result['id'], 'user' => Auth::id()]);

        return Response::redirect(url('/admin/pages'));
    }

    /** 前台导航拖动排序（JSON） */
    public function sort(Request $request): Response
    {
        if (!Auth::isSuper()) {
            return Response::json(['code' => 1, 'msg' => '没有权限'], 403);
        }

        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->str('ids')))));

        if ($ids === []) {
            return Response::json(['code' => 1, 'msg' => '参数为空']);
        }

        foreach ($ids as $index => $id) {
            DB::table('pages')->where('id', $id)->update(['sort' => ($index + 1) * 10]);
        }

        Log::info('调整页面导航顺序', ['ids' => $ids, 'user' => Auth::id()]);

        return Response::json(['code' => 0, 'msg' => '顺序已保存']);
    }

    public function destroy(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/pages'));
        }

        $id = $request->int('id');

        if (PageModel::delete($id)) {
            flash('success', '页面已删除');
            Log::info('删除独立页面', ['id' => $id, 'user' => Auth::id()]);
        } else {
            flash('error', '页面不存在');
        }

        return Response::redirect(url('/admin/pages'));
    }
}
