<?php
/**
 * 时间线卡片（旧站 note-card 风格）
 *
 * @var array $item
 */
use Nb\Core\Str;

$showAvatar = !in_array(theme_option('show_avatar', true), [false, 0, '0', ''], true);
$showStats  = !in_array(theme_option('show_stats', true), [false, 0, '0', ''], true);
$enableLike = !in_array(theme_option('enable_like', true), [false, 0, '0', ''], true);

$currentId = (int) (auth_user()['id'] ?? 0);
// 作者本人或超管：文章编辑跳后台，笔记编辑回前台发布框
$canManage = $currentId > 0
    && ((int) ($item['author_id'] ?? 0) === $currentId || \Nb\Core\Auth::isSuper());

$author  = (string) ($item['author_name'] ?? '');
$initial = $author !== '' ? mb_substr($author, 0, 1) : 'N';
$isPost  = ($item['type'] ?? 'note') === 'post';
$cover   = trim((string) ($item['cover'] ?? ''));
?>
<article class="card note-card">
    <div class="note-head">
        <?php if ($showAvatar): ?>
            <div class="avatar"><?= e($initial) ?></div>
        <?php endif; ?>

        <div class="grow">
            <div class="note-head__name">
                <?= e($author !== '' ? $author : ($site['site.name'] ?? 'nbblog')) ?>
                <span class="tag <?= $isPost ? 'tag-grey' : '' ?>" style="margin-left:6px"><?= $isPost ? '文章' : '笔记' ?></span>
                <?php if ((int) ($item['is_top'] ?? 0) === 1): ?>
                    <span class="tag" style="margin-left:6px">置顶</span>
                <?php endif; ?>
            </div>
            <div class="note-head__sub">
                <?php if ($isPost): ?>
                    <?= e((string) ($item['date'] ?? '')) ?>
                    <?php if (($item['category_name'] ?? '') !== ''): ?>
                        · <a href="<?= url('/category/' . $item['category_slug']) ?>" style="color:inherit"><?= e($item['category_name']) ?></a>
                    <?php endif; ?>
                <?php else: ?>
                    <?= e((string) ($item['ago'] ?? $item['date'] ?? '')) ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($canManage): ?>
            <div class="note-menu" data-menu>
                <button class="note-more" type="button" data-menu-toggle aria-label="更多操作" title="更多操作">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-more"></use></svg>
                </button>

                <div class="note-menu__pop" data-menu-pop hidden>
                    <?php if ($isPost): ?>
                        <a class="note-menu__item" href="<?= url('/admin/contents/' . (int) $item['id'] . '/edit') ?>"
                           target="_blank" rel="noopener">编辑</a>
                    <?php else: ?>
                        <a class="note-menu__item" href="<?= url('/') . '?edit=' . (int) $item['id'] ?>#note-editor">编辑</a>
                    <?php endif; ?>

                    <button class="note-menu__item is-danger" type="button"
                            data-content-delete="<?= (int) $item['id'] ?>">删除</button>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($isPost): ?>
        <div class="article-card mt-12">
            <div class="grow">
                <a class="article-card__title" href="<?= e($item['url']) ?>"><?= e($item['title']) ?></a>
                <?php if (trim((string) ($item['excerpt'] ?? '')) !== ''): ?>
                    <p class="article-card__desc"><?= e($item['excerpt']) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($cover !== ''): ?>
                <a href="<?= e($item['url']) ?>" class="article-card__cover"
                   style="background:url('<?= e($cover) ?>') center/cover no-repeat"></a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php
        // 笔记正文按 Markdown 渲染，卡片里限制行高
        $noteHtml = '';

        if (trim((string) ($item['content'] ?? '')) !== '') {
            try {
                $noteMarkdown = new \Nb\Core\Markdown();
                $noteHtml     = $noteMarkdown->parse((string) $item['content']);
                // 正文里的 #话题 变成行内话题链接（与旧站一致）
                $noteHtml = \Nb\Model\ContentModel::linkHashtags($noteHtml);
            } catch (\Throwable) {
                $noteHtml = '';
            }
        }
        ?>
        <div class="note-body mt-12">
            <?php /* 笔记没有详情页，正文直接展示 */ ?>
            <div style="color:inherit">
                <?php if ($noteHtml !== ''): ?>
                    <div class="note-body__excerpt"><?= $noteHtml ?></div>
                <?php else: ?>
                    <p style="margin:0"><?= e(Str::limit((string) ($item['excerpt'] ?? $item['title']), 160)) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($cover !== ''): ?>
                <div class="note-media cols-1 mt-12">
                    <img src="<?= e($cover) ?>" alt="<?= e($item['title']) ?>" loading="lazy">
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php /* 文章用话题胶囊；笔记的话题已在正文里以行内链接呈现 */ ?>
    <?php if ($isPost && !empty($item['topics'])): ?>
        <div class="note-topics">
            <?php foreach ($item['topics'] as $topic): ?>
                <a class="topic-chip" href="<?= e($topic['url']) ?>"><?= e($topic['name']) ?></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php /* 笔记卡片不显示底部统计与「查看详情」 */ ?>
    <?php if ($isPost): ?>
    <div class="note-foot">
        <?php if ($showStats): ?>
            <div class="note-stats">
                <a class="note-stat" href="<?= e($item['url']) ?>">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-eye"></use></svg><?= (int) ($item['views'] ?? 0) ?>
                </a>
                <a class="note-stat" href="<?= e($item['url']) ?>#comments">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-comment"></use></svg><?= (int) ($item['comments'] ?? 0) ?>
                </a>

                <?php if ($enableLike): ?>
                    <button class="note-stat<?= !empty($item['liked']) ? ' is-active' : '' ?>" type="button"
                            data-like="<?= (int) $item['id'] ?>" title="点赞">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-heart"></use></svg><span data-like-count><?= (int) ($item['likes'] ?? 0) ?></span>
                    </button>
                <?php endif; ?>

                <?php if ($currentId > 0): ?>
                    <button class="note-stat<?= !empty($item['favorited']) ? ' is-active' : '' ?>" type="button"
                            data-favorite="<?= (int) $item['id'] ?>" title="收藏">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-star"></use></svg>
                    </button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <span></span>
        <?php endif; ?>

        <a class="read-more small" href="<?= e($item['url']) ?>">
            阅读原文
            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-chevron"></use></svg>
        </a>
    </div>
    <?php else: ?>
        <div class="note-foot note-foot--mini">
            <div class="note-stats">
                <?php if ($enableLike): ?>
                    <button class="note-stat<?= !empty($item['liked']) ? ' is-active' : '' ?>" type="button"
                            data-like="<?= (int) $item['id'] ?>" title="点赞">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-heart"></use></svg><span data-like-count><?= (int) ($item['likes'] ?? 0) ?></span>
                    </button>
                <?php endif; ?>

                <?php if ($currentId > 0): ?>
                    <button class="note-stat<?= !empty($item['favorited']) ? ' is-active' : '' ?>" type="button"
                            data-favorite="<?= (int) $item['id'] ?>" title="收藏">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-star"></use></svg>
                    </button>
                <?php endif; ?>
            </div>

            <span class="note-ago"><?= e((string) ($item['ago'] ?? '')) ?></span>
        </div>
    <?php endif; ?>
</article>
