<?php
/**
 * 仪表盘
 *
 * @var array $stats
 * @var array $recent
 * @var array $info
 * @var array $db
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2>仪表盘</h2>
        <p>欢迎回来，<?= e($info['user']) ?>。这是站点当前运行概览。</p>
    </div>
    <a class="btn btn-primary btn-sm" href="<?= url('/admin/contents/create') ?>">
        <?= $icon('i-pen') ?>写文章
    </a>
</div>

<div class="stat-grid">
    <div class="card stat-card">
        <div class="stat-card__top">
            <span class="stat-card__label">内容总数</span>
            <span class="stat-card__icon"><?= $icon('i-doc') ?></span>
        </div>
        <div class="stat-card__num"><?= (int) $stats['contents'] ?></div>
        <div class="stat-card__foot">已发布 <?= (int) $stats['publish'] ?> · 草稿 <?= (int) $stats['draft'] ?></div>
    </div>

    <div class="card stat-card">
        <div class="stat-card__top">
            <span class="stat-card__label">累计阅读</span>
            <span class="stat-card__icon"><?= $icon('i-up') ?></span>
        </div>
        <div class="stat-card__num"><?= (int) $stats['views'] ?></div>
        <div class="stat-card__foot">仅统计已发布内容</div>
    </div>

    <div class="card stat-card">
        <div class="stat-card__top">
            <span class="stat-card__label">评论</span>
            <span class="stat-card__icon"><?= $icon('i-comment') ?></span>
        </div>
        <div class="stat-card__num"><?= (int) $stats['comments'] ?></div>
        <div class="stat-card__foot">
            <?php if ((int) $stats['pending'] > 0): ?>
                待审核 <a href="<?= url('/admin/comments?status=pending') ?>"><?= (int) $stats['pending'] ?> 条</a>
            <?php else: ?>
                没有待审核评论
            <?php endif; ?>
        </div>
    </div>

    <div class="card stat-card">
        <div class="stat-card__top">
            <span class="stat-card__label">数据库</span>
            <span class="stat-card__icon"><?= $icon('i-archive') ?></span>
        </div>
        <div class="stat-card__num" style="font-size:18px">
            <?php if ($db['ok']): ?>
                <span class="badge badge-ok">已连接</span>
            <?php else: ?>
                <span class="badge badge-danger">连接失败</span>
            <?php endif; ?>
        </div>
        <div class="stat-card__foot">
            <?= e($info['database']) ?> · 前缀 <code><?= e($info['prefix']) ?></code>
            <?php if ($db['ok']): ?> · <?= (int) $db['tables'] ?> 张表<?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$db['ok']): ?>
    <div class="alert alert-error mb-16">数据库连接失败：<?= e($db['error']) ?></div>
<?php endif; ?>

<div class="split-2">
    <div class="panel-card">
        <div class="panel-card__head">
            <h3>最近内容</h3>
            <a class="link-btn" href="<?= url('/admin/contents') ?>">全部内容</a>
        </div>

        <?php if ($recent === []): ?>
            <div class="empty">
                <?= $icon('i-doc') ?>
                还没有内容，<a href="<?= url('/admin/contents/create') ?>">写第一篇</a> 吧。
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>标题</th>
                        <th>类型</th>
                        <th>状态</th>
                        <th>更新时间</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recent as $item): ?>
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <a href="<?= url('/admin/contents/' . $item['id'] . '/edit') ?>"><?= e($item['title']) ?></a>
                                </div>
                                <div class="cell-sub">/<?= e($item['slug']) ?></div>
                            </td>
                            <td class="muted"><?= e($item['type_label']) ?></td>
                            <td>
                                <?php
                                $badge = [
                                    'publish' => 'badge-ok',
                                    'draft'   => 'badge',
                                    'pending' => 'badge-warn',
                                    'private' => 'badge-info',
                                    'trash'   => 'badge-danger',
                                ][$item['status']] ?? 'badge';
                                ?>
                                <span class="badge <?= $badge ?>"><?= e($item['status_label']) ?></span>
                            </td>
                            <td class="muted"><?= e($item['update_date']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel-card">
        <div class="panel-card__head">
            <h3>环境信息</h3>
        </div>
        <div class="panel-card__body">
            <dl class="kv-list">
                <dt>程序版本</dt><dd>v<?= e($info['version']) ?></dd>
                <dt>PHP</dt><dd><?= e($info['php']) ?></dd>
                <dt>当前主题</dt><dd><code><?= e($info['theme']) ?></code></dd>
                <dt>数据库</dt><dd><?= e($db['ok'] ? $db['version'] : '未连接') ?></dd>
                <dt>表前缀</dt><dd><code><?= e($info['prefix']) ?></code></dd>
            </dl>

            <div class="mt-16">
                <a class="btn btn-sm btn-ghost" href="<?= url('/') ?>" target="_blank" rel="noopener">
                    <?= $icon('i-external') ?>访问前台
                </a>
                <a class="btn btn-sm btn-ghost" href="<?= url('/admin/settings') ?>">
                    <?= $icon('i-settings') ?>站点设置
                </a>
            </div>
        </div>
    </div>
</div>
