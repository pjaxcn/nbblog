<?php
/**
 * 分页
 *
 * @var array $pager {total, page, per_page, pages}
 */
$total = (int) ($pager['total'] ?? 0);
$page  = (int) ($pager['page'] ?? 1);
$pages = (int) ($pager['pages'] ?? 0);

if ($pages <= 1) {
    return;
}

$start = max(1, $page - 2);
$end   = min($pages, $start + 4);
$start = max(1, $end - 4);
?>
<nav class="pager" aria-label="分页">
    <?php if ($page > 1): ?>
        <a class="pager__link" href="<?= e(page_url($page - 1)) ?>" rel="prev">上一页</a>
    <?php else: ?>
        <span class="pager__link is-disabled">上一页</span>
    <?php endif; ?>

    <?php if ($start > 1): ?>
        <a class="pager__link" href="<?= e(page_url(1)) ?>">1</a>
        <?php if ($start > 2): ?><span class="pager__gap">…</span><?php endif; ?>
    <?php endif; ?>

    <?php for ($i = $start; $i <= $end; $i++): ?>
        <?php if ($i === $page): ?>
            <span class="pager__link is-active"><?= $i ?></span>
        <?php else: ?>
            <a class="pager__link" href="<?= e(page_url($i)) ?>"><?= $i ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($end < $pages): ?>
        <?php if ($end < $pages - 1): ?><span class="pager__gap">…</span><?php endif; ?>
        <a class="pager__link" href="<?= e(page_url($pages)) ?>"><?= $pages ?></a>
    <?php endif; ?>

    <?php if ($page < $pages): ?>
        <a class="pager__link" href="<?= e(page_url($page + 1)) ?>" rel="next">下一页</a>
    <?php else: ?>
        <span class="pager__link is-disabled">下一页</span>
    <?php endif; ?>
</nav>
