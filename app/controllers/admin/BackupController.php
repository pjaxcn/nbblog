<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\HttpException;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\BackupModel;

/**
 * 后台数据备份
 */
final class BackupController
{
    public function index(Request $request): Response
    {
        $list = BackupModel::paginate(max(1, $request->int('page', 1)), 20);

        return View::render('admin/backup/index', [
            'title' => '数据备份',
            'items' => $list['items'],
            'pager' => $list['pager'],
        ], 'admin/layout');
    }

    public function create(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/settings#backup'));
        }

        $result = BackupModel::create();

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('创建备份', ['id' => $result['id'], 'user' => Auth::id()]);
        }

        return Response::redirect(url('/admin/settings#backup'));
    }

    public function download(Request $request, string $id): Response
    {
        $backup = BackupModel::find((int) $id);

        if ($backup === null) {
            throw new HttpException(404, '备份不存在');
        }

        $path = BackupModel::absolutePath((string) $backup['filename']);

        if (!is_file($path)) {
            throw new HttpException(404, '备份文件已被删除');
        }

        Log::info('下载备份', ['id' => (int) $id, 'user' => Auth::id()]);

        return Response::file($path, (string) $backup['filename']);
    }

    /** 完整备份（数据库 + uploads 打包 zip） */
    public function createFull(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/settings#backup'));
        }

        $result = BackupModel::createFull();

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if ($result['ok']) {
            Log::info('创建完整备份', ['id' => $result['id'], 'user' => Auth::id()]);
        }

        return Response::redirect(url('/admin/settings#backup'));
    }

    /** 从已有备份恢复（恢复前自动再备份一次） */
    public function restore(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/settings#backup'));
        }

        $backup = BackupModel::find($request->int('id'));

        if ($backup === null) {
            flash('error', '备份不存在');

            return Response::redirect(url('/admin/settings#backup'));
        }

        $path = BackupModel::absolutePath((string) $backup['filename']);

        if (!is_file($path)) {
            flash('error', '备份文件已被删除');

            return Response::redirect(url('/admin/settings#backup'));
        }

        $safety = BackupModel::create();
        $result = BackupModel::restoreAny($path, true);

        if (!$result['ok']) {
            flash('error', $result['message']);

            return Response::redirect(url('/admin/settings#backup'));
        }

        Log::warning('从备份恢复数据库', [
            'id'     => (int) $backup['id'],
            'file'   => (string) $backup['filename'],
            'user'   => Auth::id(),
            'safety' => $safety['ok'] ? (string) $safety['message'] : '',
        ]);

        Auth::logout();

        flash('success', $result['message'] . '，请重新登录');

        return Response::redirect(url('/admin/login'));
    }

    /** 上传 SQL 导入并恢复 */
    public function import(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/settings#backup'));
        }

        $file = $request->file('sql');

        if ($file === null) {
            flash('error', '请选择要导入的 .sql 备份文件');

            return Response::redirect(url('/admin/settings#backup'));
        }

        $result = BackupModel::importFile($file, (string) $request->post('with_uploads', '1') === '1');

        if (!$result['ok']) {
            flash('error', $result['message']);

            return Response::redirect(url('/admin/settings#backup'));
        }

        Log::warning('导入 SQL 恢复数据库', ['user' => Auth::id()]);

        Auth::logout();

        flash('success', $result['message'] . '，请重新登录');

        return Response::redirect(url('/admin/login'));
    }

    public function delete(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/settings#backup'));
        }

        if (BackupModel::delete($request->int('id'))) {
            flash('success', '备份已删除');
        } else {
            flash('error', '备份不存在');
        }

        return Response::redirect(url('/admin/settings#backup'));
    }
}
