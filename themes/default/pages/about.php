<?php
/**
 * 独立页面模板：关于博主
 *
 * @var array $page_item
 */
use Nb\Model\CategoryModel;

$siteName = (string) setting('site.name', '');
$siteDesc = (string) setting('site.description', '');
$favicon  = trim((string) setting('site.favicon', ''));
$mail     = trim((string) setting('site.social_mail', ''));
$github   = trim((string) setting('site.social_github', ''));

$chips = [];

try {
    foreach (CategoryModel::topLevel() as $category) {
        $chips[] = (string) $category['name'];
    }
} catch (\Throwable) {
    $chips = [];
}

$chips = array_slice($chips, 0, 5);
?>
<div class="about-head">
    <div class="about-head__avatar">
        <?php if ($favicon !== ''): ?>
            <img src="<?= e($favicon) ?>" alt="<?= e($siteName) ?>">
        <?php else: ?>
            <?= e(mb_substr($siteName, 0, 1)) ?>
        <?php endif; ?>
    </div>

    <div class="about-head__body">
        <h1><?= e((string) ($page_item['title'] ?? '关于博主')) ?></h1>
        <p class="muted"><?= e($siteDesc !== '' ? $siteDesc : '关于本站与作者') ?></p>

        <?php if ($chips !== []): ?>
            <div class="about-chips">
                <?php foreach ($chips as $chip): ?>
                    <span class="chip"><?= e($chip) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <?php if (trim((string) ($page_item['body'] ?? '')) !== ''): ?>
        <div class="prose"><?= $page_item['body'] ?></div>
    <?php else: ?>
        <div class="prose">
            <h2>关于我</h2>
            <p>这里是关于页面，可在后台「内容 → 独立页面」里编辑正文。</p>
        </div>
    <?php endif; ?>
</div>

<?php if ($mail !== '' || $github !== ''): ?>
    <div class="card">
        <h3>找我</h3>
        <div class="about-contact">
            <?php if ($mail !== ''): ?>
                <a class="about-contact__item" href="mailto:<?= e($mail) ?>">
                    <span>邮箱</span>
                    <small class="muted"><?= e($mail) ?></small>
                </a>
            <?php endif; ?>

            <?php if ($github !== ''): ?>
                <a class="about-contact__item" href="<?= e($github) ?>" target="_blank" rel="noopener">
                    <span>GitHub</span>
                    <small class="muted"><?= e($github) ?></small>
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
