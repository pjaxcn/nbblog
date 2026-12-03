<?php
/**
 * 后台内容列表
 *
 * @var array $items
 * @var array $pager
 * @var array $filters
 * @var array $categories
 * @var array $counts
 */
$status = (string) ($filters['status'] ?? '');
$kw     = (string) ($filters['keyword'] ?? '');
$type   = (string) ($filters['type'] ?? '');
$catId  = (int) ($filters['category_id'] ?? 0);

$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$tabs = [
    ''         => ['label' => '全部', 'count' => $counts['all'] ?? 0],
    'publish'  => ['label' => '已发布', 'count' => $counts['publish'] ?? 0],
    'draft'    => ['label' => '草稿', 'count' => $counts['draft'] ?? 0],
    'pending'  => ['label' => '待审核', 'count' => $counts['pending'] ?? 0],
    'trash'    => ['label' => '回收站', 'count' => $counts['trash'] ?? 0],
];

$tabUrl = static function (string $value) use ($type, $catId, $kw): string {
    $query = array_filter([
        'status'      => $value,
        'type'        => $type,
        'category_id' => $catId ?: '',
        'keyword'     => $kw,
    ], static fn ($v) => $v !== '');

    return url('/admin/contents') . ($query ? '?' . http_build_query($query) : '');
};

$statusBadge = static fn (string $s): string => match ($s) {
    'publish' => 'badge-ok',
    'pending' => 'badge-warn',
    'private' => 'badge-info',
    'trash'   => 'badge-danger',
    default   => 'badge',
};
?>
<div class="page-head">
    <div>
        <h2>内容管理</h2>
        <p>
            共 <?= (int) $pager['total'] ?> 条，已发布 <?= (int) ($counts['publish'] ?? 0) ?> 条
            <?php if (($counts['trash'] ?? 0) > 0): ?>
                · 回收站 <?= (int) $counts['trash'] ?> 条
            <?php endif; ?>
        </p>
    </div>

    <div class="row" style="gap:8px">
        <?php if ($status === 'trash' && (int) ($counts['trash'] ?? 0) > 0): ?>
            <form class="inline-form" method="post" action="<?= url('/admin/contents/empty-trash') ?>"
                  data-confirm="回收站里的 <?= (int) $counts['trash'] ?> 条内容（含评论）会被彻底删除，不可恢复。"
                  data-confirm-title="清空回收站" data-confirm-ok="确定清空">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-danger" type="submit">
                    <?= $icon('i-archive') ?>一键清空
                </button>
            </form>
        <?php endif; ?>

        <a class="btn btn-primary btn-sm" href="<?= url('/admin/contents/create') ?>"><?= $icon('i-plus') ?>写文章</a>
    </div>
</div>

