<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\CommentModel;

/**
 * 后台评论审核
 */
final class CommentController
{
    public function index(Request $request): Response
    {
        $status  = $request->str('status');
        $filters = [
            'status'  => $status,
            'keyword' => $request->str('keyword'),
        ];

        $list = CommentModel::adminPaginate($filters, max(1, $request->int('page', 1)), 20);

        return View::render('admin/comment/index', [
            'title'   => '评论管理',
            'items'   => $list['items'],
            'pager'   => $list['pager'],
            'filters' => $filters,
            'counts'  => CommentModel::counts(),
        ], 'admin/layout');
    }

    public function setStatus(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/comments'));
        }

        $id     = $request->int('id');
        $status = $request->str('to', CommentModel::STATUS_APPROVED);

        if (CommentModel::setStatus($id, $status)) {
            flash('success', '评论状态已更新');
            Log::info('更新评论状态', ['id' => $id, 'status' => $status, 'user' => Auth::id()]);
        } else {
            flash('error', '操作失败');
        }

        return Response::redirect(url('/admin/comments' . ($request->str('back_status') !== '' ? '?status=' . $request->str('back_status') : '')));
    }

    public function delete(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/comments'));
        }

        $id = $request->int('id');

        if (CommentModel::deleteOne($id)) {
            flash('success', '评论已删除');
            Log::info('删除评论', ['id' => $id, 'user' => Auth::id()]);
        } else {
            flash('error', '删除失败');
        }

        return Response::redirect(url('/admin/comments'));
    }
}
