<?php
/**
 * 通用设置字段渲染（主题 options / 插件 settings 共用）
 *
 * @var array  $fields      字段定义数组
 * @var array  $values      当前值
 * @var string $namePrefix  表单字段前缀，默认 opt
 */
$namePrefix = $namePrefix ?? 'opt';
$values     = $values ?? [];

foreach ($fields as $field):
    $key   = (string) ($field['key'] ?? '');
    $type  = (string) ($field['type'] ?? 'text');
    $value = array_key_exists($key, $values) ? $values[$key] : ($field['default'] ?? '');
    $id    = 'f-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $key);
    $name  = $namePrefix . '[' . $key . ']';

    // 依赖字段：depends = {key: 其它字段, value: 期望值}，不满足时隐藏
    $depends = is_array($field['depends'] ?? null) ? $field['depends'] : null;
    $dependsKey   = $depends !== null ? (string) ($depends['key'] ?? '') : '';
    $dependsValue = $depends !== null ? (string) ($depends['value'] ?? '') : '';
    $hidden = false;

    if ($dependsKey !== '') {
        $current = array_key_exists($dependsKey, $values) ? $values[$dependsKey] : null;

        if ($current === null) {
            foreach ($fields as $other) {
                if ((string) ($other['key'] ?? '') === $dependsKey) {
                    $current = $other['default'] ?? '';
                    break;
                }
            }
        }

        $hidden = (string) $current !== $dependsValue;
    }
    ?>
    <div class="form-row"<?= $dependsKey !== '' ? ' data-depends-key="' . e($dependsKey) . '" data-depends-value="' . e($dependsValue) . '"' . ($hidden ? ' hidden' : '') : '' ?>>
        <label class="form-label" for="<?= e($id) ?>">
            <?= e((string) ($field['label'] ?? $key)) ?>
            <?php if (!empty($field['hint'])): ?>
                <span class="faint tiny">— <?= e((string) $field['hint']) ?></span>
            <?php endif; ?>
        </label>

        <?php if ($type === 'switch'): ?>
            <input type="hidden" name="<?= e($name) ?>" value="0">
            <label class="checkbox-line">
                <input type="checkbox" id="<?= e($id) ?>" name="<?= e($name) ?>" value="1"
                       <?= (string) $value === '1' ? 'checked' : '' ?>>
                <span><?= (string) $value === '1' ? '启用' : '关闭' ?></span>
            </label>
        <?php elseif ($type === 'order'): ?>
            <?php
            $orderOptions = is_array($field['options'] ?? null) ? $field['options'] : [];
            $currentValue = (string) $value;
            $currentKeys = [];

            if (str_starts_with($currentValue, '[')) {
                $decoded = json_decode($currentValue, true);
                $currentKeys = is_array($decoded) ? $decoded : [];
            } elseif ($currentValue !== '') {
                $currentKeys = array_map('trim', explode(',', $currentValue));
            }

            $ordered = [];

            foreach ($currentKeys as $orderKey) {
                if (!is_string($orderKey) || $orderKey === '' || !array_key_exists($orderKey, $orderOptions) || in_array($orderKey, $ordered, true)) {
                    continue;
                }

                $ordered[] = $orderKey;
            }

            // 未出现过的模块补到末尾，默认勾选
            $missing = array_values(array_diff(array_keys($orderOptions), $ordered));
            ?>
            <div class="order-list" data-order-list>
                <input type="hidden" name="<?= e($name) ?>" value="<?= e(implode(',', array_merge($ordered, $missing))) ?>" data-order-value>
                <?php foreach (array_merge($ordered, $missing) as $orderKey): ?>
                    <div class="order-row" data-order-row>
                        <label class="checkbox-line">
                            <input type="checkbox" value="<?= e((string) $orderKey) ?>" data-order-item
                                   <?= in_array($orderKey, $ordered, true) || $ordered === [] ? 'checked' : '' ?>>
                            <span><?= e((string) ($orderOptions[$orderKey] ?? $orderKey)) ?></span>
                        </label>
                        <span class="order-actions">
                            <button class="order-btn" type="button" data-order-up title="上移">↑</button>
                            <button class="order-btn" type="button" data-order-down title="下移">↓</button>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php elseif ($type === 'number'): ?>
            <input class="input form-control" type="number" id="<?= e($id) ?>" name="<?= e($name) ?>"
                   value="<?= e((string) $value) ?>" style="max-width:160px">
        <?php elseif ($type === 'color'): ?>
            <input class="input" type="color" id="<?= e($id) ?>" name="<?= e($name) ?>"
                   value="<?= e((string) ($value !== '' ? $value : '#3366ff')) ?>" style="width:64px;height:34px;padding:2px">
            <span class="faint tiny"><?= e((string) $value) ?></span>
        <?php elseif ($type === 'select'): ?>
            <select class="select form-control" id="<?= e($id) ?>" name="<?= e($name) ?>" style="max-width:280px">
                <?php foreach ((array) ($field['options'] ?? []) as $optionValue => $optionLabel): ?>
                    <option value="<?= e((string) $optionValue) ?>" <?= (string) $value === (string) $optionValue ? 'selected' : '' ?>>
                        <?= e((string) $optionLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        <?php elseif ($type === 'textarea'): ?>
            <textarea class="textarea form-control" id="<?= e($id) ?>" name="<?= e($name) ?>" rows="3"><?= e((string) $value) ?></textarea>
        <?php else: ?>
            <input class="input form-control" type="text" id="<?= e($id) ?>" name="<?= e($name) ?>"
                   value="<?= e((string) $value) ?>">
        <?php endif; ?>
    </div>
<?php endforeach;
