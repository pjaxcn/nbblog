<?php
/**
 * 后台评论管理
 *
 * @var array $items
 * @var array $pager
 * @var array $filters
 * @var array $counts
 */
$status = (string) ($filters['status'] ?? '');
$kw     = (string) ($filters['keyword'] ?? '');

$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$tabs = [
    ''         => ['label' => '全部', 'count' => $counts['all'] ?? 0],
    'pending'  => ['label' => '待审核', 'count' => $counts['pending'] ?? 0],
    'approved' => ['label' => '已通过', 'count' => $counts['approved'] ?? 0],
    'spam'     => ['label' => '垃圾', 'count' => $counts['spam'] ?? 0],
    'trash'    => ['label' => '回收站', 'count' => $counts['trash'] ?? 0],
];

$tabUrl = static function (string $value) use ($kw): string {
    $query = array_filter(['status' => $value, 'keyword' => $kw], static fn ($v) => $v !== '');

    return url('/admin/comments') . ($query ? '?' . http_build_query($query) : '');
};

$statusBadge = static fn (string $s): string => match ($s) {
    'approved' => 'badge-ok',
    'pending'  => 'badge-warn',
    'spam'     => 'badge',
    'trash'    => 'badge-danger',
    default    => 'badge',
};
?>
<div class="page-head">
    <div>
        <h2>评论管理</h2>
        <p>
            共 <?= (int) $pager['total'] ?> 条
            <?php if ((int) ($counts['pending'] ?? 0) > 0): ?>
                · <span class="badge badge-warn"><?= (int) $counts['pending'] ?> 条待审核</span>
            <?php endif; ?>
        </p>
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

        <form method="get" action="<?= url('/admin/comments') ?>" class="grow">
            <?php if ($status !== ''): ?>
                <input type="hidden" name="status" value="<?= e($status) ?>">
            <?php endif; ?>
            <input class="input" type="search" name="keyword" value="<?= e($kw) ?>" placeholder="搜索评论内容或昵称">
            <button class="btn btn-sm" type="submit"><?= $icon('i-search') ?>搜索</button>
            <?php if ($kw !== ''): ?>
                <a class="link-btn" href="<?= url('/admin/comments' . ($status !== '' ? '?status=' . $status : '')) ?>">重置</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($items === []): ?>
        <div class="empty"><?= $icon('i-comment') ?>暂无评论。</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>评论内容</th>
                    <th>评论人</th>
                    <th>所属内容</th>
                    <th>状态</th>
                    <th>时间</th>
                    <th class="actions">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td style="max-width:340px">
                            <div class="small"><?= e(\Nb\Core\Str::limit((string) $item['content'], 80)) ?></div>
                        </td>
                        <td>
                            <div class="cell-title">
                                <span class="avatar" style="width:26px;height:26px;font-size:11px">
                                    <?php if ((string) ($item['avatar'] ?? '') !== ''): ?>
                                        <img src="<?= e((string) $item['avatar']) ?>" alt="">
                                    <?php else: ?>
                                        <?= e((string) ($item['initial'] ?? '?')) ?>
                                    <?php endif; ?>
                                </span>
                                <?= e($item['nickname']) ?>
                            </div>
                            <div class="cell-sub"><?= e((string) $item['ip']) ?></div>
                        </td>
                        <td class="muted">
                            <?php if (($item['url'] ?? '') !== ''): ?>
                                <a href="<?= e($item['url']) ?>" target="_blank" rel="noopener">
                                    <?= e(\Nb\Core\Str::limit((string) $item['title'], 22)) ?>
                                </a>
                            <?php else: ?>
                                <?= e((string) $item['title']) ?>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $statusBadge((string) $item['status']) ?>"><?= e($item['status_label']) ?></span></td>
                        <td class="muted"><?= e($item['ago']) ?></td>
                        <td class="actions">
                            <div class="row-actions">
                                <?php
                                $actions = [
                                    ['to' => 'approved', 'label' => '通过', 'show' => $item['status'] !== 'approved'],
                                    ['to' => 'spam', 'label' => '垃圾', 'show' => $item['status'] !== 'spam'],
                                    ['to' => 'pending', 'label' => '待审', 'show' => $item['status'] !== 'pending'],
                                ];
                                ?>
                                <?php foreach ($actions as $action): ?>
                                    <?php if ($action['show']): ?>
                                        <form class="inline-form" method="post" action="<?= url('/admin/comments/status') ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <input type="hidden" name="to" value="<?= e($action['to']) ?>">
                                            <input type="hidden" name="back_status" value="<?= e($status) ?>">
                                            <button class="link-btn" type="submit"><?= e($action['label']) ?></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endforeach; ?>

                                <form class="inline-form" method="post" action="<?= url('/admin/comments/delete') ?>"
                                      data-confirm="确定删除这条评论吗？删除后不可恢复。">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button class="link-btn is-danger" type="submit">删除</button>
                                </form>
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
