<?php
/**
 * 分页（旧站 .pager 结构：直接子元素 a / span）
 *
 * @var array $pager
 */
$page  = (int) ($pager['page'] ?? 1);
$pages = (int) ($pager['pages'] ?? 1);

if ($pages <= 1) {
    return;
}

$window = 2;
$from   = max(1, $page - $window);
$to     = min($pages, $page + $window);
?>
<nav class="pager">
    <?php if ($page > 1): ?>
        <a href="<?= e(page_url($page - 1)) ?>">上一页</a>
    <?php else: ?>
        <span class="is-disabled">上一页</span>
    <?php endif; ?>

    <?php if ($from > 1): ?>
        <a href="<?= e(page_url(1)) ?>">1</a>
        <?php if ($from > 2): ?><span class="pager-gap">…</span><?php endif; ?>
    <?php endif; ?>

    <?php for ($i = $from; $i <= $to; $i++): ?>
        <?php if ($i === $page): ?>
            <span class="active"><?= $i ?></span>
        <?php else: ?>
            <a href="<?= e(page_url($i)) ?>"><?= $i ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($to < $pages): ?>
        <?php if ($to < $pages - 1): ?><span class="pager-gap">…</span><?php endif; ?>
        <a href="<?= e(page_url($pages)) ?>"><?= $pages ?></a>
    <?php endif; ?>

    <?php if ($page < $pages): ?>
        <a href="<?= e(page_url($page + 1)) ?>">下一页</a>
    <?php else: ?>
        <span class="is-disabled">下一页</span>
    <?php endif; ?>
</nav>
