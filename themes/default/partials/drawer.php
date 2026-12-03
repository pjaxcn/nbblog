<?php
/**
 * 移动端抽屉导航：只显示「分类」与「独立页面」
 *
 * @var array $site
 */
use Nb\Core\Request;
use Nb\Model\CategoryModel;
use Nb\Model\PageModel;

$path = Request::capture()->path();

$categories = [];
$pages      = [];

try {
    $categories = CategoryModel::topLevel();
    $pages      = PageModel::navigation();
} catch (\Throwable) {
    // 忽略
}
?>
<div class="drawer-mask" data-drawer-mask hidden></div>

<aside class="drawer" data-drawer>
    <div class="drawer__head">
        <a class="brand" href="<?= url('/') ?>"><span class="brand-mark">N</span><?= e((string) ($site['site.name'] ?? 'nbblog')) ?></a>
        <button class="drawer__close" type="button" data-drawer-close aria-label="关闭">×</button>
    </div>

    <nav class="drawer__nav">
        <?php if ($categories !== []): ?>
            <div class="drawer__group">分类</div>

            <?php foreach ($categories as $category): ?>
                <a class="drawer__link<?= $path === '/category/' . $category['slug'] ? ' is-active' : '' ?>"
                   href="<?= e($category['url']) ?>">
                    <?= e($category['name']) ?>
                    <?php if ((int) $category['count'] > 0): ?><span class="drawer__count"><?= (int) $category['count'] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($pages !== []): ?>
            <div class="drawer__group">页面</div>

            <?php foreach ($pages as $page): ?>
                <a class="drawer__link<?= $path === '/' . $page['slug'] ? ' is-active' : '' ?>" href="<?= url('/' . $page['slug']) ?>">
                    <?= e($page['title']) ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </nav>

    <div class="drawer__foot">
        <?php if (auth_check()): ?>
            <a class="btn btn-primary btn-block" href="<?= url('/me') ?>">进入个人中心</a>
        <?php else: ?>
            <button class="btn btn-primary btn-block" type="button" data-auth-open="login">登录 / 注册</button>
        <?php endif; ?>
    </div>
</aside>
