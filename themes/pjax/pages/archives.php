<?php
/**
 * 页面模板：文章归档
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

<?php if ($monthView): ?>
    <section class="card page-hero">
        <div class="flex gap-8">
            <svg class="icon" style="color:var(--brand)"><use href="<?= e(asset('icons.svg')) ?>#i-archive"></use></svg>
            <span class="small faint">按月查看</span>
        </div>
        <h1><?= e($heading) ?></h1>
        <div class="flex gap-16 mt-12 small muted" style="flex-wrap:wrap;align-items:center">
            <span>共 <b style="color:var(--text)"><?= (int) ($pager['total'] ?? count($monthItems)) ?></b> 条</span>
            <a class="btn btn-sm" href="<?= url('/archives') ?>">全部归档</a>
        </div>
    </section>

    <?php if ($monthItems === []): ?>
        <section class="card" style="padding:26px;text-align:center">
            <p class="small muted" style="margin:0">这个月还没有内容。</p>
        </section>
    <?php else: ?>
        <?php foreach ($monthItems as $item): ?>
            <?= partial('card', ['item' => $item]) ?>
        <?php endforeach; ?>

        <?= partial('pager', ['pager' => $pager ?? []]) ?>
    <?php endif; ?>

<?php else: ?>
    <section class="card page-hero">
        <div class="flex gap-8">
            <svg class="icon" style="color:var(--brand)"><use href="<?= e(asset('icons.svg')) ?>#i-archive"></use></svg>
            <span class="small faint">文章归档</span>
        </div>
        <h1><?= e($heading) ?></h1>
        <div class="flex gap-16 mt-12 small muted" style="flex-wrap:wrap">
            <span>共 <b style="color:var(--text)"><?= $totalCount ?></b> 条</span>
            <span>按发布时间倒序</span>
        </div>
    </section>

    <?php if ($archiveTree === []): ?>
        <section class="card" style="padding:26px;text-align:center">
            <p class="small muted" style="margin:0">还没有内容可归档。</p>
        </section>
    <?php else: ?>
        <section class="card" style="padding:14px 24px 20px">
            <?php foreach ($archiveTree as $year => $rows): ?>
                <div class="year-title"><?= e((string) $year) ?> <span><?= count($rows) ?> 条</span></div>

                <?php foreach ($rows as $row): ?>
                    <?php /* 笔记没有详情页，只有文章可点击 */ ?>
                    <?php if ($row['type'] === 'post'): ?>
                        <a class="archive-item" href="<?= e($row['url']) ?>">
                            <time><?= e((string) $row['md']) ?></time>
                            <span class="grow"><?= e((string) $row['title']) ?></span>
                            <span class="tag tag-grey"><?= e((string) $row['type_label']) ?></span>
                        </a>
                    <?php else: ?>
                        <span class="archive-item archive-item--static">
                            <time><?= e((string) $row['md']) ?></time>
                            <span class="grow"><?= e((string) $row['title']) ?></span>
                            <span class="tag"><?= e((string) $row['type_label']) ?></span>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

<?php endif; ?>

<?php /* 页面正文：年视图与月份视图都显示（后台「内容 → 独立页面 → 文章归档」里写） */ ?>
<?php if (trim((string) ($page_item['body'] ?? '')) !== ''): ?>
    <article class="card">
        <div class="prose"><?= $page_item['body'] ?></div>
    </article>
<?php endif; ?>
