<?php
/**
 * 设置页 → 程序更新（入口收敛到独立页面）
 *
 * @var string $current
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="panel-card">
    <div class="panel-card__head">
        <h3>程序更新</h3>
        <span class="faint tiny">当前版本 v<?= e((string) ($current ?? '')) ?></span>
    </div>

    <div class="panel-card__body">
        <p class="small muted" style="margin:0 0 14px;line-height:1.9">
            更新升级前会自动备份数据库（可在更新页关闭）。
        </p>

        <a class="btn btn-primary btn-sm" href="<?= url('/admin/update') ?>">
            <?= $icon('i-up') ?>前往程序更新
        </a>
    </div>
</div>
