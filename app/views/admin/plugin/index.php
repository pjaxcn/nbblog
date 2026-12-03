<?php
/**
 * 后台插件列表
 *
 * 排版对齐应用商店的「插件」分区：小图标卡 + 状态/操作在底部
 *
 * @var array $plugins
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$enabledCount = count(array_filter($plugins, static fn (array $p): bool => (bool) $p['enabled']));
?>
<?php /* 卡片操作走 AJAX，需要页面里有 CSRF 令牌 */ ?>
<?= csrf_field() ?>

<div class="page-head">
    <div>
        <h2>插件</h2>
        <p>共 <?= count($plugins) ?> 个插件，已启用 <?= $enabledCount ?> 个 · 插件放在 plugins/ 目录</p>
    </div>
    <form class="upload-form" method="post" action="<?= url('/admin/plugins/upload') ?>" enctype="multipart/form-data"
          data-upload-form>
        <?= csrf_field() ?>
        <label class="file-picker file-picker--mini" data-drop-zone>
            <input class="file-input" type="file" name="package" accept=".zip" required data-drop-input>
            <?= $icon('i-up') ?>
            <span class="file-picker__label" data-drop-label>上传插件压缩包（.zip）</span>
        </label>

        <button class="btn btn-primary btn-sm" type="submit" data-upload-btn><?= $icon('i-check') ?>安装</button>

        <div class="upload-progress" data-upload-progress hidden>
            <div class="upload-progress__bar" data-upload-bar></div>
            <span class="upload-progress__text" data-upload-text>0%</span>
        </div>
    </form>
</div>

<div class="panel-card" style="padding:14px 18px">
    <p class="form-hint" style="margin:0">
        插件压缩包解压后需包含 <code>plugin.json</code>（可直接打包插件文件夹，也可以把它放在 zip 根目录）。
        id 与已有插件重复时会<b>自动覆盖旧版本</b>（先备份，失败自动还原），插件设置项不受影响。
    </p>
</div>

<?php if ($plugins === []): ?>
    <div class="panel-card">
        <div class="empty">
            <?= $icon('i-tool') ?>
            plugins/ 目录下没有识别到插件（需要包含 plugin.json）。
        </div>
    </div>
<?php else: ?>
    <div class="store-grid store-grid--plugin store-grid--manage">
        <?php foreach ($plugins as $plugin): ?>
            <?php
            $enabled = (bool) $plugin['enabled'];
            $pid     = (string) $plugin['id'];
            $name    = (string) $plugin['name'];
            $ver     = (string) $plugin['version'];
            $hasSettings = (int) $plugin['settings_count'] > 0 || ($plugin['admin_page'] ?? '') !== '';
            ?>
            <article class="store-card<?= $enabled ? ' is-running' : '' ?>">
                <div class="store-card__top">
                    <span class="store-icon">
                        <?= e(mb_substr($name !== '' ? $name : '?', 0, 1)) ?>
                    </span>

                    <div class="store-card__head">
                        <h3 class="store-card__name"><?= e($name) ?></h3>
                        <div class="store-card__meta">
                            <span class="store-type">插件</span>
                            <span>v<?= e($ver) ?></span>
                            <span class="store-dot">·</span>
                            <span><?= (int) $plugin['hook_count'] ?> 个钩子</span>
                        </div>
                    </div>
                </div>

                <p class="store-card__desc">
                    <?= e($plugin['description'] !== '' ? $plugin['description'] : '暂无简介') ?>
                </p>

                <div class="store-card__tags">
                    <?php if ($enabled): ?>
                        <span class="store-tag is-on">运行中</span>
                    <?php endif; ?>
                    <?php foreach (array_slice((array) $plugin['permissions'], 0, 2) as $perm): ?>
                        <span class="store-tag"><?= e((string) $perm) ?></span>
                    <?php endforeach; ?>
                    <span class="store-tag"><?= e($plugin['author'] !== '' ? $plugin['author'] : '未知作者') ?></span>
                </div>

                <div class="store-card__foot">
                    <span class="store-state<?= $enabled ? ' is-active' : '' ?>" data-plugin-state>
                        <?= $enabled ? '已启用 v' . e($ver) : '已停用' ?>
                    </span>

                    <div class="store-card__actions">
                        <?php if ($enabled): ?>
                            <button class="btn btn-xs is-done" type="button" disabled>已启用</button>
                            <button class="btn btn-xs btn-ghost" type="button"
                                    data-plugin-disable
                                    data-id="<?= e($pid) ?>"
                                    data-name="<?= e($name) ?>">停用</button>
                        <?php else: ?>
                            <button class="btn btn-xs btn-primary" type="button"
                                    data-plugin-enable
                                    data-id="<?= e($pid) ?>"
                                    data-name="<?= e($name) ?>">启用</button>
                        <?php endif; ?>

                        <?php if ($hasSettings): ?>
                            <a class="btn btn-xs btn-ghost" href="<?= url('/admin/plugins/' . $pid . '/settings') ?>">
                                <?= $icon('i-settings') ?>设置
                            </a>
                        <?php endif; ?>

                        <?php if (!$enabled): ?>
                            <form class="inline-form" method="post" action="<?= url('/admin/plugins/delete') ?>"
                                  data-confirm="删除插件「<?= e($name) ?>」？插件目录与配置会一并删除，不可恢复。">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= e($pid) ?>">
                                <button class="link-btn is-danger" type="submit">删除</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel-card">
    <div class="panel-card__head"><h3>插件开发约定</h3></div>
    <div class="panel-card__body">
        <ul class="small muted" style="margin:0;padding-left:18px;line-height:1.9">
            <li>一个目录一个插件：<code>plugins/{插件ID}/</code>，必须包含 <code>plugin.json</code></li>
            <li>入口文件 <code>hooks.php</code> 在请求开始时加载，用 <code>Hook::add('钩子名', $callback)</code> 注册行为</li>
            <li>可用钩子：<code>app.boot</code>、<code>route.register</code>、<code>theme.head</code>、<code>theme.footer</code>、<code>theme.sidebar</code>、<code>admin.menu</code>、<code>admin.head</code>、<code>content.body</code>、<code>content.title</code> 等</li>
            <li>插件配置在 <code>plugin.json</code> 的 <code>settings</code> 里声明，启用后自动生成设置表单；代码里用 <code>PluginModel::option('插件ID','键',默认值)</code> 读取</li>
            <li><code>permissions</code> 用于声明能力（如 <code>db.write</code>、<code>http.out</code>），仅作提示，不做沙箱隔离</li>
        </ul>
    </div>
</div>
