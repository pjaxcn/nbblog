<?php
/**
 * 后台程序更新（独立页）
 *
 * @var string     $current
 * @var string     $source
 * @var bool       $isStore
 * @var array      $env
 * @var array|null $result
 * @var array      $history
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$hasUpdate = $result !== null && !empty($result['has_update']);
$checked   = $result !== null && !empty($result['ok']);
$applied   = $result !== null && !empty($result['applied']);
?>
<div class="page-head">
    <div>
        <h2>程序更新</h2>
        <p>
            当前版本 v<?= e($current) ?> · 更新来源
            <?= $isStore ? '应用商城（store.pjax.cn）' : '自定义地址' ?>
        </p>
    </div>

    <form method="post" action="<?= url('/admin/update/check') ?>"
          data-update-check
          data-update-endpoint="<?= e(url('/admin/update/check')) ?>">
        <?= csrf_field() ?>
        <button class="btn btn-sm<?= $hasUpdate ? '' : ' btn-primary' ?>" type="submit" data-update-btn>
            <?= $icon('i-up') ?>检查更新
        </button>
    </form>
</div>

<div data-update-result>
    <?= partial('admin/update/result', ['result' => $result]) ?>
</div>

<div class="split-2">
    <div class="panel-card">
        <div class="panel-card__head">
            <h3>运行环境</h3>
            <span class="faint tiny">只读信息</span>
        </div>

        <div class="panel-card__body">
            <dl class="kv-list">
                <?php foreach ($env as $item): ?>
                    <dt><?= e((string) $item['label']) ?></dt>
                    <dd>
                        <?php if (array_key_exists('ok', $item)): ?>
                            <span class="badge <?= $item['ok'] ? 'badge-ok' : 'badge-danger' ?>"><?= e((string) $item['value']) ?></span>
                        <?php else: ?>
                            <?= e((string) $item['value']) ?>
                        <?php endif; ?>
                    </dd>
                <?php endforeach; ?>
            </dl>

            <p class="tiny faint" style="margin-top:14px;line-height:1.8">
                更新源：<code><?= e($source) ?></code><br>
                程序包覆盖范围 <code>app</code>、<code>install</code>、<code>version.json</code>；
                主题与插件请在「应用商店」单独更新，升级程序不会动它们。
            </p>
        </div>
    </div>

    <div class="panel-card">
        <div class="panel-card__head">
            <h3>升级记录</h3>
        </div>

        <?php if ($history === []): ?>
            <div class="empty"><?= $icon('i-archive') ?>还没有升级记录。</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>版本</th>
                        <th>状态</th>
                        <th>时间</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($history as $row): ?>
                        <tr>
                            <td class="cell-title"><?= e((string) $row['title']) ?></td>
                            <td>
                                <span class="badge <?= ($row['status'] ?? '') === 'done' ? 'badge-ok' : 'badge-danger' ?>">
                                    <?= ($row['status'] ?? '') === 'done' ? '成功' : '失败' ?>
                                </span>
                            </td>
                            <td class="muted tiny"><?= e(format_date((string) $row['create_time'], 'Y-m-d H:i')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
