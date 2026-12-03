<?php
/**
 * 页面模板：文章归档（default 主题）
 *
 * 两种视图共用：年月总览（/archives）与单月列表（/archives/YYYY-MM）
 *
 * @var array       $page_item
 * @var string|null $month
 * @var array|null  $items
 * @var array|null  $pager
 */
use Nb\Model\ContentModel;

$monthView   = isset($month) && $month !== '';
$monthItems  = $items ?? [];
$pager       = $pager ?? null;
$archiveTree = [];

if (!$monthView) {
    try {
        $archiveTree = ContentModel::archiveList(1000);
    } catch (\Throwable) {
        $archiveTree = [];
    }
}

$totalCount = 0;

foreach ($archiveTree as $yearRows) {
    $totalCount += count($yearRows);
}

$heading = $monthView ? ($month . ' 归档') : (string) ($page_item['title'] ?? '文章归档');
?>
<div class="page-head">
    <h1><?= e($heading) ?></h1>
    <p class="muted">
        <?php if ($monthView): ?>
            共 <?= (int) ($pager['total'] ?? count($monthItems)) ?> 条 ·
            <a href="<?= url('/archives') ?>">全部归档</a>
        <?php else: ?>
            共 <?= $totalCount ?> 条 · 按发布时间倒序
        <?php endif; ?>
    </p>
</div>

<?php if ($monthView): ?>
    <?php if ($monthItems === []): ?>
        <div class="card">
            <p class="muted" style="margin:0">这个月还没有内容。</p>
        </div>
    <?php else: ?>
        <?php foreach ($monthItems as $item): ?>
            <?= partial('card', ['item' => $item]) ?>
        <?php endforeach; ?>

        <?= partial('pager', ['pager' => $pager ?? []]) ?>
    <?php endif; ?>
<?php else: ?>
    <?php if ($archiveTree === []): ?>
        <div class="card">
            <p class="muted" style="margin:0">还没有内容可归档。</p>
        </div>
    <?php else: ?>
        <div class="card archive-list">
            <?php foreach ($archiveTree as $year => $rows): ?>
                <div class="archive-year">
                    <?= e((string) $year) ?>
                    <span class="muted"><?= count($rows) ?> 条</span>
                </div>

                <?php foreach ($rows as $row): ?>
                    <?php /* 笔记没有详情页，只有文章可点击 */ ?>
                    <?php if (($row['type'] ?? 'note') === 'post'): ?>
                        <a class="archive-row" href="<?= e($row['url']) ?>">
                            <time class="muted"><?= e((string) $row['md']) ?></time>
                            <span class="archive-row__title"><?= e((string) $row['title']) ?></span>
                            <span class="chip"><?= e((string) $row['type_label']) ?></span>
                        </a>
                    <?php else: ?>
                        <span class="archive-row is-static">
                            <time class="muted"><?= e((string) $row['md']) ?></time>
                            <span class="archive-row__title"><?= e((string) $row['title']) ?></span>
                            <span class="chip"><?= e((string) $row['type_label']) ?></span>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php /* 页面正文：年视图与月份视图都显示（后台「内容 → 独立页面 → 文章归档」里写） */ ?>
<?php if (trim((string) ($page_item['body'] ?? '')) !== ''): ?>
    <div class="card">
        <div class="prose"><?= $page_item['body'] ?></div>
    </div>
<?php endif; ?>
