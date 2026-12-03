<?php
/**
 * 插件设置
 *
 * @var array $meta
 * @var array $config
 * @var bool $enabled
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$settings = is_array($meta['settings'] ?? null) ? $meta['settings'] : [];
?>
<div class="page-head">
    <div>
        <h2>插件设置 · <?= e($meta['name']) ?></h2>
        <p>
            v<?= e($meta['version']) ?> · <?= e($meta['author'] !== '' ? $meta['author'] : '未知作者') ?>
            <?php if (!$enabled): ?>
                · <span class="badge badge-warn">插件未启用，设置会保存但不生效</span>
            <?php endif; ?>
        </p>
    </div>
    <div class="row" style="gap:8px">
        <?php if (($meta['admin_page'] ?? '') !== ''): ?>
            <a class="btn btn-sm btn-primary" href="<?= url((string) $meta['admin_page']) ?>"
               target="_blank" rel="noopener">
                <?= $icon('i-arrow-right') ?>打开「<?= e((string) $meta['name']) ?>」
            </a>
        <?php endif; ?>

        <a class="btn btn-sm btn-ghost" href="<?= url('/admin/plugins') ?>"><?= $icon('i-chevron') ?>返回插件列表</a>
    </div>
</div>

<?php if ($settings === []): ?>
    <div class="panel-card">
        <div class="empty">
            <?= $icon('i-tool') ?>
            <?php if (($meta['admin_page'] ?? '') !== ''): ?>
                请在右上角打开<?= e((string) $meta['name']) ?>
            <?php else: ?>
                该插件没有声明可配置项。
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <form method="post" action="<?= url('/admin/plugins/save') ?>" autocomplete="off" data-autosave>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= e($meta['id']) ?>">

        <div class="panel-card">
            <div class="panel-card__head">
                <h3>可配置项</h3>
                <span class="faint tiny">来自 plugin.json 的 settings</span>
            </div>
            <div class="panel-card__body">
                <?= partial('admin/partials/option-fields', [
                    'fields'     => $settings,
                    'values'     => $config,
                    'namePrefix' => 'opt',
                ]) ?>
            </div>
        </div>

        <div class="autosave-note">
            <span class="autosave-status" data-autosave-status>
                <i class="autosave-dot"></i>修改后自动保存
            </span>
            <span class="faint small">保存后前台刷新即生效</span>
            <noscript>
                <button class="btn btn-primary btn-sm" type="submit">保存设置（未启用 JavaScript）</button>
            </noscript>
        </div>
    </form>
<?php endif; ?>
