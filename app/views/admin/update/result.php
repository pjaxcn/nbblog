<?php
/**
 * 程序更新：检查结果区块
 *
 * 首次渲染（整页）和 AJAX 局部刷新共用这一份模板
 *
 * @var array|null $result
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

if ($result === null) {
    echo '<div class="alert alert-warn mb-16" data-update-empty>'
        . '还没检查过，点右上角「检查更新」看看有没有新版本。</div>';

    return;
}

$hasUpdate = !empty($result['has_update']);
$checked   = !empty($result['ok']);
$applied   = !empty($result['applied']);
$message   = (string) ($result['message'] ?? '');
?>
<?php if ($applied): ?>
    <div class="panel-card">
        <div class="panel-card__head">
            <h3>升级结果</h3>
            <span class="badge <?= $result['ok'] ? 'badge-ok' : 'badge-danger' ?>"><?= $result['ok'] ? '成功' : '失败' ?></span>
        </div>
        <div class="panel-card__body">
            <ol class="small muted" style="margin:0;padding-left:20px;line-height:1.9">
                <?php foreach ((array) ($result['log'] ?? []) as $line): ?>
                    <li><?= e((string) $line) ?></li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
<?php elseif ($checked && !$hasUpdate): ?>
    <div class="alert alert-ok mb-16">
        已是最新版本（v<?= e((string) $result['current']) ?>）<?= !empty($result['released']) ? ' · ' . e((string) $result['released']) : '' ?>
    </div>
<?php elseif ($hasUpdate): ?>
    <div class="panel-card">
        <div class="panel-card__head">
            <h3>发现新版本 v<?= e((string) $result['latest']) ?></h3>
            <span class="badge badge-warn">当前 v<?= e((string) $result['current']) ?></span>
        </div>

        <div class="panel-card__body">
            <dl class="kv-list">
                <dt>发布日期</dt><dd><?= e((string) ($result['released'] ?? '—')) ?></dd>
                <?php if (!empty($result['min_version'])): ?>
                    <dt>最低版本</dt><dd><?= e((string) $result['min_version']) ?></dd>
                <?php endif; ?>
                <?php if (!empty($result['size'])): ?>
                    <dt>安装包</dt><dd><?= e(size_text((int) $result['size'])) ?></dd>
                <?php endif; ?>
            </dl>

            <?php if (!empty($result['notes'])): ?>
                <h4 class="side-title" style="margin-top:18px">更新说明</h4>
                <ul class="small muted" style="margin:0;padding-left:18px;line-height:1.9">
                    <?php foreach ((array) $result['notes'] as $note): ?>
                        <li><?= e((string) $note) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <div class="row mt-16" style="align-items:center;gap:12px;flex-wrap:wrap">
                <?php if (!empty($result['blocked'])): ?>
                    <span class="badge badge-danger">当前版本过低，请手动下载覆盖安装</span>
                <?php else: ?>
                    <form method="post" action="<?= url('/admin/update/apply') ?>"
                          data-update-apply
                          data-update-endpoint="<?= e(url('/admin/update/apply')) ?>"
                          data-update-to="<?= e((string) $result['latest']) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="backup_db" value="1" data-backup-flag>
                        <button class="btn btn-primary" type="submit" data-update-apply-btn>
                            <?= $icon('i-arrow-right') ?>立即升级
                        </button>
                    </form>

                    <label class="check-line tiny muted" style="display:inline-flex;align-items:center;gap:6px">
                        <input type="checkbox" checked onchange="document.querySelectorAll('[data-backup-flag]').forEach(function(i){i.value = this.checked ? '1' : '0'}, this)">
                        升级前备份数据库（建议勾选）
                    </label>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-error mb-16">
        <?= e($message !== '' ? $message : '检查更新失败，请稍后重试') ?>
    </div>
<?php endif; ?>
