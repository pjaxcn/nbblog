<?php
/**
 * 归档
 *
 * @var array  $groups   年月分组（未指定月份时）
 * @var string $month    当前月份 YYYY-MM
 * @var array  $items    指定月份下的内容
 * @var array|null $pager
 */
?>
<div class="page-head">
    <h1>归档</h1>
    <p class="muted"><?= $month === '' ? '按时间浏览全部内容' : '正在查看 ' . e($month) . ' 的内容' ?></p>
</div>

<div class="layout">
    <div class="layout-main">
        <?php if ($month === ''): ?>
            <?php if ($groups === []): ?>
                <div class="card empty">
                    <h2>暂无归档</h2>
                    <p class="muted">发布内容后，这里会按月份自动汇总。</p>
                </div>
            <?php endif; ?>

            <?php foreach ($groups as $group): ?>
                <section class="card archive-group">
                    <h2 class="archive-year"><?= e($group['year']) ?> 年
                        <span class="muted">共 <?= (int) $group['count'] ?> 篇</span>
                    </h2>
                    <ul class="side-list">
                        <?php foreach ($group['months'] as $mon): ?>
                            <li>
                                <a href="<?= e($mon['url']) ?>"><?= e($mon['label']) ?></a>
                                <span class="muted"><?= (int) $mon['count'] ?> 篇</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="post-list">
                <?php if ($items === []): ?>
                    <div class="card empty"><h2>该月份没有内容</h2></div>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                    <?= partial('card', ['item' => $item]) ?>
                <?php endforeach; ?>
            </div>

            <?= partial('pager', ['pager' => $pager ?? []]) ?>

            <p><a class="btn btn-sm" href="<?= url('/archives') ?>">← 返回全部归档</a></p>
        <?php endif; ?>
    </div>

    <?= partial('sidebar') ?>
</div>