<div class="panel-card">
    <div class="filterbar">
        <div class="pill-tabs">
            <?php foreach ($tabs as $value => $tab): ?>
                <a class="pill-tab<?= $status === $value ? ' active' : '' ?>" href="<?= e($tabUrl((string) $value)) ?>">
                    <?= e($tab['label']) ?><span class="count"><?= (int) $tab['count'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="get" action="<?= url('/admin/contents') ?>" class="grow">
            <?php if ($status !== ''): ?>
                <input type="hidden" name="status" value="<?= e($status) ?>">
            <?php endif; ?>

            <input class="input" type="search" name="keyword" value="<?= e($kw) ?>" placeholder="搜索标题或别名">
            <select class="select" name="type">
                <option value="">全部类型</option>
                <option value="post" <?= $type === 'post' ? 'selected' : '' ?>>文章</option>
                <option value="note" <?= $type === 'note' ? 'selected' : '' ?>>笔记</option>
            </select>
            <select class="select" name="category_id">
                <option value="">全部分类</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>" <?= $catId === (int) $category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm" type="submit"><?= $icon('i-filter') ?>筛选</button>
            <?php if ($kw !== '' || $type !== '' || $catId > 0): ?>
                <a class="link-btn" href="<?= url('/admin/contents' . ($status !== '' ? '?status=' . $status : '')) ?>">重置</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($items === []): ?>
        <div class="empty">
            <?= $icon('i-doc') ?>
            还没有内容，<a href="<?= url('/admin/contents/create') ?>">写第一篇</a> 吧。
        </div>
    <?php else: ?>
        <?php
        // 批量操作需要回到当前筛选条件，把查询串一起带上
        $backUrl = '/admin/contents' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : '');
        ?>
        <div class="batch-bar" data-batch-bar
             data-batch-url="<?= e(url('/admin/contents/batch')) ?>"
             data-batch-back="<?= e($backUrl) ?>"
             hidden>
            <input type="hidden" data-batch-token value="<?= e(csrf_token()) ?>">
            <span class="batch-bar__count" data-batch-count>已选 0 项</span>

            <select class="select select-sm" data-batch-action aria-label="批量操作">
                <option value="">批量操作…</option>
                <optgroup label="状态">
                    <option value="status:publish">设为已发布</option>
                    <option value="status:draft">设为草稿</option>
                    <option value="status:private">设为私密</option>
                </optgroup>
                <optgroup label="推荐">
                    <option value="top">置顶</option>
                    <option value="untop">取消置顶</option>
                </optgroup>
                <optgroup label="分类">
                    <option value="category">移到指定分类…</option>
                </optgroup>
                <optgroup label="删除">
                    <option value="trash">移入回收站</option>
                    <option value="force">彻底删除</option>
                </optgroup>
            </select>

            <select class="select select-sm" data-batch-category hidden aria-label="目标分类">
                <option value="0">未分类</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <button class="btn btn-sm btn-primary" type="button" data-batch-apply>执行</button>
            <button class="btn btn-sm btn-ghost" type="button" data-batch-clear>取消选择</button>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th class="check">
                        <input type="checkbox" data-check-all aria-label="全选">
                    </th>
                    <th>标题</th>
                    <th>类型</th>
                    <th>分类</th>
                    <th>状态</th>
                    <th class="num">浏览</th>
                    <th>更新时间</th>
                    <th class="actions">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $isNote = ($item['type'] ?? 'note') === 'note'; ?>
                    <tr data-row-id="<?= (int) $item['id'] ?>" data-row-type="<?= e((string) ($item['type'] ?? 'post')) ?>">
                        <td class="check">
                            <input type="checkbox" data-check-item value="<?= (int) $item['id'] ?>"
                                   aria-label="选择《<?= e($item['title']) ?>》">
                        </td>
                        <td>
                            <div class="cell-title">
                                <?php if ($isNote): ?>
                                    <?= e($item['title']) ?>
                                    <span class="badge badge-warn">笔记 · 前台发布</span>
                                <?php else: ?>
                                    <a href="<?= url('/admin/contents/' . $item['id'] . '/edit') ?>"><?= e($item['title']) ?></a>
                                <?php endif; ?>
                                <?php if ((int) $item['is_top'] === 1): ?>
                                    <span class="badge badge-info">置顶</span>
                                <?php endif; ?>
                            </div>
                            <div class="cell-sub">/<?= e($item['slug']) ?></div>
                        </td>
                        <td class="muted"><?= e($item['type_label']) ?></td>
                        <td>
                            <?php if ($isNote): ?>
                                <?php /* 笔记不参与分类：即使被批量改过分类，这里也不显示 */ ?>
                                <span class="muted">—</span>
                            <?php else: ?>
                                <select class="select select-sm" data-quick="category_id"
                                        data-id="<?= (int) $item['id'] ?>" title="直接切换分类">
                                    <option value="0" <?= (int) $item['category_id'] === 0 ? 'selected' : '' ?>>未分类</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?= (int) $category['id'] ?>"
                                            <?= (int) $item['category_id'] === (int) $category['id'] ? 'selected' : '' ?>>
                                            <?= e($category['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($isNote): ?>
                                <span class="badge <?= $statusBadge((string) $item['status']) ?>"><?= e($item['status_label']) ?></span>
                            <?php else: ?>
                                <select class="select select-sm" data-quick="status"
                                        data-id="<?= (int) $item['id'] ?>" title="直接切换状态">
                                    <?php foreach (['publish' => '已发布', 'draft' => '草稿', 'private' => '私密'] as $statusValue => $statusText): ?>
                                        <option value="<?= e($statusValue) ?>"
                                            <?= $item['status'] === $statusValue ? 'selected' : '' ?>>
                                            <?= e($statusText) ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <?php if (!in_array($item['status'], ['publish', 'draft', 'private'], true)): ?>
                                        <option value="<?= e((string) $item['status']) ?>" selected><?= e($item['status_label']) ?></option>
                                    <?php endif; ?>
                                </select>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= (int) $item['views'] ?></td>
                        <td class="muted"><?= e($item['update_date']) ?></td>
                        <td class="actions">
                            <div class="row-actions">
                                <?php if (!$isNote): ?>
                                    <a class="link-btn" href="<?= url('/admin/contents/' . $item['id'] . '/edit') ?>">编辑</a>
                                <?php endif; ?>

                                <?php if ($item['status'] === 'publish'): ?>
                                    <a class="link-btn" href="<?= e($item['url']) ?>" target="_blank" rel="noopener">查看</a>
                                <?php endif; ?>

                                <?php if ($item['status'] === 'trash'): ?>
                                    <form class="inline-form" method="post" action="<?= url('/admin/contents/delete') ?>"
                                          data-confirm="彻底删除后不可恢复，确定删除《<?= e($item['title']) ?>》吗？">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="action" value="force">
                                        <button class="link-btn is-danger" type="submit">彻底删除</button>
                                    </form>
                                <?php else: ?>
                                    <form class="inline-form" method="post" action="<?= url('/admin/contents/toggle-top') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button class="link-btn" type="submit"><?= (int) $item['is_top'] === 1 ? '取消置顶' : '置顶' ?></button>
                                    </form>
                                    <form class="inline-form" method="post" action="<?= url('/admin/contents/delete') ?>"
                                          data-confirm="将《<?= e($item['title']) ?>》移入回收站？">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="action" value="trash">
                                        <button class="link-btn is-danger" type="submit">删除</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= partial('pager', ['pager' => $pager]) ?>
    <?php endif; ?>
</div>
