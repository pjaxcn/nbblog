<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\HttpException;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Model\CommentModel;
use Nb\Model\ContentModel;

/**
 * 前台评论提交
 */
final class CommentController
{
    public function store(Request $request): Response
    {
        $ajax = $request->wantsJson();

        if (!csrf_verify()) {
            return $this->fail($ajax, '页面已过期，请刷新后重试', $request);
        }

        // 算术验证（后台「评论 → 评论验证」可开关）
        if (comment_verify_mode() === 'math' && !comment_captcha_verify((string) $request->str('captcha'))) {
            return $this->fail($ajax, '验证码不正确，请重新计算', $request);
        }

        if ((string) setting('comment.enabled', '1') !== '1') {
            return $this->fail($ajax, '本站暂时关闭了评论', $request);
        }

        $contentId = $request->int('content_id');
        $item      = DB::table('contents')->where('id', $contentId)->where('status', 'publish')->first();

        if ($item === null) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '内容不存在'], 404);
            }

            throw new HttpException(404, '内容不存在');
        }

        if ((int) $item['allow_comment'] !== 1) {
            return $this->fail($ajax, '该内容不接受评论', $request);
        }

        $user = Auth::user();

        if ($user === null && (string) setting('comment.allow_guest', '1') !== '1') {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '请先登录后再评论', 'need_login' => 1]);
            }

            flash('error', '请先登录后再评论');

            return Response::redirect(url('/login?next=' . urlencode('/' . ($item['type'] === 'post' ? 'post' : 'note') . '/' . $item['slug'])));
        }

        $parentId = $request->int('parent_id', 0);

        if ($parentId > 0) {
            $parent = DB::table('comments')->where('id', $parentId)->where('content_id', $contentId)->first();

            if ($parent === null) {
                $parentId = 0;
            }
        }

        $result = CommentModel::create([
            'user_id'    => (int) ($user['id'] ?? 0),
            'parent_id'  => $parentId,
            'nickname'   => $user !== null
                ? (string) ($user['nickname'] !== '' ? $user['nickname'] : $user['username'])
                : $request->str('nickname', '访客'),
            'email'      => $user !== null ? (string) $user['email'] : $request->str('email'),
            'website'    => $request->str('website'),
            'content'    => trim($request->str('content')),
            'ip'         => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
        ], $contentId);

        Log::info('评论提交', ['content_id' => $contentId, 'ok' => $result['ok'], 'id' => $result['id']]);

        // AJAX：返回 JSON，前端只换评论区，不整页刷新（不打断播放中的音乐）
        if ($ajax) {
            return Response::json([
                'code'  => $result['ok'] ? 0 : 1,
                'msg'   => $result['message'],
                'id'    => (int) ($result['id'] ?? 0),
                'audit' => (string) setting('comment.audit', '1') === '1',
            ]);
        }

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        return $this->back($request);
    }

    /** 失败处理：AJAX 返回 JSON，普通提交 flash + 跳回 */
    private function fail(bool $ajax, string $message, Request $request): Response
    {
        if ($ajax) {
            return Response::json(['code' => 1, 'msg' => $message]);
        }

        flash('error', $message);

        return $this->back($request);
    }

    private function back(Request $request): Response
    {
        $referer = $request->header('Referer');
        $path    = (string) ($request->post('back') ?? '');

        if ($path !== '' && str_starts_with($path, '/') && !str_starts_with($path, '//')) {
            return Response::redirect(url($path));
        }

        if ($referer !== '') {
            return Response::redirect($referer);
        }

        return Response::redirect(url('/'));
    }
}
