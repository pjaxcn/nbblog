<?php
/**
 * 页脚
 *
 * @var array $site
 */
$copyright = (string) ($site['site.copyright'] ?? '');
$icp       = (string) ($site['site.icp'] ?? '');
?>
<footer class="site-footer">
    <div class="container footer-inner">
        <span><?= $copyright !== '' ? e($copyright) : '© ' . date('Y') . ' ' . e((string) ($site['site.name'] ?? 'nbblog')) ?></span>
        <span class="footer-meta">
            <?php if ($icp !== ''): ?>
                <span><?= e($icp) ?></span>
            <?php endif; ?>
            <span>nbblog v<?= e(NB_VERSION) ?></span>
        </span>
    </div>
</footer>
