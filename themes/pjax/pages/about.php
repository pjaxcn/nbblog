<?php
/**
 * 页面模板：关于博主
 *
 * @var array $page_item
 */
use Nb\Model\CategoryModel;

$siteName = (string) ($site['site.name'] ?? '');
$siteDesc = (string) ($site['site.description'] ?? '');
$favicon  = trim((string) ($site['site.favicon'] ?? ''));
$mail     = trim((string) ($site['site.social_mail'] ?? ''));
$github   = trim((string) ($site['site.social_github'] ?? ''));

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
<section class="card about-hero">
    <div class="avatar">
        <?php if ($favicon !== ''): ?>
            <img src="<?= e($favicon) ?>" alt="<?= e($siteName) ?>">
        <?php else: ?>
            <?= e(mb_substr($siteName, 0, 1)) ?>
        <?php endif; ?>
    </div>
    <div class="grow">
        <h2><?= e((string) ($page_item['title'] ?? '关于博主')) ?></h2>
        <p><?= e($siteDesc !== '' ? $siteDesc : '关于本站与作者') ?></p>

        <?php if ($chips !== []): ?>
            <div class="skill">
                <?php foreach ($chips as $chip): ?>
                    <span class="chip"><?= e($chip) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<article class="card">
    <?php if (trim((string) ($page_item['body'] ?? '')) !== ''): ?>
        <div class="prose"><?= $page_item['body'] ?></div>
    <?php else: ?>
        <div class="prose">
            <h2>关于我</h2>
            <p>这里是关于页面，可在后台「内容 → 独立页面」里编辑正文。</p>
        </div>
    <?php endif; ?>
</article>

<?php if ($mail !== '' || $github !== ''): ?>
    <section class="card" style="padding:20px 24px">
        <h3 style="font-size:15px;font-weight:600;margin-bottom:14px">找我</h3>
        <div class="grid-2" style="gap:12px">
            <?php if ($mail !== ''): ?>
                <a class="card panel" href="mailto:<?= e($mail) ?>" style="box-shadow:none;background:var(--surface-2);color:inherit;text-decoration:none">
                    <div class="flex gap-10">
                        <svg class="icon" style="color:var(--brand)"><use href="<?= e(asset('icons.svg')) ?>#i-mail"></use></svg>
                        <div class="grow">
                            <div class="small bold">邮箱</div>
                            <div class="tiny faint mt-8"><?= e($mail) ?></div>
                        </div>
                    </div>
                </a>
            <?php endif; ?>

            <?php if ($github !== ''): ?>
                <a class="card panel" href="<?= e($github) ?>" target="_blank" rel="noopener"
                   style="box-shadow:none;background:var(--surface-2);color:inherit;text-decoration:none">
                    <div class="flex gap-10">
                        <svg class="icon" style="color:var(--brand)"><use href="<?= e(asset('icons.svg')) ?>#i-github"></use></svg>
                        <div class="grow">
                            <div class="small bold">GitHub</div>
                            <div class="tiny faint mt-8"><?= e($github) ?></div>
                        </div>
                    </div>
                </a>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
