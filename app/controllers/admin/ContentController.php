<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\HttpException;
use Nb\Core\Markdown;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\CategoryModel;
use Nb\Model\ContentModel;
use Nb\Model\TopicModel;

/**
 * 后台内容管理
 */
final class ContentController
{
    public function index(Request $request): Response
    {
        $filters = [
            'status'      => $request->str('status'),
            'type'        => $request->str('type'),
            'keyword'     => $request->str('keyword'),
            'category_id' => $request->int('category_id'),
        ];

        $list = ContentModel::adminPaginate($filters, max(1, $request->int('page', 1)), 15);

        return View::render('admin/content/index', [
            'title'      => '内容管理',
            'items'      => $list['items'],
            'pager'      => $list['pager'],
            'filters'    => $filters,
            'categories' => CategoryModel::all(),
            'counts'     => $this->counts(),
        ], 'admin/layout');
    }

    public function create(Request $request): Response
    {
        return View::render('admin/content/form', [
            'title'      => '写文章',
            'item'       => null,
            'categories' => CategoryModel::all(),
        ], 'admin/layout');
    }

    public function edit(Request $request, string $id): Response
    {
        $item = ContentModel::find((int) $id);

        if ($item === null) {
            throw new HttpException(404, '内容不存在');
        }

        // 笔记只能在前台发布与修改，后台不提供编辑
        if (($item['type'] ?? 'note') === 'note') {
            flash('error', '笔记只能在前台发布，后台不提供编辑');

            return Response::redirect(url('/admin/contents'));
        }

        $item['category_name'] = (string) (DB::table('categories')->where('id', (int) $item['category_id'])->value('name') ?: '');
        $item['url']           = ContentModel::url($item);

        return View::render('admin/content/form', [
            'title'       => '编辑文章',
            'item'        => $item,
            'categories'  => CategoryModel::all(),
            'topics_text' => TopicModel::namesOf((int) $item['id']),
        ], 'admin/layout');
    }

    public function save(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/contents'));
        }

        $id      = $request->int('id');
        $current = $id > 0 ? ContentModel::find($id) : null;

        if ($id > 0 && $current === null) {
            throw new HttpException(404, '内容不存在');
        }

        // 笔记不允许从后台保存
        if ($current !== null && ($current['type'] ?? 'note') === 'note') {
            flash('error', '笔记只能在前台发布，后台不能修改');

            return Response::redirect(url('/admin/contents'));
        }

        $authorId = $current !== null ? (int) $current['author_id'] : Auth::id();

        // 后台只能发布文章：新建固定为 post，编辑时保持原类型（前台发布的笔记不会因此变成文章）
        $type = $current !== null ? (string) ($current['type'] ?? 'post') : 'post';

        $result = ContentModel::save([
            'type'          => $type,
            'title'         => $request->str('title'),
            'slug'          => $request->str('slug'),
            'excerpt'       => $request->str('excerpt'),
            'content'       => (string) $request->post('content', ''),
            'cover'         => $request->str('cover'),
            'category_id'   => $request->int('category_id'),
            'author_id'     => $authorId,
            'status'        => $request->str('status', 'publish'),
            'template'      => $request->str('template'),
            'topics'        => array_values(array_filter(array_map('trim', explode(',', (string) $request->str('topics'))))),
            'is_top'        => $request->int('is_top'),
            'allow_comment' => $request->int('allow_comment', 1),
            'published_at'  => $request->str('published_at'),
        ], $id);

        flash($result['ok'] ? 'success' : 'error', $result['message']);

        if (!$result['ok']) {
            return $id > 0
                ? Response::redirect(url('/admin/contents/' . $id . '/edit'))
                : Response::redirect(url('/admin/contents/create'));
        }

        Log::info('保存内容', ['id' => $result['id'], 'user' => Auth::id()]);

