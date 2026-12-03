<?php
/**
 * 列表页（分类 / 话题 / 搜索）
 *
 * @var string $heading
 * @var string $subheading
 * @var array  $items
 * @var array  $pager
 * @var string $page_kind
 * @var string $keyword
 */
?>
<div class="card" style="padding:14px 18px">
    <div class="between" style="display:flex;align-items:center;justify-content:space-between;gap:12px">
        <div>
            <h1 style="font-size:17px;margin:0"><?= e($heading) ?></h1>
            <?php if (($subheading ?? '') !== ''): ?>
                <p class="small muted" style="margin:4px 0 0"><?= e($subheading) ?></p>
            <?php endif; ?>
        </div>
        <a class="btn btn-sm" href="<?= url('/') ?>">返回首页</a>
    </div>
</div>

<?php if (($page_kind ?? '') === 'search'): ?>
    <form class="card" style="padding:12px 16px;display:flex;gap:10px" method="get" action="<?= url('/search') ?>">
        <input class="input" style="flex:1" type="search" name="q" value="<?= e($keyword ?? '') ?>"
               placeholder="搜索标题、摘要或正文…">
        <button class="btn btn-sm btn-primary" type="submit">搜索</button>
    </form>
<?php endif; ?>

<?php if ($items === []): ?>
    <div class="card" style="padding:34px;text-align:center">
        <h2 style="font-size:17px;margin:0 0 6px">没有找到内容</h2>
        <p class="muted small" style="margin:0">
            <?= ($page_kind ?? '') === 'search' ? '换个关键词试试。' : '这里暂时还是空的。' ?>
        </p>
    </div>
<?php endif; ?>

<?php foreach ($items as $item): ?>
    <?= partial('card', ['item' => $item]) ?>
<?php endforeach; ?>

<?= partial('pager', ['pager' => $pager]) ?>
