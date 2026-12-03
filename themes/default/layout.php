<?php
/**
 * 前台主布局
 *
 * @var string $title
 * @var string $content
 * @var array  $site
 * @var array|null $user
 */
$accent        = (string) theme_option('accent_color', '#3366ff');
$showSidebar   = !in_array(theme_option('show_sidebar', true), [false, 0, '0', ''], true);
$currentUser   = auth_user();
$registerOn    = (string) setting('user.register_enabled', '0') === '1';
?><!doctype html>
<html lang="zh-CN" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($title ?? ($site['site.name'] ?? 'nbblog')) ?></title>
    <meta name="description" content="<?= e($site['site.description'] ?? '') ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <link rel="icon" href="<?= e($site['site.favicon'] ?? '') ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('css/features.css') ?>">
    <style>:root { --accent: <?= e($accent) ?>; --accent-weak: color-mix(in srgb, <?= e($accent) ?> 12%, transparent); }</style>
    <script>
        (function () {
            var mode = localStorage.getItem('nb-theme-default') || 'light';
            document.documentElement.setAttribute('data-theme', mode === 'dark' ? 'dark' : 'light');
        })();
    </script>
    <?= hook('theme.head') ?>
</head>
<body class="<?= $showSidebar ? '' : 'no-sidebar' ?><?= $currentUser === null ? ' is-guest' : '' ?>" data-base="<?= e(url_base()) ?>">
<?= \Nb\Core\View::partial('header', ['site' => $site]) ?>

<main class="container">
    <?php foreach (flash_pull() as $flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'ok' : 'error' ?>"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>

    <?= $content ?>
</main>

<?= \Nb\Core\View::partial('footer', ['site' => $site]) ?>

<?= \Nb\Core\View::partial('drawer', ['site' => $site]) ?>

<?php if ($currentUser === null): ?>
    <?= \Nb\Core\View::partial('auth-modal', ['site' => $site]) ?>
<?php endif; ?>

<nav class="bottom-nav">
    <a class="bottom-nav__item<?= \Nb\Core\Request::capture()->path() === '/' ? ' is-active' : '' ?>" href="<?= url('/') ?>">
        <span>首页</span>
    </a>
    <a class="bottom-nav__item<?= str_starts_with(\Nb\Core\Request::capture()->path(), '/archives') ? ' is-active' : '' ?>" href="<?= url('/archives') ?>">
        <span>归档</span>
    </a>
    <a class="bottom-nav__item<?= str_starts_with(\Nb\Core\Request::capture()->path(), '/search') ? ' is-active' : '' ?>" href="<?= url('/search') ?>">
        <span>搜索</span>
    </a>
    <?php if ($currentUser !== null): ?>
        <a class="bottom-nav__item<?= str_starts_with(\Nb\Core\Request::capture()->path(), '/me') ? ' is-active' : '' ?>" href="<?= url('/me') ?>">
            <span>我的</span>
        </a>
    <?php else: ?>
        <button class="bottom-nav__item" type="button" data-auth-open="login">
            <span>登录</span>
        </button>
    <?php endif; ?>
</nav>

<button class="back-top" type="button" data-to-top aria-label="回到顶部" title="回到顶部">↑</button>

<script src="<?= asset('js/app.js') ?>" defer></script>
<script src="<?= asset('js/features.js') ?>" defer></script>
<?= hook('theme.footer') ?>
<?= (string) setting('seo.stat_code', '') ?>
</body>
</html>
