<?php
/**
 * 后台数据备份（独立页，内容与站点设置里的「数据备份」共用同一片段）
 *
 * @var array $items
 * @var array $pager
 */
?>
<div class="page-head">
    <div>
        <h2>数据备份</h2>
        <p>共 <?= (int) $pager['total'] ?> 个备份文件 · 保存在 <code>storage/backups</code></p>
    </div>
    <a class="btn btn-sm btn-ghost" href="<?= url('/admin/settings#backup') ?>">转到站点设置</a>
</div>

<?= partial('admin/setting/partials/backup', ['items' => $items, 'pager' => $pager]) ?>
