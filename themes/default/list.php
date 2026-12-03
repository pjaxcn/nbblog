<?php
/**
 * 通用列表页（分类 / 话题 / 搜索）
 *
 * @var string $heading
 * @var string $subheading
 * @var array  $items
 * @var array  $pager
 * @var string $page_kind
 * @var string $keyword
 */
?>
<div class="page-head">
    <h1><?= e($heading) ?></h1>
    <p class="muted"><?= e($subheading ?? '') ?></p>
</div>

<?php if (($page_kind ?? '') === 'search'): ?>
    <form class="search-bar" method="get" action="<?= url('/search') ?>">
        <input class="input" type="search" name="q" value="<?= e($keyword ?? '') ?>" placeholder="搜索标题、摘要或正文…">
        <button class="btn btn-primary" type="submit">搜索</button>
    </form>
<?php endif; ?>

<div class="layout">
    <div class="layout-main">
        <div class="post-list">
            <?php if ($items === []): ?>
                <div class="card empty">
                    <h2>没有找到内容</h2>
                    <p class="muted">
                        <?= ($page_kind ?? '') === 'search' ? '换个关键词试试，或看看首页的最新内容。' : '这里暂时还是空的。' ?>
                    </p>
                    <a class="btn btn-sm" href="<?= url('/') ?>">返回首页</a>
                </div>
            <?php endif; ?>

            <?php foreach ($items as $item): ?>
                <?= partial('card', ['item' => $item]) ?>
            <?php endforeach; ?>
        </div>

        <?= partial('pager', ['pager' => $pager]) ?>
    </div>

    <?= partial('sidebar') ?>
</div>
