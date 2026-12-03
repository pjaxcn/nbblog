<?php
/**
 * 后台布局：左侧栏 + 顶栏
 *
 * @var string $title
 * @var string $content
 * @var array  $site
 * @var array|null $user
 */
use Nb\Core\Auth;
use Nb\Core\Request;

$siteName = (string) ($site['site.name'] ?? 'nbblog');
$username = (string) ($user['nickname'] ?? '');
$username = $username !== '' ? $username : (string) ($user['username'] ?? 'admin');
$initial  = mb_substr($username, 0, 1);
$roleName = Auth::isSuper() ? '超级管理员' : '管理员';

$adminPath = Request::capture()->path();

$pendingComments = 0;
try {
    $pendingComments = (int) (\Nb\Model\CommentModel::counts()['pending'] ?? 0);
} catch (\Throwable) {
    $pendingComments = 0;
}

$icon = static fn (string $name, string $class = 'icon icon-sm'): string
    => '<svg class="' . $class . '" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$isActive = static fn (string $prefix): bool => str_starts_with($adminPath, $prefix);
$pageTitle = (string) ($title ?? '后台');
?><!doctype html>
<html lang="zh-CN" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($pageTitle . ' · ' . $siteName . ' 管理后台') ?></title>
    <link rel="stylesheet" href="<?= admin_asset('css/admin.css') ?>">
    <?= hook('admin.head') ?>
</head>
<body data-base="<?= e(url_base()) ?>">

<div class="admin">
    <aside class="admin-side">
        <div class="admin-brand">
            <div class="admin-brand__logo">N</div>
            <div>
                <?= e($siteName) ?>
                <small>管理后台</small>
            </div>
        </div>

        <a class="menu-link<?= $adminPath === '/admin' || $adminPath === '/admin/dashboard' ? ' active' : '' ?>" href="<?= url('/admin') ?>">
            <?= $icon('i-grid') ?>仪表盘
        </a>

        <div class="menu-label">内容</div>
        <a class="menu-link<?= $isActive('/admin/contents') && $adminPath !== '/admin/contents/create' ? ' active' : '' ?>" href="<?= url('/admin/contents') ?>">
            <?= $icon('i-doc') ?>内容管理
        </a>
        <a class="menu-link<?= $adminPath === '/admin/contents/create' ? ' active' : '' ?>" href="<?= url('/admin/contents/create') ?>">
            <?= $icon('i-pen') ?>写文章
        </a>
        <a class="menu-link<?= $isActive('/admin/categories') ? ' active' : '' ?>" href="<?= url('/admin/categories') ?>">
            <?= $icon('i-tag') ?>分类管理
        </a>
        <a class="menu-link<?= $isActive('/admin/pages') ? ' active' : '' ?>" href="<?= url('/admin/pages') ?>">
            <?= $icon('i-link') ?>独立页面
        </a>
        <a class="menu-link<?= $isActive('/admin/links') ? ' active' : '' ?>" href="<?= url('/admin/links') ?>">
            <?= $icon('i-external') ?>友情链接
        </a>
        <a class="menu-link<?= $isActive('/admin/comments') ? ' active' : '' ?>" href="<?= url('/admin/comments') ?>">
            <?= $icon('i-comment') ?>评论
            <?php if ($pendingComments > 0): ?><span class="menu-badge"><?= $pendingComments ?></span><?php endif; ?>
        </a>
        <a class="menu-link<?= $isActive('/admin/media') ? ' active' : '' ?>" href="<?= url('/admin/media') ?>">
            <?= $icon('i-image') ?>媒体库
        </a>

        <div class="menu-label">外观</div>
        <a class="menu-link<?= $isActive('/admin/themes') ? ' active' : '' ?>" href="<?= url('/admin/themes') ?>">
            <?= $icon('i-palette') ?>主题
        </a>
        <a class="menu-link<?= $isActive('/admin/plugins') ? ' active' : '' ?>" href="<?= url('/admin/plugins') ?>">
            <?= $icon('i-tool') ?>插件
        </a>
        <a class="menu-link<?= $isActive('/admin/store') ? ' active' : '' ?>" href="<?= url('/admin/store') ?>">
            <?= $icon('i-star') ?>应用商店
        </a>

        <div class="menu-label">系统</div>
        <a class="menu-link<?= $isActive('/admin/users') ? ' active' : '' ?>" href="<?= url('/admin/users') ?>">
            <?= $icon('i-user') ?>用户管理
        </a>

        <a class="menu-link<?= $isActive('/admin/settings') ? ' active' : '' ?>" href="<?= url('/admin/settings') ?>">
            <?= $icon('i-settings') ?>站点设置
        </a>

        <?= hook('admin.menu') ?>

        <div class="admin-side__foot">
            <a class="menu-link" href="<?= url('/') ?>" target="_blank" rel="noopener">
                <?= $icon('i-external') ?>查看站点
            </a>
            <a class="menu-link" href="<?= url('/admin/logout') ?>">
                <?= $icon('i-logout') ?>退出登录
            </a>
        </div>
    </aside>

    <div>
        <header class="admin-top">
            <div class="row">
                <button class="icon-btn menu-toggle" type="button" data-menu-toggle aria-label="菜单">
                    <?= $icon('i-menu', 'icon') ?>
                </button>
                <div class="crumb">
                    <span>后台</span>
                    <?= $icon('i-chevron', 'icon') ?>
                    <b><?= e($pageTitle) ?></b>
                </div>
            </div>

            <div class="admin-top__right">
                <button class="icon-btn" type="button" data-theme-toggle title="切换主题" aria-label="切换主题">
                    <?= $icon('i-moon', 'icon') ?>
                </button>
                <a class="btn btn-sm btn-ghost" href="<?= url('/admin/contents/create') ?>">
                    <?= $icon('i-plus') ?>新建
                </a>
                <a class="admin-user" href="<?= url('/me') ?>" title="个人资料">
                    <div class="avatar">
                        <?php if ((string) ($user['avatar'] ?? '') !== ''): ?>
                            <img src="<?= e((string) $user['avatar']) ?>" alt="">
                        <?php else: ?>
                            <?= e($initial) ?>
                        <?php endif; ?>
                    </div>
                    <div class="small">
                        <div class="bold"><?= e($username) ?></div>
                        <div class="tiny faint"><?= e($roleName) ?></div>
                    </div>
                </a>
            </div>
        </header>

        <div class="admin-body">
            <?php foreach (flash_pull() as $flash): ?>
                <div class="alert alert-<?= $flash['type'] === 'success' ? 'ok' : 'error' ?> mb-16"><?= e($flash['message']) ?></div>
            <?php endforeach; ?>

            <?= $content ?>
        </div>
    </div>
</div>

<script src="<?= admin_asset('js/admin.js') ?>" defer></script>
</body>
</html>
