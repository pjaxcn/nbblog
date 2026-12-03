<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Model\ContentModel;

/**
 * 点赞（按 content_id + 访客指纹去重，可反复切换）
 */
final class LikeController
{
    public function toggle(Request $request, string $id): Response
    {
        $contentId = (int) $id;
        $item      = $contentId > 0 ? ContentModel::find($contentId) : null;

        if ($item === null || ($item['status'] ?? '') !== 'publish') {
            return Response::json(['code' => 1, 'msg' => '内容不存在'], 404);
        }

        $token = (string) ($request->header('X-CSRF-Token') ?? '');

        if ($token === '' || !hash_equals(csrf_token(), $token)) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        // 登录用户按用户去重，游客按 IP
        $userId = (int) (Auth::id() ?? 0);
        $hash   = $userId > 0 ? 'u' . $userId : 'i' . sha1((string) $request->ip());

        try {
            $exists = DB::table('content_likes')
                ->where('content_id', $contentId)
                ->where('ip_hash', $hash)
                ->first();

            if ($exists !== null) {
                DB::table('content_likes')->where('id', (int) $exists['id'])->delete();
                DB::statement(
                    'UPDATE `' . DB::tableName('contents') . '` SET `likes` = GREATEST(`likes` - 1, 0) WHERE `id` = ?',
                    [$contentId]
                );
                $liked = false;
            } else {
                DB::table('content_likes')->insert([
                    'content_id'  => $contentId,
                    'user_id'     => $userId,
                    'ip_hash'     => $hash,
                    'create_time' => date('Y-m-d H:i:s'),
                ]);
                DB::statement(
                    'UPDATE `' . DB::tableName('contents') . '` SET `likes` = `likes` + 1 WHERE `id` = ?',
                    [$contentId]
                );
                $liked = true;
            }
        } catch (\Throwable $e) {
            return Response::json(['code' => 1, 'msg' => '点赞失败，请稍后再试'], 500);
        }

        $row = DB::table('contents')->where('id', $contentId)->select('likes')->first();

        return Response::json([
            'code'  => 0,
            'liked' => $liked,
            'likes' => (int) ($row['likes'] ?? 0),
        ]);
    }
}
