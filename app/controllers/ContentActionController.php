<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Model\ContentModel;

/**
 * 前台内容操作（卡片菜单里的删除）
 */
final class ContentActionController
{
    public function delete(Request $request, string $id): Response
    {
        if (Auth::guest()) {
            return Response::json(['code' => 1, 'msg' => '请先登录', 'need_login' => true], 401);
        }

        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
        }

        $item = ContentModel::find((int) $id);

        if ($item === null) {
            return Response::json(['code' => 1, 'msg' => '内容不存在'], 404);
        }

        $isOwner = (int) ($item['author_id'] ?? 0) === (int) Auth::id() || Auth::isSuper();

        if (!$isOwner) {
            return Response::json(['code' => 1, 'msg' => '没有权限删除'], 403);
        }

        // 移到回收站，后台仍可彻底删除
        DB::table('contents')->where('id', (int) $id)->update([
            'status'      => 'trash',
            'update_time' => date('Y-m-d H:i:s'),
        ]);

        Log::info('前台删除内容', ['id' => (int) $id, 'type' => $item['type'], 'user' => Auth::id()]);

        return Response::json(['code' => 0, 'msg' => '已删除']);
    }
}