        // 保存成功后回到内容管理列表：列表按更新时间倒序，刚保存的就在第一条
        return Response::redirect(url('/admin/contents'));
    }

    /** Markdown 预览（编辑器里点「预览」） */
    public function preview(Request $request): Response
    {
        if (!csrf_verify()) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新重试'], 419);
        }

        $content = (string) $request->post('content', '');
        $html    = '';

        try {
            $markdown = new Markdown();
            $html     = $markdown->parse($content);
        } catch (\Throwable $e) {
            return Response::json(['code' => 1, 'msg' => '预览失败：' . $e->getMessage()]);
        }

        return Response::json(['code' => 0, 'html' => $html]);
    }

    /** 列表里直接切换分类 / 状态（AJAX） */
    public function quick(Request $request): Response
    {
        if (!csrf_verify()) {
            return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
        }

        $id   = $request->int('id');
        $item = ContentModel::find($id);

        if ($item === null) {
            return Response::json(['code' => 1, 'msg' => '内容不存在'], 404);
        }

        if (($item['type'] ?? 'note') === 'note') {
            return Response::json(['code' => 1, 'msg' => '笔记只能在前台修改']);
        }

        $field = (string) $request->str('field');
        $value = (string) $request->str('value');
        $now   = date('Y-m-d H:i:s');

        if ($field === 'category_id') {
            $categoryId = max(0, (int) $value);

            if ($categoryId > 0) {
                $exists = DB::table('categories')->where('id', $categoryId)->count();

                if ($exists === 0) {
                    return Response::json(['code' => 1, 'msg' => '分类不存在']);
                }
            }

            DB::table('contents')->where('id', $id)->update([
                'category_id' => $categoryId,
                'update_time' => $now,
            ]);

            Log::info('列表切换分类', ['id' => $id, 'category' => $categoryId, 'user' => Auth::id()]);

            return Response::json(['code' => 0, 'msg' => $categoryId > 0 ? '分类已更新' : '已设为未分类']);
        }

        if ($field === 'status') {
            if (!in_array($value, ['publish', 'draft', 'private'], true)) {
                return Response::json(['code' => 1, 'msg' => '状态不合法']);
            }

            $row = ['status' => $value, 'update_time' => $now];

            // 草稿转发布且没有发布时间时补上当前时间
            if ($value === 'publish' && empty($item['published_at'])) {
                $row['published_at'] = $now;
            }

            DB::table('contents')->where('id', $id)->update($row);

            Log::info('列表切换状态', ['id' => $id, 'status' => $value, 'user' => Auth::id()]);

            $labels = ['publish' => '已发布', 'draft' => '草稿', 'private' => '私密'];

            return Response::json(['code' => 0, 'msg' => '状态已改为' . $labels[$value]]);
        }

        return Response::json(['code' => 1, 'msg' => '不支持的字段']);
    }

    public function delete(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/contents'));
        }

        $id     = $request->int('id');
        $action = $request->str('action', 'trash');

        if ($id <= 0) {
            flash('error', '参数错误');

            return Response::redirect(url('/admin/contents'));
        }

        if ($action === 'force') {
            ContentModel::forceDelete($id);
            flash('success', '已彻底删除');
        } else {
            ContentModel::trash($id);
            flash('success', '已移入回收站');
        }

        Log::info('删除内容', ['id' => $id, 'action' => $action, 'user' => Auth::id()]);

        return Response::redirect(url('/admin/contents' . ($action === 'force' ? '?status=trash' : '')));
    }

    /** 一键清空回收站 */
    public function emptyTrash(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/contents?status=trash'));
        }

        $count = ContentModel::emptyTrash();

        if ($count > 0) {
            Log::warning('清空回收站', ['count' => $count, 'user' => Auth::id()]);
            flash('success', '回收站已清空，共删除 ' . $count . ' 条内容');
        } else {
            flash('success', '回收站已经是空的');
        }

        return Response::redirect(url('/admin/contents?status=trash'));
    }

    public function toggleTop(Request $request): Response
    {
        if (!csrf_verify()) {
            flash('error', '页面已过期');

            return Response::redirect(url('/admin/contents'));
        }

        $id = $request->int('id');
        ContentModel::toggleTop($id);
        flash('success', '置顶状态已更新');

        return Response::redirect(url('/admin/contents'));
    }

    /** 批量操作：删除 / 改状态 / 置顶 / 改分类 */
    public function batch(Request $request): Response
    {
        $back = (string) $request->str('back', '');

        // 只允许回到站内地址，防止开放重定向
        if ($back === '' || !str_starts_with($back, '/') || str_starts_with($back, '//')) {
            $back = url('/admin/contents');
        }

        if (!csrf_verify()) {
            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect($back);
        }

        $ids = array_values(array_unique(array_filter(array_map(
            'intval',
            (array) $request->post('ids', [])
        ))));

        // 一次最多处理 500 条，避免误提交超大数组
        $ids = array_slice($ids, 0, 500);

        if ($ids === []) {
            flash('error', '请先勾选要操作的内容');

            return Response::redirect($back);
        }

        $do    = (string) $request->str('do');
        $count = count($ids);
        $now   = date('Y-m-d H:i:s');

        // 彻底删除：逐条清理关联（评论、话题）
        if ($do === 'force') {
            foreach ($ids as $id) {
                ContentModel::forceDelete($id);
            }

            Log::warning('批量彻底删除内容', ['ids' => $ids, 'user' => Auth::id()]);
            flash('success', '已彻底删除 ' . $count . ' 条内容');

            return Response::redirect($back);
        }

        if ($do === 'trash') {
            DB::table('contents')->whereIn('id', $ids)->update([
                'status'      => 'trash',
                'update_time' => $now,
            ]);

            Log::info('批量移入回收站', ['ids' => $ids, 'user' => Auth::id()]);
            flash('success', '已把 ' . $count . ' 条内容移入回收站');

            return Response::redirect($back);
        }

        if (str_starts_with($do, 'status:')) {
            $status = substr($do, 7);

            if (!in_array($status, ['publish', 'draft', 'private', 'pending'], true)) {
                flash('error', '不支持的状态');

                return Response::redirect($back);
            }

            $row = ['status' => $status, 'update_time' => $now];

            // 改成「已发布」但没有发布时间时补一个，否则前台按时间排序会乱
            if ($status === 'publish') {
                DB::table('contents')
                    ->whereIn('id', $ids)
                    ->whereRaw('`published_at` IS NULL OR `published_at` = ?', ['0000-00-00 00:00:00'])
                    ->update(['published_at' => $now]);
            }

            DB::table('contents')->whereIn('id', $ids)->update($row);

            $labels = ['publish' => '已发布', 'draft' => '草稿', 'private' => '私密', 'pending' => '待审核'];
            Log::info('批量修改内容状态', ['ids' => $ids, 'status' => $status, 'user' => Auth::id()]);
            flash('success', '已把 ' . $count . ' 条内容设为「' . ($labels[$status] ?? $status) . '」');

            return Response::redirect($back);
        }

        if ($do === 'top' || $do === 'untop') {
            DB::table('contents')->whereIn('id', $ids)->update([
                'is_top'      => $do === 'top' ? 1 : 0,
                'update_time' => $now,
            ]);

            Log::info('批量修改置顶', ['ids' => $ids, 'top' => $do === 'top', 'user' => Auth::id()]);
            flash('success', '已' . ($do === 'top' ? '置顶' : '取消置顶') . ' ' . $count . ' 条内容');

            return Response::redirect($back);
        }

        if (str_starts_with($do, 'category:')) {
            $categoryId = max(0, (int) substr($do, 9));

            // 笔记不参与分类：只处理文章，选中的笔记全部跳过
            $rows = DB::table('contents')->whereIn('id', $ids)->select('id', 'type')->get();

            $postIds = [];
            $noteCount = 0;

            foreach ($rows as $row) {
                if ((string) ($row['type'] ?? 'post') === 'note') {
                    $noteCount++;
                    continue;
                }

                $postIds[] = (int) $row['id'];
            }

            if ($postIds === []) {
                flash('error', '笔记不参与分类，本次已跳过 ' . $noteCount . ' 条笔记');

                return Response::redirect($back);
            }

            DB::table('contents')->whereIn('id', $postIds)->update([
                'category_id' => $categoryId,
                'update_time' => $now,
            ]);

            Log::info('批量修改分类', [
                'ids'         => $postIds,
                'skipped'     => $noteCount,
                'category_id' => $categoryId,
                'user'        => Auth::id(),
            ]);

            $message = '已把 ' . count($postIds) . ' 条内容移到新分类';

            if ($noteCount > 0) {
                $message .= '，跳过 ' . $noteCount . ' 条笔记（笔记不参与分类）';
            }

            flash('success', $message);

            return Response::redirect($back);
        }

        flash('error', '不支持的操作');

        return Response::redirect($back);
    }

    /** 各状态数量 */
    private function counts(): array
    {
        $rows = DB::select(
            'SELECT `status`, COUNT(*) AS c FROM `' . DB::tableName('contents') . '` GROUP BY `status`'
        );

        $counts = ['all' => 0, 'publish' => 0, 'draft' => 0, 'pending' => 0, 'private' => 0, 'trash' => 0];

        foreach ($rows as $row) {
            $status = (string) $row['status'];
            $counts[$status] = (int) $row['c'];

            if ($status !== 'trash') {
                $counts['all'] += (int) $row['c'];
            }
        }

        return $counts;
    }
}
