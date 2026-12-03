<?php
/**
 * 头部导航：只显示「分类」与「独立页面」
 *
 * @var array $site
 */
use Nb\Core\Request;
use Nb\Model\CategoryModel;
use Nb\Model\PageModel;

$siteName = (string) ($site['site.name'] ?? 'nbblog');
$subtitle = (string) ($site['site.subtitle'] ?? '');

$path = Request::capture()->path();

$currentUser = auth_user();
$nickname    = (string) ($currentUser['nickname'] ?? $currentUser['username'] ?? '');
$avatar      = (string) ($currentUser['avatar'] ?? '');

try {
    $navCategories = CategoryModel::topLevel();
} catch (\Throwable) {
    $navCategories = [];
}

try {
    $navPages = PageModel::navigation();
} catch (\Throwable) {
    $navPages = [];
}
?>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= url('/') ?>">
            <span class="brand-mark">N</span>
            <span class="brand-text">
                <strong><?= e($siteName) ?></strong>
                <?php if ($subtitle !== ''): ?>
                    <small><?= e($subtitle) ?></small>
                <?php endif; ?>
            </span>
        </a>

        <nav class="site-nav">
            <?php foreach ($navCategories as $category): ?>
                <a class="nav-link<?= $path === '/category/' . $category['slug'] ? ' is-active' : '' ?>"
                   href="<?= e($category['url']) ?>"><?= e($category['name']) ?></a>
            <?php endforeach; ?>

            <?php foreach ($navPages as $navPage): ?>
                <a class="nav-link<?= $path === '/' . $navPage['slug'] ? ' is-active' : '' ?>"
                   href="<?= e($navPage['url']) ?>"><?= e($navPage['title']) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="header-actions">
            <form class="search" action="<?= url('/search') ?>" method="get" role="search">
                <input type="text" name="q" placeholder="搜索文章、笔记、话题…" aria-label="搜索">
                <button class="search__btn" type="submit" aria-label="搜索">⌕</button>
            </form>

            <?php if ($currentUser !== null): ?>
                <a class="header-user" href="<?= url('/me') ?>" title="<?= e($nickname) ?> · 个人中心">
                    <?php if ($avatar !== ''): ?>
                        <img src="<?= e($avatar) ?>" alt="<?= e($nickname) ?>">
                    <?php else: ?>
                        <span class="header-user__initial"><?= e(mb_substr($nickname !== '' ? $nickname : 'N', 0, 1)) ?></span>
                    <?php endif; ?>
                </a>
            <?php else: ?>
                <button class="header-user header-user--icon" type="button" data-auth-open="login" title="登录">☺</button>
            <?php endif; ?>

            <button class="theme-toggle" type="button" data-theme-toggle aria-label="切换深色模式">◐</button>

            <button class="menu-toggle" type="button" data-drawer-open aria-label="菜单">☰</button>
        </div>
    </div>
</header>
