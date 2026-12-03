<?php
/**
 * 主题设置（由 theme.json 的 options 自动生成）
 *
 * @var array $meta
 * @var array $config
 * @var bool $active
 */
$options = is_array($meta['options'] ?? null) ? $meta['options'] : [];

$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2>主题设置 · <?= e($meta['name']) ?></h2>
        <p>
            v<?= e($meta['version']) ?> · <?= e($meta['author'] !== '' ? $meta['author'] : '未知作者') ?>
            <?php if (!$active): ?>
                · <span class="badge badge-warn">当前未启用，设置会保存但不影响前台</span>
            <?php endif; ?>
        </p>
    </div>
    <a class="btn btn-sm btn-ghost" href="<?= url('/admin/themes') ?>"><?= $icon('i-chevron') ?>返回主题列表</a>
</div>

<?php if ($options === []): ?>
    <div class="panel-card">
        <div class="empty"><?= $icon('i-palette') ?>该主题没有声明可配置项。</div>
    </div>
<?php else: ?>
    <form method="post" action="<?= url('/admin/themes/save') ?>" autocomplete="off" data-autosave>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= e($meta['id']) ?>">

        <div class="panel-card">
            <div class="panel-card__head">
                <h3>可配置项</h3>
                <span class="faint tiny">来自 theme.json 的 options</span>
            </div>
            <div class="panel-card__body">
                <?= partial('admin/partials/option-fields', [
                    'fields'     => $options,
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
