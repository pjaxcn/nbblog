<?php
/**
 * 独立页面
 *
 * @var array $page_item
 * @var array $toc
 */
?>
<article class="layout layout-article">
    <div class="layout-main">
        <div class="card article">
            <header class="article-head">
                <h1 class="article-title"><?= e($page_item['title']) ?></h1>
                <?php if (trim((string) ($page_item['seo_description'] ?? '')) !== ''): ?>
                    <p class="muted"><?= e($page_item['seo_description']) ?></p>
                <?php endif; ?>
            </header>

            <div class="prose">
                <?= $page_item['body'] ?>
            </div>
        </div>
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
    </aside>
</article>
