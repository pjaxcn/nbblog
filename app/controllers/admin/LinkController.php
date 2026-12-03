<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\LinkModel;

/**
 * 后台友情链接
 */
final class LinkController
{
    public function index(Request $request): Response
    {
        return View::render('admin/link/index', [
            'title' => '友情链接',
            'items' => LinkModel::all(),
        ], 'admin/layout');
    }

    public function save(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/links'));
        }

        $result = LinkModel::save([
            'name'        => (string) $request->str('name'),
            'url'         => (string) $request->str('url'),
            'description' => (string) $request->str('description'),
            'logo'        => (string) $request->str('logo'),
            'sort'        => $request->int('sort'),
            'status'      => $request->int('status', 1),
        ], $request->int('id'));

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('保存友链', ['id' => $request->int('id'), 'user' => Auth::id()]);
        }

        return Response::redirect(url('/admin/links'));
    }

    public function approve(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/links'));
        }

        if (LinkModel::approve($request->int('id'))) {
            flash('success', '已通过审核，前台立即可见');
        } else {
            flash('error', '操作失败');
        }

        return Response::redirect(url('/admin/links'));
    }

    public function destroy(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/links'));
        }

        if (LinkModel::delete($request->int('id'))) {
            flash('success', '友链已删除');
        } else {
            flash('error', '删除失败');
        }

        return Response::redirect(url('/admin/links'));
    }
}
