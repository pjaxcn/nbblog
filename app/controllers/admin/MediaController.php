<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\MediaModel;

/**
 * 后台媒体库
 */
final class MediaController
{
    public function index(Request $request): Response
    {
        $keyword = $request->str('keyword');
        $page    = max(1, $request->int('page', 1));

        $list = MediaModel::paginate(['keyword' => $keyword], $page, 24);

        return View::render('admin/media/index', [
            'title'   => '媒体库',
            'items'   => $list['items'],
            'pager'   => $list['pager'],
            'keyword' => $keyword,
            'maxMb'   => max(1, (int) setting('storage.max_size', '5')),
        ], 'admin/layout');
    }

    public function upload(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/media'));
        }

        $files = $this->normalizeFiles($_FILES['files'] ?? null);

        if ($files === []) {
            flash('error', '请选择要上传的图片');

            return Response::redirect(url('/admin/media'));
        }

        $ok = 0;
        $errors = [];
        $lastUrl = '';

        foreach ($files as $file) {
            $result = MediaModel::store($file, Auth::id());

            if ($result['ok']) {
                $ok++;
                $lastUrl = $result['url'];
            } else {
                $errors[] = $file['name'] . '：' . $result['message'];
            }
        }

        if ($ok > 0) {
            flash('success', $ok . ' 张图片上传成功' . ($errors === [] ? '' : '，' . count($errors) . ' 张失败'));
            Log::info('上传媒体', ['ok' => $ok, 'fail' => count($errors), 'user' => Auth::id()]);
        }

        foreach ($errors as $error) {
            flash('error', $error);
        }

        return Response::redirect(url('/admin/media' . ($lastUrl !== '' ? '?highlight=' . urlencode(basename($lastUrl)) : '')));
    }

    public function delete(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/media'));
        }

        if (MediaModel::delete($request->int('id'))) {
            flash('success', '图片已删除');
            Log::info('删除媒体', ['id' => $request->int('id'), 'user' => Auth::id()]);
        } else {
            flash('error', '删除失败，可能已被删除');
        }

        return Response::redirect(url('/admin/media'));
    }

    /**
     * 把 $_FILES 的多文件结构整理成逐个文件数组
     *
     * @return array<int, array{name:string, type:string, tmp_name:string, error:int, size:int}>
     */
    private function normalizeFiles(?array $files): array
    {
        if ($files === null || !isset($files['name'])) {
            return [];
        }

        if (!is_array($files['name'])) {
            return [$files];
        }

        $result = [];
        $count  = count($files['name']);

        for ($i = 0; $i < $count; $i++) {
            if ((int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $result[] = [
                'name'     => (string) ($files['name'][$i] ?? ''),
                'type'     => (string) ($files['type'][$i] ?? ''),
                'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
                'error'    => (int) ($files['error'][$i] ?? 0),
                'size'     => (int) ($files['size'][$i] ?? 0),
            ];
        }

        return $result;
    }
}
