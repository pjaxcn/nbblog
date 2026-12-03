<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Model\MediaModel;

/**
 * 前台图片上传（登录用户，用于笔记 / 评论插图）
 */
final class UploadController
{
    public function image(Request $request): Response
    {
        if (Auth::guest()) {
            return Response::json(['code' => 1, 'msg' => '请先登录'], 401);
        }

        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        $file = $request->file('image');

        if ($file === null) {
            return Response::json(['code' => 1, 'msg' => '没有收到文件']);
        }

        $result = MediaModel::store($file, (int) Auth::id());

        if (!$result['ok']) {
            return Response::json(['code' => 1, 'msg' => $result['message']]);
        }

        Log::info('前台上传图片', ['id' => $result['id'], 'user' => Auth::id()]);

        return Response::json(['code' => 0, 'msg' => '已上传', 'url' => $result['url']]);
    }
}
