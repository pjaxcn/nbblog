<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\CategoryModel;

/**
 * 后台分类管理
 */
final class CategoryController
{
    public function index(Request $request): Response
    {
        $editId = $request->int('id');
        $edit   = $editId > 0 ? CategoryModel::find($editId) : null;

        return View::render('admin/category/index', [
            'title'      => '分类管理',
            'categories' => CategoryModel::adminAll(),
            'edit'       => $edit,
        ], 'admin/layout');
    }

    public function save(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/categories'));
        }

        $id     = $request->int('id');
        $result = CategoryModel::save([
            'name'        => $request->str('name'),
            'slug'        => $request->str('slug'),
            'description' => $request->str('description'),
            'icon'        => $request->str('icon'),
            'sort'        => $request->int('sort'),
            'status'      => $request->int('status', 1),
        ], $id);

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('保存分类', ['id' => $result['id'], 'user' => Auth::id()]);
        }

        return Response::redirect(url('/admin/categories'));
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

        $raw = trim((string) $request->str('ids'));

        if ($raw === '') {
            return Response::json(['code' => 1, 'msg' => '参数为空']);
        }

        $ids = array_values(array_filter(array_map('intval', explode(',', $raw))));

        foreach ($ids as $index => $id) {
            DB::table('categories')->where('id', $id)->update(['sort' => ($index + 1) * 10]);
        }

        Log::info('调整导航顺序', ['ids' => $ids, 'user' => Auth::id()]);

        return Response::json(['code' => 0, 'msg' => '顺序已保存']);
    }

    /** 列表里直接切换显示 / 隐藏 */
    public function toggleStatus(Request $request): Response
    {
        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        $id       = $request->int('id');
        $category = $id > 0 ? CategoryModel::find($id) : null;

        if ($category === null) {
            return Response::json(['code' => 1, 'msg' => '分类不存在（id=' . $id . '）'], 404);
        }

        $next = (int) ($category['status'] ?? 1) === 1 ? 0 : 1;

        DB::table('categories')->where('id', $id)->update(['status' => $next]);

        Log::info('切换分类显示状态', ['id' => $id, 'status' => $next, 'user' => Auth::id()]);

        return Response::json([
            'code'   => 0,
            'msg'    => $next === 1 ? '已显示' : '已隐藏',
            'status' => $next,
        ]);
    }

    public function delete(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/categories'));
        }

        $id = $request->int('id');

        if (CategoryModel::delete($id)) {
            flash('success', '分类已删除，原有内容归入未分类');
            Log::info('删除分类', ['id' => $id, 'user' => Auth::id()]);
        } else {
            flash('error', '删除失败');
        }

        return Response::redirect(url('/admin/categories'));
    }
}
