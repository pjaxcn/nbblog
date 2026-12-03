<?php
/**
 * 后台主题列表
 *
 * @var array $themes
 * @var string $active
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2>主题</h2>
        <p>共 <?= count($themes) ?> 个主题 · 当前使用「<?= e($active) ?>」</p>
    </div>
    <form class="upload-form" method="post" action="<?= url('/admin/themes/upload') ?>" enctype="multipart/form-data"
          data-upload-form>
        <?= csrf_field() ?>
        <label class="file-picker file-picker--mini" data-drop-zone>
            <input class="file-input" type="file" name="package" accept=".zip" required data-drop-input>
            <?= $icon('i-up') ?>
            <span class="file-picker__label" data-drop-label>上传主题压缩包（.zip）</span>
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
        主题压缩包解压后需包含 <code>theme.json</code>（可直接打包主题文件夹，也可以把 theme.json 放在 zip 根目录）。
        id 与已有主题重复时会<b>自动覆盖旧版本</b>（先备份，失败自动还原），主题设置项不受影响。
    </p>
</div>

<?php if ($themes === []): ?>
    <div class="panel-card">
        <div class="empty">
            <?= $icon('i-palette') ?>
            themes/ 目录下没有识别到主题（需要包含 theme.json）。
        </div>
    </div>
<?php else: ?>
    <div class="theme-grid">
        <?php foreach ($themes as $theme): ?>
            <div class="theme-card<?= $theme['active'] ? ' is-active' : '' ?>">
                <div class="theme-shot">
                    <?php if ($theme['has_shot']): ?>
                        <img src="<?= e($theme['shot_url']) ?>" alt="<?= e($theme['name']) ?>">
                    <?php else: ?>
                        <span class="theme-shot__letter"><?= e(mb_substr((string) $theme['name'], 0, 1)) ?></span>
                    <?php endif; ?>

                    <?php if ($theme['active']): ?>
                        <span class="theme-shot__tag">使用中</span>
                    <?php endif; ?>
                </div>

                <div class="theme-body">
                    <h3>
                        <?= e($theme['name']) ?>
                        <span class="badge">v<?= e($theme['version']) ?></span>
                    </h3>
                    <p class="faint small">
                        <?= e($theme['author'] !== '' ? $theme['author'] : '未知作者') ?>
                        <?php if (!empty($theme['parent'])): ?>
                            · 继承 <code><?= e($theme['parent']) ?></code>
                        <?php endif; ?>
                    </p>
                    <?php if ($theme['description'] !== ''): ?>
                        <p class="muted small"><?= e($theme['description']) ?></p>
                    <?php endif; ?>

                    <div class="theme-actions">
                        <?php if (!$theme['active']): ?>
                            <form method="post" action="<?= url('/admin/themes/enable') ?>"
                                  data-confirm="切换到主题「<?= e($theme['name']) ?>」？">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= e($theme['id']) ?>">
                                <button class="btn btn-sm btn-primary" type="submit">启用</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($theme['options_count'] > 0): ?>
                            <a class="btn btn-sm<?= $theme['active'] ? ' btn-ghost' : '' ?>"
                               href="<?= url('/admin/themes/' . $theme['id'] . '/settings') ?>">
                                <?= $icon('i-settings') ?>设置
                            </a>
                        <?php endif; ?>

                        <form method="post" action="<?= url('/admin/themes/delete') ?>"
                              data-confirm="删除主题「<?= e($theme['name']) ?>」？&#10;&#10;主题目录下的所有文件（模板、样式、截图）都会被彻底删除，无法恢复。<?= $theme['active'] ? '&#10;当前正在使用该主题，删除后会自动切换到其它主题。' : '' ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= e($theme['id']) ?>">
                            <button class="link-btn is-danger" type="submit">删除</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel-card">
    <div class="panel-card__head"><h3>主题开发约定</h3></div>
    <div class="panel-card__body">
        <ul class="small muted" style="margin:0;padding-left:18px;line-height:1.9">
            <li>每个主题一个目录：<code>themes/{主题ID}/</code>，必须包含 <code>theme.json</code> 与 <code>layout.php</code></li>
            <li>模板文件：<code>index.php</code>、<code>content.php</code>、<code>list.php</code>、<code>archives.php</code>、<code>page.php</code>、<code>error.php</code>、<code>partials/</code></li>
            <li>需要自定义前台登录与个人中心时，提供 <code>auth/</code> 与 <code>me/</code> 子目录</li>
            <li>子主题在 <code>theme.json</code> 里写 <code>"parent": "default"</code>，只放要覆盖的模板，未提供的自动回落到父主题</li>
            <li><code>options</code> 里声明的设置项会自动生成本页的「设置」表单，模板中用 <code>theme_option('key', 默认值)</code> 读取</li>
        </ul>
    </div>
</div>
