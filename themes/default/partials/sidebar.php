<?php
/**
 * 右侧栏：作者 / 搜索 / 分类 / 话题 / 归档 / 统计
 *
 * @var array $site
 */
use Nb\Model\CategoryModel;
use Nb\Model\ContentModel;
use Nb\Model\TopicModel;

$categories = [];
$topics     = [];
$archives   = [];
$stats      = ['total' => 0, 'posts' => 0, 'notes' => 0, 'views' => 0, 'comments' => 0];

try {
    $categories = CategoryModel::all();
    $topics     = TopicModel::all(8);
    $archives   = array_slice(ContentModel::archives(), 0, 6);
    $stats      = ContentModel::stats();
} catch (\Throwable) {
    // 数据表尚未初始化时保持空侧栏
}

$siteName = (string) ($site['site.name'] ?? 'nbblog');
$desc     = (string) ($site['site.description'] ?? '');
$github   = (string) ($site['site.social_github'] ?? '');
$mail     = (string) ($site['site.social_mail'] ?? '');
?>
<aside class="layout-side">
    <div class="card profile-card">
        <div class="profile-avatar"><?= e(mb_substr($siteName, 0, 1)) ?></div>
        <h3 class="profile-name"><?= e($siteName) ?></h3>
        <p class="muted profile-desc"><?= e($desc) ?></p>
        <div class="profile-links">
            <?php if ($github !== ''): ?>
                <a href="<?= e($github) ?>" target="_blank" rel="noopener">GitHub</a>
            <?php endif; ?>
            <?php if ($mail !== ''): ?>
                <a href="mailto:<?= e($mail) ?>">邮箱</a>
            <?php endif; ?>
        </div>
    </div>

    <form class="card side-search" method="get" action="<?= url('/search') ?>">
        <input class="input" type="search" name="q" placeholder="搜索…" aria-label="搜索">
    </form>

    <?php if ($stats['total'] > 0): ?>
        <div class="card side-stats">
            <div class="stat-cell"><strong><?= (int) $stats['posts'] ?></strong><span>文章</span></div>
            <div class="stat-cell"><strong><?= (int) $stats['notes'] ?></strong><span>笔记</span></div>
            <div class="stat-cell"><strong><?= (int) $stats['views'] ?></strong><span>阅读</span></div>
        </div>
    <?php endif; ?>

    <?php if ($categories !== []): ?>
        <div class="card side-block">
            <h3>分类</h3>
            <ul class="side-list">
                <?php foreach ($categories as $category): ?>
                    <li>
                        <a href="<?= e($category['url']) ?>"><?= e($category['name']) ?></a>
                        <span class="muted"><?= (int) $category['count'] ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($topics !== []): ?>
        <div class="card side-block">
            <h3>话题</h3>
            <div class="topic-cloud">
                <?php foreach ($topics as $topic): ?>
                    <a class="chip" href="<?= e($topic['url']) ?>">#<?= e($topic['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($archives !== []): ?>
        <div class="card side-block">
            <h3>归档</h3>
            <ul class="side-list">
                <?php foreach ($archives as $archive): ?>
                    <li>
                        <a href="<?= url('/archives/' . $archive['ym']) ?>"><?= e($archive['ym']) ?></a>
                        <span class="muted"><?= (int) $archive['c'] ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="side-more" href="<?= url('/archives') ?>">全部归档 →</a>
        </div>
    <?php endif; ?>

    <?= hook('theme.sidebar', ['context' => $page_kind ?? 'index']) ?>
</aside>
