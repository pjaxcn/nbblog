<?php
declare(strict_types=1);

namespace Nb\Controller;

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\Str;
use Nb\Model\ContentModel;

/**
 * 前台快速发布笔记（登录用户）
 */
final class NoteController
{
    public function publish(Request $request): Response
    {
        if (Auth::guest()) {
            return Response::redirect(url('/login?next=/'));
        }

        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/'));
        }

        $content = trim((string) $request->post('content', ''));
        $editId  = (int) $request->post('id', 0);
        $existing = null;

        // id > 0 表示在首页发布框里编辑已有笔记
        if ($editId > 0) {
            $existing = ContentModel::find($editId);

            if ($existing === null || ($existing['type'] ?? '') !== 'note') {
                flash('error', '这条笔记不存在');

                return Response::redirect(url('/'));
            }

            if ((int) ($existing['author_id'] ?? 0) !== (int) Auth::id() && !Auth::isSuper()) {
                flash('error', '没有权限修改这条笔记');

                return Response::redirect(url('/'));
            }
        }

        if (mb_strlen($content) < 2) {
            flash('error', '内容太短了，至少写两个字符');

            return Response::redirect(url('/'));
        }

        if (mb_strlen($content) > 20000) {
            flash('error', '单条笔记不能超过 20000 字');

            return Response::redirect(url('/'));
        }

        // 标题取正文首行，避免列表里没有标题
        $firstLine = trim((string) strtok($content, "\n"));
        $title     = Str::limit($firstLine !== '' ? $firstLine : $content, 40);
        $title     = preg_replace('/^#+\s*/', '', $title) ?: '随手记';

        // 正文里的 #话题 自动挂到话题上
        $topics = ContentModel::extractTopics($content);

        $result = ContentModel::save([
            'type'          => 'note',
            'title'         => $title,
            'slug'          => '',
            'content'       => $content,
            'excerpt'       => Str::excerpt($content, 120),
            'status'        => 'publish',
            'topics'        => $topics,
            'author_id'     => $existing !== null ? (int) $existing['author_id'] : Auth::id(),
            // 发布框不再提供开关，默认允许评论
            'allow_comment' => (string) $request->post('allow_comment', '1') === '1' ? 1 : 0,
        ], $existing !== null ? (int) $existing['id'] : 0);

        if ($result['ok']) {
            flash('success', $existing !== null ? '笔记已更新' : '笔记已发布');
            Log::info($existing !== null ? '编辑笔记' : '发布笔记', ['id' => $result['id'], 'user' => Auth::id()]);
        } else {
            flash('error', $result['message']);
        }

        return Response::redirect(url('/'));
    }
}
