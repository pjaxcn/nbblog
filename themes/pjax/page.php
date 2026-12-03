<?php
/**
 * 独立页面
 *
 * @var array $page_item
 * @var array $toc
 */
$toc = $toc ?? [];
?>
<article class="card note-card" style="padding:24px 26px">
    <header>
        <h1 style="font-size:24px;line-height:1.4;margin:0 0 8px"><?= e($page_item['title']) ?></h1>
        <?php if (trim((string) ($page_item['seo_description'] ?? '')) !== ''): ?>
            <p class="small muted" style="margin:0"><?= e($page_item['seo_description']) ?></p>
        <?php endif; ?>
    </header>

    <?php if ($toc !== []): ?>
        <nav class="toc card" style="padding:12px 16px;margin:18px 0;box-shadow:none;background:var(--surface-2)">
            <h3 style="font-size:13px;color:var(--muted);margin:0 0 8px">目录</h3>
            <ul style="list-style:none;margin:0;padding:0;font-size:13px;line-height:1.9">
                <?php foreach ($toc as $node): ?>
                    <li>
                        <a href="#<?= e($node['id']) ?>" style="color:var(--muted)"><?= e($node['text']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>

    <div class="prose mt-16">
        <?= $page_item['body'] ?>
    </div>
</article>
