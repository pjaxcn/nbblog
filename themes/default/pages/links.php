<?php
/**
 * 独立页面模板：友情链接
 *
 * @var array $page_item
 */
use Nb\Model\LinkModel;

$links = LinkModel::approved(200);
$siteName = (string) setting('site.name', '');
$siteDesc = (string) setting('site.description', '');
$siteUrl  = trim((string) setting('site.domain', ''));

if ($siteUrl === '') {
    $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $siteUrl = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? '');
}
?>
<div class="page-head">
    <h1><?= e((string) ($page_item['title'] ?? '友情链接')) ?></h1>
    <?php if (trim((string) ($page_item['seo_description'] ?? '')) !== ''): ?>
        <p class="muted"><?= e((string) $page_item['seo_description']) ?></p>
    <?php endif; ?>
</div>

<?php if ($links !== []): ?>
    <div class="link-grid">
        <?php foreach ($links as $link): ?>
            <a class="card link-card" href="<?= e((string) $link['url']) ?>" target="_blank" rel="noopener nofollow">
                <span class="link-card__logo">
                    <?php if (trim((string) $link['logo']) !== ''): ?>
                        <img src="<?= e((string) $link['logo']) ?>" alt="">
                    <?php else: ?>
                        <?= e(mb_substr((string) $link['name'], 0, 1)) ?>
                    <?php endif; ?>
                </span>
                <span class="link-card__body">
                    <strong><?= e((string) $link['name']) ?></strong>
                    <small class="muted"><?= e((string) ($link['description'] !== '' ? $link['description'] : $link['url'])) ?></small>
                </span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (trim((string) ($page_item['body'] ?? '')) !== ''): ?>
    <div class="card">
        <div class="prose"><?= $page_item['body'] ?></div>
    </div>
<?php endif; ?>

<?php /* 申请表单由「友链申请」插件提供；未启用插件时这里为空 */ ?>
<?= hook('theme.page.links', ['page' => $page_item ?? null]) ?>
