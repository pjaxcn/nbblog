<?php
/**
 * 左侧导航
 * 第一块：首页 + 后台一级分类（parent_id = 0）
 * 第二块：独立页面（in_nav = 1，含「文章归档」）
 * 超管可直接拖动分类、页面调整顺序
 */
use Nb\Core\Auth;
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
    // 数据未初始化时保持空导航
}

$canSort = Auth::isSuper();
?>
<nav class="nav-card card" data-sort-list="category">
    <a class="nav-item<?= $path === '/' ? ' active' : '' ?>" href="<?= url('/') ?>">
        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-home"></use></svg>首页
    </a>

    <?php foreach ($categories as $category): ?>
        <a class="nav-item<?= $path === '/category/' . $category['slug'] ? ' active' : '' ?>"
           href="<?= e($category['url']) ?>"
           <?= $canSort ? 'draggable="true" data-sort-id="' . (int) $category['id'] . '"' : '' ?>>
            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-doc"></use></svg><?= e($category['name']) ?>
            <?php if ((int) $category['count'] > 0): ?>
                <span class="nav-count"><?= (int) $category['count'] ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($pages !== []): ?>
    <nav class="nav-card card" data-sort-list="page">
        <div class="nav-card__label">页面</div>

        <?php foreach ($pages as $page): ?>
            <?php $active = $path === '/' . $page['slug'] || ($page['slug'] === 'archives' && str_starts_with($path, '/archives')); ?>
            <a class="nav-item<?= $active ? ' active' : '' ?>" href="<?= url('/' . $page['slug']) ?>"
               <?= $canSort ? 'draggable="true" data-sort-id="' . (int) $page['id'] . '"' : '' ?>>
                <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-<?= e($page['icon'] !== '' ? $page['icon'] : 'link') ?>"></use></svg><?= e($page['title']) ?>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>
