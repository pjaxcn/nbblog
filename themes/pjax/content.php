<?php
/**
 * 内容详情（文章）
 *
 * @var array      $item
 * @var array|null $prev
 * @var array|null $next
 * @var array      $related
 * @var array      $comments
 * @var int        $comment_count
 * @var string     $page_kind
 */
$toc        = $item['toc'] ?? [];
$isPost     = ($item['type'] ?? 'note') === 'post';
$currentId  = (int) (auth_user()['id'] ?? 0);
$enableLike = !in_array(theme_option('enable_like', true), [false, 0, '0', ''], true);
$commentsOn = (string) setting('comment.enabled', '1') === '1';
$count      = (int) ($comment_count ?? $item['comments'] ?? 0);
?>
<article class="card">
    <header class="post-head">
        <div class="flex gap-8" style="flex-wrap:wrap">
            <span class="tag"><?= e((string) ($item['type_label'] ?? '文章')) ?></span>
            <?php if (($item['type'] ?? 'post') !== 'note' && ($item['category_name'] ?? '') !== ''): ?>
                <a class="tag tag-grey" href="<?= url('/category/' . $item['category_slug']) ?>"><?= e($item['category_name']) ?></a>
            <?php endif; ?>
            <?php if (!empty($item['is_top'])): ?>
                <span class="tag">置顶</span>
            <?php endif; ?>
        </div>

        <h1 class="post-title mt-12"><?= e($item['title']) ?></h1>

        <div class="post-meta">
            <span class="flex gap-6">
                <span class="avatar" style="width:22px;height:22px;font-size:10px">
                    <?= e($item['author_initial'] ?? mb_substr((string) ($item['author_name'] ?? 'N'), 0, 1)) ?>
                </span>
                <?= e((string) ($item['author_name'] ?? '')) ?>
            </span>
            <span class="flex gap-6">
                <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-clock"></use></svg><?= e((string) ($item['date'] ?? '')) ?>
            </span>
            <span class="flex gap-6">
                <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-eye"></use></svg><?= (int) ($item['views'] ?? 0) ?> 次浏览
            </span>
            <span class="flex gap-6">
                <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-comment"></use></svg><?= $count ?> 条评论
            </span>
        </div>
    </header>

    <?php if ($toc !== []): ?>
        <nav class="toc card" style="padding:12px 18px;margin:18px 28px;box-shadow:none;background:var(--surface-2)">
            <h3 style="font-size:13px;color:var(--muted);margin:0 0 8px">目录</h3>
            <ul style="list-style:none;margin:0;padding:0;font-size:13px;line-height:1.9">
                <?php foreach ($toc as $node): ?>
                    <li style="padding-left:<?= (int) $node['level'] === 3 ? '14px' : '0' ?>">
                        <a href="#<?= e($node['id']) ?>" style="color:var(--muted)"><?= e($node['text']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>

    <div class="prose">
        <?= $item['body'] ?>
    </div>

    <?php if (!empty($item['topics'])): ?>
        <div style="padding:0 28px 22px">
            <div class="flex gap-8" style="flex-wrap:wrap">
                <?php foreach ($item['topics'] as $topic): ?>
                    <a class="chip chip--inline" href="<?= e($topic['url']) ?>"><?= e($topic['name']) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="divider"></div>

    <div class="between" style="padding:14px 28px">
        <div class="action-bar">
            <?php if ($enableLike): ?>
                <button class="action-btn<?= !empty($item['liked']) ? ' is-active' : '' ?>" type="button"
                        data-like="<?= (int) $item['id'] ?>" title="点赞">
                    <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-heart"></use></svg>
                    <span data-label><?= !empty($item['liked']) ? '已赞' : '点赞' ?></span>
                    <span class="action-btn__count" data-like-count><?= (int) ($item['likes'] ?? 0) ?></span>
                </button>
            <?php endif; ?>

            <?php if ($currentId > 0): ?>
                <button class="action-btn<?= !empty($item['favorited']) ? ' is-active' : '' ?>" type="button"
                        data-favorite="<?= (int) $item['id'] ?>" title="收藏">
                    <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-star"></use></svg>
                    <span data-fav-label><?= !empty($item['favorited']) ? '已收藏' : '收藏' ?></span>
                </button>
            <?php endif; ?>

            <a class="action-btn" href="#comments" title="评论">
                <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-comment"></use></svg>
                <span>评论</span>
                <span class="action-btn__count"><?= $count ?></span>
            </a>
        </div>

        <?php if ($commentsOn): ?>
            <a class="read-more small" href="#comments">
                写下评论
                <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-chevron"></use></svg>
            </a>
        <?php endif; ?>
    </div>

    <?php if ($prev !== null || $next !== null): ?>
        <div class="divider"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;padding:18px 28px">
            <?php if ($prev !== null): ?>
                <a class="card panel" href="<?= e($prev['url']) ?>" style="box-shadow:none;background:var(--surface-2);color:inherit">
                    <div class="tiny faint">上一篇</div>
                    <div class="small bold mt-8"><?= e($prev['title']) ?></div>
                </a>
            <?php else: ?>
                <span></span>
            <?php endif; ?>

            <?php if ($next !== null): ?>
                <a class="card panel" href="<?= e($next['url']) ?>" style="box-shadow:none;background:var(--surface-2);color:inherit">
                    <div class="tiny faint">下一篇</div>
                    <div class="small bold mt-8"><?= e($next['title']) ?></div>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="divider"></div>

    <?= partial('comments', ['item' => $item, 'comments' => $comments ?? [], 'comment_count' => $count]) ?>
</article>

<?php if ($related !== []): ?>
    <div class="card" style="padding:16px 20px">
        <h3 style="font-size:13px;color:var(--muted);margin:0 0 10px">相关阅读</h3>
        <ul style="list-style:none;margin:0;padding:0">
            <?php foreach ($related as $rel): ?>
                <li style="display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px dashed var(--line);font-size:14px">
                    <a href="<?= e($rel['url']) ?>" style="color:var(--text-2)"><?= e($rel['title']) ?></a>
                    <span class="muted small"><?= e((string) $rel['date']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
