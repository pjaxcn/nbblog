<?php
/**
 * 后台站点设置（Tab 分组）
 *
 * @var array $groups
 * @var array $values
 * @var array $info
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$groupKeys = array_keys($groups);
$firstKey  = (string) ($groupKeys[0] ?? '');

// 数据备份 / 程序更新 也放在这里
$extraTabs = [
    'backup' => '数据备份',
    'update' => '程序更新',
];
?>
<div class="page-head">
    <div>
        <h2>站点设置</h2>
        <p>按分类切换，修改后点底部「保存设置」立即生效</p>
    </div>
    <span class="badge">v<?= e($info['version']) ?> · PHP <?= e($info['php']) ?></span>
</div>

<div class="pill-tabs settings-tabs" data-settings-tabs>
    <?php foreach ($groups as $groupKey => $group): ?>
        <button class="pill-tab<?= $groupKey === $firstKey ? ' active' : '' ?>" type="button"
                data-settings-tab="<?= e((string) $groupKey) ?>">
            <?= e($group['title']) ?>
        </button>
    <?php endforeach; ?>

    <?php foreach ($extraTabs as $tabKey => $tabLabel): ?>
        <button class="pill-tab" type="button" data-settings-tab="<?= e($tabKey) ?>">
            <?= e($tabLabel) ?>
        </button>
    <?php endforeach; ?>
</div>

<form method="post" action="<?= url('/admin/settings') ?>" autocomplete="off" data-autosave>
    <?= csrf_field() ?>

    <?php foreach ($groups as $groupKey => $group): ?>
        <section class="settings-panel" data-settings-panel="<?= e((string) $groupKey) ?>"
                 <?= $groupKey === $firstKey ? '' : 'hidden' ?>>
            <div class="panel-card">
                <div class="panel-card__head">
                    <h3><?= e($group['title']) ?></h3>
                    <span class="faint tiny"><?= e($group['description']) ?></span>
                </div>

                <div class="panel-card__body">
                    <?php foreach ($group['items'] as $key => $def): ?>
                        <?php
                        $value = array_key_exists($key, $values)
                            ? (string) $values[$key]
                            : (string) ($def['default'] ?? '');
                        $id = 's-' . str_replace('.', '-', $key);
                        ?>
                        <div class="form-row">
                            <label class="form-label" for="<?= e($id) ?>">
                                <?= e($def['label']) ?>
                                <?php if (!empty($def['hint'])): ?>
                                    <span class="faint tiny">— <?= e($def['hint']) ?></span>
                                <?php endif; ?>
                            </label>

                            <?php if ($def['type'] === 'switch'): ?>
                                <input type="hidden" name="s[<?= e($key) ?>]" value="0">
                                <label class="checkbox-line">
                                    <input type="checkbox" id="<?= e($id) ?>" name="s[<?= e($key) ?>]" value="1"
                                           <?= $value === '1' ? 'checked' : '' ?>>
                                    <span><?= $value === '1' ? '启用' : '关闭' ?></span>
                                </label>
                            <?php elseif ($def['type'] === 'textarea'): ?>
                                <textarea class="textarea form-control" id="<?= e($id) ?>" name="s[<?= e($key) ?>]" rows="3"><?= e($value) ?></textarea>
                            <?php elseif ($def['type'] === 'select'): ?>
                                <select class="select form-control" id="<?= e($id) ?>" name="s[<?= e($key) ?>]" style="max-width:320px">
                                    <?php foreach ($def['options'] as $optionValue => $optionLabel): ?>
                                        <option value="<?= e((string) $optionValue) ?>" <?= $value === (string) $optionValue ? 'selected' : '' ?>>
                                            <?= e($optionLabel) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php elseif ($def['type'] === 'number'): ?>
                                <input class="input form-control" type="number" min="0" id="<?= e($id) ?>"
                                       name="s[<?= e($key) ?>]" value="<?= e($value) ?>" style="max-width:160px">
                            <?php elseif ($def['type'] === 'checks'): ?>
                                <?php
                                $checkOptions = is_array($def['options'] ?? null) ? $def['options'] : [];
                                $picked       = $value === '' ? [] : array_map('trim', explode(',', $value));
                                ?>
                                <div class="checks-row">
                                    <input type="hidden" name="s[<?= e($key) ?>][]" value="">
                                    <?php foreach ($checkOptions as $optKey => $optLabel): ?>
                                        <label class="checkbox-line">
                                            <input type="checkbox" name="s[<?= e($key) ?>][]" value="<?= e((string) $optKey) ?>"
                                                   <?= in_array((string) $optKey, $picked, true) ? 'checked' : '' ?>>
                                            <span><?= e((string) $optLabel) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <?php if (!empty($def['hint'])): ?>
                                    <p class="form-hint"><?= e($def['hint']) ?></p>
                                <?php endif; ?>
                            <?php elseif ($def['type'] === 'password'): ?>
                                <input class="input form-control" type="password" id="<?= e($id) ?>"
                                       name="s[<?= e($key) ?>]" value="<?= e($value) ?>" autocomplete="new-password" style="max-width:360px">
                            <?php elseif ($key === 'site.domain'): ?>
                                <div class="input-with-btn">
                                    <input class="input form-control" type="text" id="<?= e($id) ?>"
                                           name="s[<?= e($key) ?>]" value="<?= e($value) ?>"
                                           placeholder="<?= e((string) ($autoDomain ?? '')) ?>" data-domain-input>
                                    <button class="btn btn-sm" type="button" data-domain-auto>自动识别</button>
                                </div>
                            <?php else: ?>
                                <input class="input form-control" type="text" id="<?= e($id) ?>"
                                       name="s[<?= e($key) ?>]" value="<?= e($value) ?>">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <?php if ($groupKey === 'mail'): ?>
                        <div class="mail-test">
                            <button class="btn btn-sm btn-ghost" type="button" data-test-mail>
                                <?= $icon('i-mail') ?>发送测试邮件
                            </button>
                            <span class="faint small" data-test-mail-result>先保存配置，再点这里验证能否发信</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endforeach; ?>

    <div class="settings-savebar">
        <span class="autosave-status" data-autosave-status>
            <i class="autosave-dot"></i>修改后自动保存
        </span>
        <span class="faint small">
            数据库：<?= e($info['database']) ?> · v<?= e($info['version']) ?> · PHP <?= e($info['php']) ?>
        </span>
        <noscript>
            <button class="btn btn-primary btn-sm" type="submit">保存设置（未启用 JavaScript）</button>
        </noscript>
    </div>
</form>

<?php foreach ($extraTabs as $tabKey => $tabLabel): ?>
    <section class="settings-panel" data-settings-panel="<?= e($tabKey) ?>" hidden>
        <?php if ($tabKey === 'backup'): ?>
            <?= partial('admin/setting/partials/backup', [
                'items' => $backupItems ?? [],
                'pager' => $backupPager ?? ['total' => 0, 'page' => 1, 'per_page' => 10, 'pages' => 0],
            ]) ?>
        <?php else: ?>
            <?= partial('admin/setting/partials/update', [
                'current' => $updateCurrent ?? \NB_VERSION,
            ]) ?>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
