<?php
/**
 * 列表卡片（文章 / 笔记）
 *
 * @var array $item
 */
use Nb\Model\ContentModel;

$showCover = !in_array(theme_option('show_cover', true), [false, 0, '0', ''], true);
$hasCover  = $showCover && trim((string) ($item['cover'] ?? '')) !== '';
$lines     = max(1, min(4, (int) theme_option('card_excerpt_lines', 2)));

$isPost      = (string) ($item['type'] ?? 'note') === 'post';
$currentId   = (int) (auth_user()['id'] ?? 0);
$enableLike  = !in_array(theme_option('enable_like', true), [false, 0, '0', ''], true);
$canManage   = $currentId > 0
    && ((int) ($item['author_id'] ?? 0) === $currentId || \Nb\Core\Auth::isSuper());

// 笔记正文用 Markdown 渲染，并把 #话题 变成行内链接
$noteHtml = '';

if (!$isPost && trim((string) ($item['content'] ?? '')) !== '') {
    try {
        $markdown = new \Nb\Core\Markdown();
        $noteHtml = ContentModel::linkHashtags($markdown->parse((string) $item['content']));
    } catch (\Throwable) {
        $noteHtml = '';
    }
}
?>
<article class="post-card<?= $hasCover ? ' has-cover' : '' ?><?= $isPost ? '' : ' is-note' ?>">
    <?php if ($hasCover): ?>
        <a class="post-card__cover" href="<?= $isPost ? e($item['url']) : '#' ?>"<?= $isPost ? '' : ' onclick="return false"' ?>>
            <img src="<?= e($item['cover']) ?>" alt="<?= e($item['title']) ?>" loading="lazy">
        </a>
    <?php endif; ?>

    <div class="post-card__body">
        <div class="post-card__meta">
            <span class="chip chip-type"><?= e($item['type_label']) ?></span>
            <?php if (($item['type'] ?? 'post') !== 'note' && ($item['category_name'] ?? '') !== ''): ?>
                <a class="chip" href="<?= url('/category/' . $item['category_slug']) ?>"><?= e($item['category_name']) ?></a>
            <?php endif; ?>
            <time class="muted" datetime="<?= e((string) ($item['published_at'] ?? '')) ?>">
                <?= e($isPost ? (string) $item['date'] : (string) ($item['ago'] ?? $item['date'] ?? '')) ?>
            </time>
            <?php if ((int) ($item['is_top'] ?? 0) === 1): ?>
                <span class="chip chip-top">置顶</span>
            <?php endif; ?>
        </div>

        <?php if ($isPost): ?>
            <h2 class="post-card__title">
                <a href="<?= e($item['url']) ?>"><?= e($item['title']) ?></a>
            </h2>

            <?php if (trim((string) ($item['excerpt'] ?? '')) !== ''): ?>
                <p class="post-card__excerpt" style="-webkit-line-clamp: <?= $lines ?>"><?= e($item['excerpt']) ?></p>
            <?php endif; ?>

            <?php if (!empty($item['topics'])): ?>
                <div class="card-topics">
                    <?php foreach ($item['topics'] as $topic): ?>
                        <a class="chip chip-topic" href="<?= e($topic['url']) ?>"><?= e($topic['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <?php if ($noteHtml !== ''): ?>
                <div class="post-card__note"><?= $noteHtml ?></div>
            <?php else: ?>
                <p class="post-card__excerpt" style="-webkit-line-clamp: <?= $lines ?>"><?= e($item['excerpt']) ?></p>
            <?php endif; ?>
        <?php endif; ?>

        <div class="post-card__foot">
            <div class="card-stats">
                <?php if ($isPost): ?>
                    <span class="card-stat"><?= (int) ($item['views'] ?? 0) ?> 阅读</span>
                    <?php if ((int) ($item['comments'] ?? 0) > 0): ?>
                        <span class="card-stat"><?= (int) $item['comments'] ?> 评论</span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($enableLike): ?>
                    <button class="card-stat card-like<?= !empty($item['liked']) ? ' is-active' : '' ?>" type="button"
                            data-like="<?= (int) $item['id'] ?>" title="点赞">
                        ♡ <span data-like-count><?= (int) ($item['likes'] ?? 0) ?></span>
                    </button>
                <?php endif; ?>

                <?php if ($currentId > 0): ?>
                    <button class="card-stat card-fav<?= !empty($item['favorited']) ? ' is-active' : '' ?>" type="button"
                            data-favorite="<?= (int) $item['id'] ?>" title="收藏">
                        ☆ <span data-fav-label><?= !empty($item['favorited']) ? '已收藏' : '收藏' ?></span>
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($isPost): ?>
                <a class="card-more-link" href="<?= e($item['url']) ?>">阅读原文 →</a>
            <?php else: ?>
                <span class="card-ago muted"><?= e((string) ($item['ago'] ?? '')) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canManage): ?>
        <div class="card-menu">
            <button class="card-menu__toggle" type="button" data-card-menu aria-label="更多操作">⋯</button>

            <div class="card-menu__pop" hidden>
                <?php if ($isPost): ?>
                    <a href="<?= url('/admin/contents/' . (int) $item['id'] . '/edit') ?>" target="_blank" rel="noopener">编辑</a>
                <?php else: ?>
                    <a href="<?= url('/') . '?edit=' . (int) $item['id'] ?>#note-editor">编辑</a>
                <?php endif; ?>
                <button type="button" data-content-delete="<?= (int) $item['id'] ?>">删除</button>
            </div>
        </div>
    <?php endif; ?>
</article>
