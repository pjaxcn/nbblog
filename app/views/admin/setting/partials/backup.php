<?php
/**
 * 设置页 → 数据备份
 *
 * @var array $items
 * @var array $pager
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="panel-card">
    <div class="panel-card__head">
        <h3>数据备份</h3>
        <span class="faint tiny">
            数据库 <?= e((string) env('DB_NAME', 'nbblog')) ?> · 备份目录 storage/backups · 共 <?= (int) ($pager['total'] ?? count($items)) ?> 个
        </span>
        <div class="row" style="gap:8px">
            <a class="btn btn-sm btn-ghost" href="#backup-import"><?= $icon('i-up') ?>导入数据库</a>
            <form method="post" action="<?= url('/admin/backups/create-full') ?>"
                  data-confirm="打包当前数据库与 uploads 图片为 .zip？上传文件较多时会占用较长时间。">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-ghost" type="submit"><?= $icon('i-archive') ?>完整备份（含图片）</button>
            </form>
            <form method="post" action="<?= url('/admin/backups/create') ?>"
                  data-confirm="立即导出当前数据库？数据量大时会占用几秒钟。">
                <?= csrf_field() ?>
                <button class="btn btn-primary btn-sm" type="submit"><?= $icon('i-download') ?>备份数据库（本地）</button>
            </form>
        </div>
    </div>
</div>

<div class="panel-card">
    <div class="panel-card__head">
        <h3>备份历史</h3>
        <span class="faint tiny">共 <?= (int) ($pager['total'] ?? count($items)) ?> 个</span>
    </div>

    <?php if ($items === []): ?>
        <div class="empty"><?= $icon('i-archive') ?>还没有备份，点击右上角「备份数据库」。</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>文件名</th>
                    <th>类型</th>
                    <th>大小</th>
                    <th>时间</th>
                    <th class="actions">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><div class="cell-title"><?= e((string) $item['filename']) ?></div></td>
                        <td><span class="badge"><?= e((string) ($item['type_label'] ?? '数据库')) ?></span></td>
                        <td class="muted"><?= e((string) $item['size_text']) ?></td>
                        <td class="muted"><?= e((string) $item['create_time']) ?></td>
                        <td class="actions">
                            <div class="row-actions">
                                <?php if ($item['exists']): ?>
                                    <a class="link-btn" href="<?= url('/admin/backups/' . $item['id'] . '/download') ?>">下载</a>
                                    <form class="inline-form" method="post" action="<?= url('/admin/backups/restore') ?>"
                                          data-confirm="用「<?= e((string) $item['filename']) ?>」覆盖当前数据库？&#10;&#10;系统会先自动备份当前数据，恢复完成后需要重新登录。">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button class="link-btn" type="submit">恢复</button>
                                    </form>
                                <?php else: ?>
                                    <span class="badge badge-danger">文件缺失</span>
                                <?php endif; ?>

                                <form class="inline-form" method="post" action="<?= url('/admin/backups/delete') ?>"
                                      data-confirm="删除备份「<?= e((string) $item['filename']) ?>」？文件也会一并删除。">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                    <button class="link-btn is-danger" type="submit">删除</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= partial('pager', ['pager' => $pager]) ?>
    <?php endif; ?>
</div>

<div class="panel-card" id="backup-import">
    <div class="panel-card__head">
        <h3>导入备份</h3>
        <span class="faint tiny">用其他环境导出的 .sql 覆盖当前数据库</span>
    </div>
    <div class="panel-card__body">
        <form method="post" action="<?= url('/admin/backups/import') ?>" enctype="multipart/form-data"
              data-confirm="导入会覆盖当前数据库全部内容（导入前会自动备份一次），完成后需要重新登录。确定继续吗？">
            <?= csrf_field() ?>

            <label class="file-picker" data-drop-zone>
                <input class="file-input" type="file" name="sql" accept=".sql,.zip" required data-drop-input>
                <?= $icon('i-archive') ?>
                <span class="file-picker__label" data-drop-label>点击选择备份文件，或拖拽到这里</span>
                <em class="file-picker__hint">支持 .sql 数据库备份与 .zip 完整备份（本系统导出的文件可直接导入）</em>
            </label>

            <label class="checkbox-line" style="margin-top:12px">
                <input type="hidden" name="with_uploads" value="0">
                <input type="checkbox" name="with_uploads" value="1" checked>
                <span>同时导入图片文件（仅 .zip 完整备份有效）</span>
            </label>

            <p class="backup-warn">
                导入会使网站内容恢复到备份时的状态。系统会在导入前自动备份当前数据库，完成后需要重新登录。
            </p>

            <button class="btn btn-primary" type="submit"><?= $icon('i-up') ?>导入并恢复</button>
        </form>
    </div>
</div>

<div class="panel-card">
    <div class="panel-card__head"><h3>如何还原</h3></div>
    <div class="panel-card__body">
        <ul class="small muted" style="margin:0;padding-left:18px;line-height:1.9">
            <li><strong>页面内还原</strong>：在「备份历史」里点某个备份的「恢复」，或在上方导入备份文件</li>
            <li><strong>数据库备份</strong>：<code>.sql</code> 文件，仅恢复数据表，不含图片</li>
            <li><strong>完整备份</strong>：<code>.zip</code> 文件，含 <code>database.sql</code> 与 <code>uploads/</code>，导入时勾选「同时导入图片」即可连图片一起恢复</li>
            <li><strong>命令行还原</strong>：<code>mysql -u用户 -p 数据库名 &lt; db-xxxx.sql</code></li>
            <li>还原前系统会自动备份一次当前数据库，可在「备份历史」里找回</li>
            <li>还原完成后当前登录会失效，需要重新登录后台</li>
        </ul>
    </div>
</div>
