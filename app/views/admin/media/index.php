<?php
/**
 * 后台媒体库
 *
 * @var array $items
 * @var array $pager
 * @var string $keyword
 * @var int $maxMb
 */
$icon = static fn (string $name, string $class = 'icon icon-sm'): string
    => '<svg class="' . $class . '" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2>媒体库</h2>
        <p>共 <?= (int) $pager['total'] ?> 张图片 · 单张不超过 <?= (int) $maxMb ?>MB</p>
    </div>
</div>

<div class="panel-card">
    <div class="panel-card__body">
        <form method="post" action="<?= url('/admin/media/upload') ?>" enctype="multipart/form-data" data-upload-form>
            <?= csrf_field() ?>

            <label class="upload-drop" data-upload-drop>
                <input type="file" name="files[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple hidden data-upload-input>
                <?= $icon('i-image', 'icon icon-lg') ?>
                <strong>点击选择图片</strong>
                <span class="faint small">也可以把图片直接拖到这里 · 支持 jpg / png / gif / webp</span>
            </label>

            <div class="upload-actions">
                <span class="faint small" data-upload-selected>未选择文件</span>
                <button class="btn btn-primary" type="submit"><?= $icon('i-up') ?>开始上传</button>
            </div>
        </form>
    </div>
</div>

<div class="panel-card">
    <div class="filterbar">
        <form method="get" action="<?= url('/admin/media') ?>" class="grow">
            <input class="input" type="search" name="keyword" value="<?= e($keyword) ?>" placeholder="搜索文件名">
            <button class="btn btn-sm" type="submit"><?= $icon('i-search') ?>搜索</button>
            <?php if ($keyword !== ''): ?>
                <a class="link-btn" href="<?= url('/admin/media') ?>">重置</a>
            <?php endif; ?>
        </form>
        <?php if ((int) $pager['pages'] > 1): ?>
            <span class="faint tiny">第 <?= (int) $pager['page'] ?> / <?= (int) $pager['pages'] ?> 页</span>
        <?php endif; ?>
    </div>

    <?php if ($items === []): ?>
        <div class="empty">
            <?= $icon('i-image', 'icon') ?>
            <?= $keyword === '' ? '还没有上传过图片' : '没有匹配的图片' ?>
        </div>
    <?php else: ?>
        <div class="media-grid">
            <?php foreach ($items as $item): ?>
                <figure class="media-card">
                    <div class="media-thumb">
                        <?php if ($item['is_image']): ?>
                            <img src="<?= e($item['url']) ?>" alt="<?= e($item['name']) ?>" loading="lazy">
                        <?php else: ?>
                            <?= $icon('i-doc', 'icon') ?>
                        <?php endif; ?>
                    </div>

                    <figcaption class="media-meta">
                        <div class="media-name" title="<?= e($item['name']) ?>"><?= e(\Nb\Core\Str::limit((string) $item['name'], 18)) ?></div>
                        <div class="faint tiny">
                            <?= e($item['size_text']) ?>
                            <?php if ((int) $item['width'] > 0): ?>
                                · <?= (int) $item['width'] ?>×<?= (int) $item['height'] ?>
                            <?php endif; ?>
                            · <?= e($item['date']) ?>
                        </div>
                    </figcaption>

                    <div class="media-actions">
                        <button class="link-btn" type="button" data-copy-url="<?= e($item['url']) ?>">复制链接</button>
                        <form class="inline-form" method="post" action="<?= url('/admin/media/delete') ?>"
                              data-confirm="删除这张图片？已引用它的文章里会显示为裂图。">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                            <button class="link-btn is-danger" type="submit">删除</button>
                        </form>
                    </div>
                </figure>
            <?php endforeach; ?>
        </div>

        <?= partial('pager', ['pager' => $pager]) ?>
    <?php endif; ?>
</div>
