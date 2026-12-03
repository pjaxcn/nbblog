<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Model\ContentModel;

/**
 * 收藏（登录用户）
 */
final class FavoriteController
{
    public function toggle(Request $request, string $id): Response
    {
        if (Auth::guest()) {
            return Response::json(['code' => 1, 'msg' => '请先登录', 'need_login' => true], 401);
        }

        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        $contentId = (int) $id;
        $item      = $contentId > 0 ? ContentModel::find($contentId) : null;

        if ($item === null || ($item['status'] ?? '') !== 'publish') {
            return Response::json(['code' => 1, 'msg' => '内容不存在'], 404);
        }

        $userId = (int) Auth::id();

        try {
            $exists = DB::table('content_favorites')
                ->where('content_id', $contentId)
                ->where('user_id', $userId)
                ->first();

            if ($exists !== null) {
                DB::table('content_favorites')->where('id', (int) $exists['id'])->delete();
                $favorited = false;
            } else {
                DB::table('content_favorites')->insert([
                    'content_id'  => $contentId,
                    'user_id'     => $userId,
                    'create_time' => date('Y-m-d H:i:s'),
                ]);
                $favorited = true;
            }
        } catch (\Throwable $e) {
            return Response::json(['code' => 1, 'msg' => '操作失败，请稍后再试'], 500);
        }

        return Response::json([
            'code'      => 0,
            'favorited' => $favorited,
            'msg'       => $favorited ? '已收藏' : '已取消收藏',
        ]);
    }
}
