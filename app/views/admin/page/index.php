<?php
/**
 * 后台独立页面列表
 *
 * @var array $items
 * @var array $pager
 * @var array $filters
 */
$kw     = (string) ($filters['keyword'] ?? '');
$status = (string) ($filters['status'] ?? '');

$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2>独立页面</h2>
        <p>关于、友链、留言板这类固定页面 · 共 <?= (int) $pager['total'] ?> 个</p>
    </div>
    <a class="btn btn-primary btn-sm" href="<?= url('/admin/pages/create') ?>"><?= $icon('i-plus') ?>新建页面</a>
</div>

<div class="panel-card">
    <div class="filterbar">
        <form method="get" action="<?= url('/admin/pages') ?>" class="grow">
            <input class="input" type="search" name="keyword" value="<?= e($kw) ?>" placeholder="搜索标题或别名">
            <select class="select" name="status">
                <option value="">全部状态</option>
                <option value="publish" <?= $status === 'publish' ? 'selected' : '' ?>>已发布</option>
                <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>草稿</option>
                <option value="private" <?= $status === 'private' ? 'selected' : '' ?>>私密</option>
            </select>
            <button class="btn btn-sm" type="submit"><?= $icon('i-search') ?>筛选</button>
            <?php if ($kw !== '' || $status !== ''): ?>
                <a class="link-btn" href="<?= url('/admin/pages') ?>">重置</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($items === []): ?>
        <div class="empty">
            <?= $icon('i-doc') ?>
            还没有独立页面。<a href="<?= url('/admin/pages/create') ?>">新建一个</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>标题</th>
                    <th>别名</th>
                    <th>导航</th>
                    <th>状态</th>
                    <th class="num">排序</th>
                    <th class="num">浏览</th>
                    <th>更新时间</th>
                    <th class="actions">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>
                            <div class="cell-title">
                                <a href="<?= url('/admin/pages/' . $item['id'] . '/edit') ?>"><?= e($item['title']) ?></a>
                            </div>
                        </td>
                        <td class="muted">/<?= e($item['slug']) ?></td>
                        <td>
                            <button class="switch<?= (int) $item['in_nav'] === 1 ? ' on' : '' ?>" type="button"
                                    data-nav-toggle="<?= (int) $item['id'] ?>"
                                    title="点击切换导航显示"></button>
                        </td>
                        <td>
                            <?php
                            $badge = ['publish' => 'badge-ok', 'draft' => 'badge', 'private' => 'badge-warn'][$item['status']] ?? 'badge';
                            $label = ['publish' => '已发布', 'draft' => '草稿', 'private' => '私密'][$item['status']] ?? $item['status'];
                            ?>
                            <span class="badge <?= $badge ?>"><?= e($label) ?></span>
                        </td>
                        <td class="num"><?= (int) $item['sort'] ?></td>
                        <td class="num"><?= (int) $item['views'] ?></td>
                        <td class="muted"><?= e((string) $item['date']) ?></td>
                        <td class="actions">
                            <div class="row-actions">
                                <a class="link-btn" href="<?= url('/admin/pages/' . $item['id'] . '/edit') ?>">编辑</a>
                                <a class="link-btn" href="<?= e($item['url']) ?>" target="_blank" rel="noopener">查看</a>
                                <form class="inline-form" method="post" action="<?= url('/admin/pages/delete') ?>"
                                      data-confirm="删除页面「<?= e($item['title']) ?>」？删除后不可恢复。">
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

<div class="panel-card">
    <div class="panel-card__head"><h3>说明</h3></div>
    <div class="panel-card__body">
        <ul class="small muted" style="margin:0;padding-left:18px;line-height:1.9">
            <li>独立页面用 Markdown 编写，访客通过 <code>/{别名}</code> 访问</li>
            <li>「导航显示」开启后，会在前台主题的导航区展示（各主题位置不同，由主题决定）</li>
            <li>模板字段仅作标记，具体呈现由主题里的页面模板实现</li>
        </ul>
    </div>
</div>
