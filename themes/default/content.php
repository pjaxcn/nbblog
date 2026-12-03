<?php
/**
 * 内容详情
 *
 * @var array $item
 * @var array|null $prev
 * @var array|null $next
 * @var array $related
 * @var array $site
 */
$toc = $item['toc'] ?? [];
?>
<article class="layout layout-article">
    <div class="layout-main">
        <div class="card article">
            <header class="article-head">
                <div class="post-card__meta">
                    <span class="chip chip-type"><?= e($item['type_label']) ?></span>
                    <?php if (($item['type'] ?? 'post') !== 'note' && ($item['category_name'] ?? '') !== ''): ?>
                        <a class="chip" href="<?= url('/category/' . $item['category_slug']) ?>"><?= e($item['category_name']) ?></a>
                    <?php endif; ?>
                    <time class="muted" datetime="<?= e((string) ($item['published_at'] ?? '')) ?>"><?= e((string) $item['date']) ?></time>
                </div>

                <h1 class="article-title"><?= e($item['title']) ?></h1>

                <div class="article-meta muted">
                    <span><?= (int) $item['reading_time'] ?> 分钟阅读</span>
                    <span><?= (int) $item['views'] ?> 阅读</span>
                    <?php if ((int) ($item['comments'] ?? 0) > 0): ?>
                        <span><?= (int) $item['comments'] ?> 评论</span>
                    <?php endif; ?>
                    <?php if (($item['author_name'] ?? '') !== ''): ?>
                        <span><?= e($item['author_name']) ?></span>
                    <?php endif; ?>
                </div>

                <?php if (trim((string) ($item['cover'] ?? '')) !== ''): ?>
                    <img class="article-cover" src="<?= e($item['cover']) ?>" alt="<?= e($item['title']) ?>">
                <?php endif; ?>
            </header>

            <div class="prose">
                <?= $item['body'] ?>
            </div>

            <?php if (!empty($item['topics'])): ?>
                <div class="card-topics">
                    <?php foreach ($item['topics'] as $topic): ?>
                        <a class="chip chip-topic" href="<?= e($topic['url']) ?>"><?= e($topic['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php
            $currentId  = (int) (auth_user()['id'] ?? 0);
            $enableLike = !in_array(theme_option('enable_like', true), [false, 0, '0', ''], true);
            ?>

            <div class="article-actions">
                <?php if ($enableLike): ?>
                    <button class="action-btn<?= !empty($item['liked']) ? ' is-active' : '' ?>" type="button"
                            data-like="<?= (int) $item['id'] ?>">
                        ♡ <span data-like-label><?= !empty($item['liked']) ? '已赞' : '点赞' ?></span>
                        <span class="action-btn__count" data-like-count><?= (int) ($item['likes'] ?? 0) ?></span>
                    </button>
                <?php endif; ?>

                <?php if ($currentId > 0): ?>
                    <button class="action-btn<?= !empty($item['favorited']) ? ' is-active' : '' ?>" type="button"
                            data-favorite="<?= (int) $item['id'] ?>">
                        ☆ <span data-fav-label><?= !empty($item['favorited']) ? '已收藏' : '收藏' ?></span>
                    </button>
                <?php endif; ?>

                <a class="action-btn" href="#comments">
                    💬 评论 <span class="action-btn__count"><?= (int) ($item['comments'] ?? 0) ?></span>
                </a>

                <a class="action-btn action-btn--right" href="#comments">写下评论 →</a>
            </div>

            <footer class="article-foot">
                <div class="article-nav">
                    <?php if ($prev !== null): ?>
                        <a class="article-nav__item" href="<?= e($prev['url']) ?>">
                            <span class="muted">上一篇</span>
                            <strong><?= e($prev['title']) ?></strong>
                        </a>
                    <?php endif; ?>
                    <?php if ($next !== null): ?>
                        <a class="article-nav__item article-nav__item--next" href="<?= e($next['url']) ?>">
                            <span class="muted">下一篇</span>
                            <strong><?= e($next['title']) ?></strong>
                        </a>
                    <?php endif; ?>
                </div>
            </footer>
        </div>

        <?php if ($related !== []): ?>
            <div class="card related">
                <h3>相关阅读</h3>
                <ul class="related-list">
                    <?php foreach ($related as $rel): ?>
                        <li>
                            <a href="<?= e($rel['url']) ?>"><?= e($rel['title']) ?></a>
                            <span class="muted"><?= e((string) $rel['date']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?= partial('comments', ['item' => $item, 'comments' => $comments ?? []]) ?>
    </div>

    <aside class="layout-side">
        <?php if ($toc !== []): ?>
            <nav class="card toc" aria-label="目录">
                <h3>目录</h3>
                <ul>
                    <?php foreach ($toc as $heading): ?>
                        <li class="toc__item toc__item--h<?= (int) $heading['level'] ?>">
                            <a href="#<?= e($heading['id']) ?>"><?= e($heading['text']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        <?php endif; ?>

        <div class="card side-block">
            <h3>分享</h3>
            <div class="share-list">
                <a class="btn btn-sm" href="<?= e($item['url']) ?>" data-copy-link>复制链接</a>
                <a class="btn btn-sm" target="_blank" rel="noopener"
                   href="https://service.weibo.com/share/share.php?url=<?= urlencode(url($item['url'])) ?>&title=<?= urlencode($item['title']) ?>">微博</a>
            </div>
        </div>
    </aside>
</article>
