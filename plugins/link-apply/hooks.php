<?php
/**
 * 插件：友链申请
 *
 * 1. 处理表单提交（插件在路由分发前加载，可直接接管 /links/apply）
 * 2. 通过 theme.page.links 钩子输出申请表单
 */

declare(strict_types=1);

use Nb\Core\Hook;
use Nb\Core\Log;
use Nb\Core\Mailer;
use Nb\Model\LinkModel;
use Nb\Model\PluginModel;

$nbLinkPlugin = 'link-apply';

// ---------------------------------------------------------------- 表单提交
$nbLinkPath = rtrim((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $nbLinkPath === '/links/apply') {
    $redirect = static function (string $type, string $message): void {
        flash($type, $message);
        header('Location: ' . url('/links'), true, 302);
        exit;
    };

    if (!csrf_verify()) {
        $redirect('error', '页面已过期，请刷新后重试');
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $url  = trim((string) ($_POST['url'] ?? ''));
    $desc = trim((string) ($_POST['description'] ?? ''));
    $mail = trim((string) ($_POST['email'] ?? ''));

    $result = LinkModel::apply([
        'name'        => $name,
        'url'         => $url,
        'description' => $desc,
        'email'       => $mail,
    ]);

    if (!$result['ok']) {
        $redirect('error', $result['message']);
    }

    Log::info('友链申请（插件）', ['name' => $name, 'url' => $url]);

    // 邮件通知站长
    if ((string) PluginModel::option($nbLinkPlugin, 'notify', '1') === '1' && Mailer::enabled()) {
        try {
            $to = trim((string) setting('mail.notify_email', ''));

            if ($to === '') {
                $to = trim((string) setting('site.social_mail', ''));
            }

            if ($to !== '' && filter_var($to, FILTER_VALIDATE_EMAIL)) {
                Mailer::send(
                    $to,
                    '【友链申请】' . $name,
                    Mailer::wrap('新的友链申请', '<p style="margin:0 0 12px">可在后台「内容 → 友情链接」审核：</p>'
                        . '<div style="padding:12px 14px;background:#f7f8fa;border-radius:10px;line-height:1.9">'
                        . '<div>站点名称：<strong>' . e($name) . '</strong></div>'
                        . '<div>站点链接：' . e($url) . '</div>'
                        . '<div>描述：' . e($desc) . '</div>'
                        . '<div>联系邮箱：' . e($mail !== '' ? $mail : '未填写') . '</div>'
                        . '</div>')
                );
            }
        } catch (\Throwable) {
            // 邮件失败不影响申请
        }
    }

    $redirect('success', $result['message']);
}

// ---------------------------------------------------------------- 表单渲染
Hook::add('theme.page.links', static function ($page = null) use ($nbLinkPlugin): void {
    $intro        = (string) PluginModel::option($nbLinkPlugin, 'intro', '欢迎交换友链，提交后我会尽快处理。');
    $showSiteInfo = (string) PluginModel::option($nbLinkPlugin, 'show_site_info', '1') === '1';

    $siteName = (string) (setting('site.name', '') ?? '');
    $siteDesc = (string) (setting('site.description', '') ?? '');
    $siteUrl  = trim((string) setting('site.domain', ''));

    if ($siteUrl === '') {
        $scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $siteUrl = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? '');
    }
    ?>
    <section class="card" style="padding:22px 24px">
        <h3 style="font-size:15px;font-weight:600">申请友链</h3>

        <?php if (trim($intro) !== ''): ?>
            <div class="links-note small muted mt-8 apply-note">
                <p><?= e($intro) ?></p>
            </div>
        <?php endif; ?>

        <?php if ($showSiteInfo): ?>
            <div class="card panel mt-16" style="background:var(--surface-2);box-shadow:none">
                <div class="panel__title">本站信息</div>
                <div class="small" style="line-height:2;color:var(--text-2)">
                    名称：<?= e($siteName) ?><br>
                    描述：<?= e($siteDesc) ?><br>
                    链接：<a href="<?= url('/') ?>"><?= e($siteUrl) ?></a>
                </div>
            </div>
        <?php endif; ?>

        <form class="mt-20" method="post" action="<?= url('/links/apply') ?>" data-no-pjax>
            <?= csrf_field() ?>

            <div class="grid-2" style="gap:14px">
                <div class="form-group" style="margin-bottom:0">
                    <label>站点名称</label>
                    <input class="input input-block" name="name" placeholder="例如：<?= e($siteName) ?>" maxlength="50" required>
                </div>
                <div class="form-group" style="margin-bottom:0">
                    <label>站点链接</label>
                    <input class="input input-block" name="url" placeholder="https://" maxlength="255" required>
                </div>
            </div>

            <div class="form-group mt-16">
                <label>一句话描述</label>
                <input class="input input-block" name="description" placeholder="20 字以内" maxlength="60">
            </div>

            <div class="form-group">
                <label>邮箱（仅用于回复，不公开）</label>
                <input class="input input-block" name="email" type="email" placeholder="you@example.com">
            </div>

            <button class="btn btn-primary" type="submit">提交申请</button>
        </form>
    </section>
    <?php
});
