<?php
/**
 * 页面模板：友情链接
 *
 * 友链列表来自 nb_links（后台「内容 → 友情链接」维护）；
 * 申请表单由插件 link-apply 通过 theme.page.links 钩子输出。
 *
 * @var array $page_item
 */
use Nb\Model\LinkModel;

$links = LinkModel::approved(200);
?>
<section class="card page-hero">
    <div class="flex gap-8">
        <svg class="icon" style="color:var(--brand)"><use href="<?= e(asset('icons.svg')) ?>#i-link"></use></svg>
        <span class="small faint">保持联系</span>
    </div>
    <h1><?= e((string) ($page_item['title'] ?? '友情链接')) ?></h1>

    <?php if (trim((string) ($page_item['seo_description'] ?? '')) !== ''): ?>
        <p class="muted small" style="margin-top:8px;line-height:1.8;max-width:600px">
            <?= e((string) $page_item['seo_description']) ?>
        </p>
    <?php endif; ?>
</section>

<?php if ($links !== []): ?>
    <div class="link-grid">
        <?php foreach ($links as $link): ?>
            <a class="card link-card" href="<?= e((string) $link['url']) ?>" target="_blank" rel="noopener nofollow">
                <div class="link-logo">
                    <?php if (trim((string) $link['logo']) !== ''): ?>
                        <img src="<?= e((string) $link['logo']) ?>" alt="<?= e((string) $link['name']) ?>">
                    <?php else: ?>
                        <?= e(mb_substr((string) $link['name'], 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div class="grow">
                    <div class="link-card__name"><?= e((string) $link['name']) ?></div>
                    <div class="link-card__desc"><?= e((string) ($link['description'] !== '' ? $link['description'] : $link['url'])) ?></div>
                </div>
                <svg class="icon icon-sm faint"><use href="<?= e(asset('icons.svg')) ?>#i-external"></use></svg>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php /* 页面正文：后台「内容 → 独立页面」里写的详细说明 */ ?>
<?php if (trim((string) ($page_item['body'] ?? '')) !== ''): ?>
    <article class="card">
        <div class="prose"><?= $page_item['body'] ?></div>
    </article>
<?php endif; ?>

<?php /* 申请表单：由「友链申请」插件提供，停用插件后这里自然为空 */ ?>
<?= hook('theme.page.links', ['page' => $page_item ?? null]) ?>
