<?php
/**
 * 主题 Pjax · 布局
 *
 * @var string $title
 * @var string $content
 * @var array  $site
 * @var array|null $user
 */
use Nb\Core\Auth;
use Nb\Core\Request;

$siteName = (string) ($site['site.name'] ?? 'nbblog');
$subtitle = (string) ($site['site.subtitle'] ?? '');
$desc     = (string) ($site['site.description'] ?? '');
$icp      = (string) ($site['site.icp'] ?? '');
$copy     = (string) ($site['site.copyright'] ?? '');
$path     = Request::capture()->path();

$accent    = (string) theme_option('accent_color', '#3366ff');

// 主题版本（读 theme.json），页脚展示——升级主题后能一眼看出换成了哪一版
$themeVer = '';

try {
    $themeMeta = __DIR__ . '/theme.json';

    if (is_file($themeMeta)) {
        $meta     = json_decode((string) file_get_contents($themeMeta), true);
        $themeVer = (string) ($meta['version'] ?? '');
    }
} catch (\Throwable) {
    $themeVer = '';
}
// 右侧栏只由「站点设置 → 侧边栏」按页面类型控制，每个页面独立、互不影响
if ($path === '/' || $path === '') {
    $sidebarScope = 'home';
} elseif (str_starts_with($path, '/category/') || str_starts_with($path, '/topic/') || $path === '/search') {
    $sidebarScope = 'category';
} elseif ($path === '/me' || str_starts_with($path, '/me/')) {
    $sidebarScope = 'me';
} elseif (str_starts_with($path, '/post/') || str_starts_with($path, '/note/')) {
    $sidebarScope = 'content';
} else {
    $sidebarScope = 'page';
}

$sidebarDefaults = [
    'home'     => 'profile,stats,heatmap,topics,categories,cta',
    'category' => 'profile,stats,heatmap,topics,categories,cta',
    'content'  => 'toc,profile,related',
    'page'     => 'profile,pageinfo,linksnote,stats,categories,cta',
    'me'       => 'profile,stats,categories,cta',
];

$sidebarModules = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) setting('sidebar.modules_' . $sidebarScope, $sidebarDefaults[$sidebarScope] ?? ''))
)));

$showRight = $sidebarModules !== [];
$enablePjax   = !in_array(theme_option('pjax_enabled', true), [false, 0, '0', ''], true);
$showBottom   = !in_array(theme_option('show_bottom_tabs', true), [false, 0, '0', ''], true);

$colorMode = (string) theme_option('color_mode', 'system');
$darkFrom  = (string) theme_option('dark_from', '19:00');
$darkTo    = (string) theme_option('dark_to', '07:00');

$registerEnabled = (string) setting('user.register_enabled', '0') === '1';

// 预览用：?theme=dark / ?theme=light 临时切换配色
$forced = (string) ($_GET['theme'] ?? '');

if (in_array($forced, ['light', 'dark'], true)) {
    $colorMode = $forced;
}

// 服务端先算出初始配色，避免 JS 未执行时闪白
$initialTheme = 'light';

if ($colorMode === 'dark') {
    $initialTheme = 'dark';
} elseif ($colorMode === 'time') {
    $nowMin  = (int) date('G') * 60 + (int) date('i');
    $fromMin = static function (string $value): int {
        $parts = explode(':', $value);
        return ((int) ($parts[0] ?? 0)) * 60 + ((int) ($parts[1] ?? 0));
    };
    $from = $fromMin($darkFrom);
    $to   = $fromMin($darkTo);

    if ($from !== $to) {
        $initialTheme = $from < $to
            ? ($nowMin >= $from && $nowMin < $to ? 'dark' : 'light')
            : ($nowMin >= $from || $nowMin < $to ? 'dark' : 'light');
    }
}

$currentUser = $user ?? Auth::user();
$avatar      = (string) ($currentUser['avatar'] ?? '');
$nickname    = (string) ($currentUser['nickname'] ?? $currentUser['username'] ?? '');
$initial     = $nickname !== '' ? mb_substr($nickname, 0, 1) : 'U';

$isActive = static function (string $prefix) use ($path): bool {
    if ($prefix === '/') {
        return $path === '/';
    }

    return str_starts_with($path, $prefix);
};
?><!doctype html>
<html lang="zh-CN" data-theme="<?= e($initialTheme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($title ?? $siteName) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
    <style>:root { --accent: <?= e($accent) ?>; --brand: <?= e($accent) ?>; }</style>
    <?= hook('theme.head') ?>
</head>
<body class="<?= $showRight ? '' : 'no-right-rail' ?>" data-base="<?= e(url_base()) ?>">

<header class="site-header">
    <div class="site-header__inner">
        <a class="logo" href="<?= url('/') ?>"><span class="logo__dot"></span><?= e($siteName) ?></a>

        <div class="header-actions">
            <form class="search" action="<?= url('/search') ?>" method="get" role="search">
                <input type="text" name="q" placeholder="搜索文章、笔记、话题…" aria-label="搜索">
                <button class="search__btn" type="submit" aria-label="搜索">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-search"></use></svg>
                </button>
            </form>

            <div class="header-user-slot" id="header-user-slot">
                <?php if ($currentUser !== null): ?>
                    <a class="header-user header-user--avatar" href="<?= url('/me') ?>" title="<?= e($nickname) ?> · 个人中心">
                        <span class="header-user__avatar">
                            <?php if ($avatar !== ''): ?>
                                <img src="<?= e($avatar) ?>" alt="<?= e($nickname) ?>">
                            <?php else: ?>
                                <?= e($initial) ?>
                            <?php endif; ?>
                        </span>
                    </a>
                <?php else: ?>
                    <button class="header-user header-user--icon" type="button" data-auth-open="login" title="登录">
                        <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-user"></use></svg>
                    </button>
                <?php endif; ?>
            </div>

            <button class="icon-btn menu-toggle" type="button" data-drawer-open aria-label="菜单">
                <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-menu"></use></svg>
            </button>
        </div>
    </div>
</header>

<div class="drawer-mask" data-drawer-mask></div>
<aside class="drawer" data-drawer>
    <div class="drawer__head">
        <a class="logo" href="<?= url('/') ?>"><span class="logo__dot"></span><?= e($siteName) ?></a>
        <button class="icon-btn" type="button" data-drawer-close aria-label="关闭">
            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-x"></use></svg>
        </button>
    </div>

    <?= partial('sidebar') ?>

    <div id="drawer-user-slot">
        <?php if ($currentUser !== null): ?>
            <a class="btn btn-primary btn-block" href="<?= url('/me') ?>">进入个人中心</a>
        <?php else: ?>
            <button class="btn btn-primary btn-block" type="button" data-auth-open="login">
                <?php if ($registerEnabled): ?>登录 / 注册<?php else: ?>登录<?php endif; ?>
            </button>
        <?php endif; ?>
    </div>
</aside>

<?php if ($currentUser === null): ?>
    <div class="modal auth-modal" id="auth-modal" hidden>
        <div class="modal__mask" data-auth-close></div>
        <div class="modal__body" style="max-width:400px">
            <div class="modal__head">
                <?php if ($registerEnabled): ?>
                    <div class="auth-tabs">
                        <button class="auth-tab active" type="button" data-auth-tab="login">登录</button>
                        <button class="auth-tab" type="button" data-auth-tab="register">注册</button>
                    </div>
                <?php else: ?>
                    <span class="small faint">账号登录</span>
                <?php endif; ?>
                <button class="icon-btn" type="button" data-auth-close aria-label="关闭">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-x"></use></svg>
                </button>
            </div>

            <div class="auth-body">
                <form class="auth-form auth-form--login" id="auth-login-form" data-auth-panel="login"
                      method="post" action="<?= url('/login') ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="next" value="<?= e($path !== '' ? $path : '/me') ?>">

                    <div class="auth-hero">
                        <h3>用户登录</h3>
                        <p>欢迎回来，请输入您的账号信息</p>
                    </div>

                    <label class="auth-field">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-user"></use></svg>
                        <input name="account" type="text" placeholder="用户名 / 邮箱" autocomplete="username" required>
                    </label>

                    <label class="auth-field">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-lock"></use></svg>
                        <input name="password" type="password" placeholder="请输入密码" autocomplete="current-password" required>
                    </label>

                    <?php if (isset($_GET['captcha'])): ?>
                        <?php /* 失败 3 次后才出现：从 ?captcha=1 判断，题目由 helper 复用同一道 */ ?>
                        <?php $cap = login_captcha_render(); ?>
                        <label class="auth-field auth-field--captcha">
                            <span class="auth-captcha__q"><?= (int) $cap['a'] ?> + <?= (int) $cap['b'] ?> = ?</span>
                            <input name="captcha" type="text" inputmode="numeric" maxlength="4"
                                   placeholder="答案" autocomplete="off" required>
                        </label>
                    <?php endif; ?>

                    <div class="auth-row">
                        <label class="auth-check">
                            <input type="checkbox" name="remember" value="1">
                            <span>记住登录信息</span>
                        </label>
                        <a class="auth-link" href="#" data-auth-tab="reset">找回密码</a>
                    </div>

                    <p class="auth-error" data-auth-error hidden></p>

                    <button class="auth-submit" type="submit">
                        <span>立即登录</span>
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-arrow-right"></use></svg>
                    </button>

                    <?php /* 第三方登录：由插件注入（如 QQ 登录） */ ?>
                    <?= hook('theme.auth.extra') ?>

                    <?php if ($registerEnabled): ?>
                        <div class="auth-switch">还没有账号？<a href="#" data-auth-tab="register">立即注册</a></div>
                    <?php endif; ?>
                </form>

                <?php if ($registerEnabled): ?>
                    <form class="auth-form auth-form--panel" id="auth-register-form" data-auth-panel="register"
                          method="post" action="<?= url('/register') ?>" hidden>
                        <?= csrf_field() ?>
                        <input type="hidden" name="next" value="<?= e($path !== '' ? $path : '/me') ?>">

                        <div class="auth-hero">
                            <h3>创建账号</h3>
                            <p>注册后即可评论、点赞与收藏</p>
                        </div>

                        <label class="auth-field">
                            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-user"></use></svg>
                            <input name="username" type="text" placeholder="用户名（2-20 位字母、数字或中文）" autocomplete="username" required>
                        </label>

                        <label class="auth-field">
                            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-mail"></use></svg>
                            <input name="email" type="email" placeholder="邮箱（用于登录与通知）" autocomplete="email" required>
                        </label>

                        <label class="auth-field">
                            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-lock"></use></svg>
                            <input name="password" type="password" placeholder="设置密码（至少 6 位）" autocomplete="new-password" required minlength="6">
                        </label>

                        <label class="auth-field">
                            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-lock"></use></svg>
                            <input name="password_confirm" type="password" placeholder="再次输入密码" autocomplete="new-password" required minlength="6">
                        </label>

                        <?php if ((string) setting('user.register_verify_email', '0') === '1'): ?>
                            <div class="auth-field">
                                <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-mail"></use></svg>
                                <input name="code" type="text" placeholder="邮箱验证码（6 位数字）" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required>
                                <button class="auth-code-btn" type="button"
                                        data-send-code data-send-url="<?= url('/register/send') ?>">获取验证码</button>
                            </div>
                        <?php endif; ?>

                        <p class="auth-error" data-auth-error hidden></p>

                        <button class="auth-submit" type="submit">
                            <span>注册并登录</span>
                            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-arrow-right"></use></svg>
                        </button>

                        <div class="auth-switch">已有账号？<a href="#" data-auth-tab="login">返回登录</a></div>
                    </form>
                <?php endif; ?>

                <form class="auth-form auth-form--panel" id="auth-reset-form" data-auth-panel="reset"
                      method="post" action="<?= url('/password/reset') ?>" hidden>
                    <?= csrf_field() ?>

                    <div class="auth-hero">
                        <h3>找回密码</h3>
                        <p>输入注册邮箱，通过验证码重置密码</p>
                    </div>

                    <label class="auth-field">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-mail"></use></svg>
                        <input name="email" type="email" placeholder="注册时使用的邮箱" autocomplete="email" required>
                    </label>

                    <div class="auth-field">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-check"></use></svg>
                        <input name="code" type="text" inputmode="numeric" maxlength="6" placeholder="邮箱验证码"
                               autocomplete="one-time-code" required>
                        <button class="auth-code-btn" type="button" data-send-code>获取验证码</button>
                    </div>

                    <label class="auth-field">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-lock"></use></svg>
                        <input name="password" type="password" placeholder="新密码（至少 6 位）"
                               autocomplete="new-password" required minlength="6">
                    </label>

                    <label class="auth-field">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-lock"></use></svg>
                        <input name="password_confirm" type="password" placeholder="再次输入新密码"
                               autocomplete="new-password" required minlength="6">
                    </label>

                    <p class="auth-error" data-auth-error hidden></p>

                    <button class="auth-submit" type="submit">
                        <span>重置密码</span>
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-arrow-right"></use></svg>
                    </button>

                    <div class="auth-switch">想起密码了？<a href="#" data-auth-tab="login">返回登录</a></div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<div id="pjax-container">
    <div class="layout<?= $showRight ? '' : ' layout--no-right' ?>">
        <aside class="side side--left">
            <?= partial('sidebar') ?>
        </aside>

        <main class="main-col">
            <?php /* 中间栏顶部遮罩：滚动后卡片上沿保持圆角、内容不顶到导航下（所有页面通用） */ ?>
            <div class="prose-cap" aria-hidden="true"></div>

            <?php foreach (flash_pull() as $flash): ?>
                <div class="alert alert-<?= $flash['type'] === 'success' ? 'ok' : 'error' ?>"><?= e($flash['message']) ?></div>
            <?php endforeach; ?>

            <?= $content ?>
        </main>

        <?php if ($showRight): ?>
            <aside class="side side--right">
                <?= partial('right', [
                    'scope'     => $sidebarScope,
                    'modules'   => $sidebarModules,
                    'toc'       => $toc ?? ($item['toc'] ?? []),
                    'related'   => $related ?? [],
                    'item'      => $item ?? [],
                    'page_item' => $page_item ?? null,
                ]) ?>
            </aside>
        <?php endif; ?>
    </div>
</div>

<footer class="site-footer">
    <div><?= e($copy !== '' ? $copy : ('© ' . date('Y') . ' ' . $siteName)) ?></div>
    <?php if ($icp !== ''): ?>
        <div class="mt-8"><a href="https://beian.miit.gov.cn" target="_blank" rel="noopener"><?= e($icp) ?></a></div>
    <?php endif; ?>
    <?php if ($themeVer !== ''): ?>
        <div class="mt-8 tiny faint" data-theme-version>Pjax v<?= e($themeVer) ?></div>
    <?php endif; ?>
</footer>

<div class="fab">
    <?php if (Auth::isSuper()): ?>
        <a class="icon-btn" href="<?= url('/admin') ?>" target="_blank" rel="noopener" title="进入后台">
            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-grid"></use></svg>
        </a>
    <?php endif; ?>
    <button class="icon-btn" type="button" onclick="window.toggleTheme()" title="切换主题">
        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-moon"></use></svg>
    </button>
    <button class="icon-btn" type="button" data-to-top title="回到顶部">
        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-up"></use></svg>
    </button>
</div>

<?php if ($showBottom): ?>
    <nav class="bottom-tabs">
        <a class="bottom-tab<?= $path === '/' ? ' active' : '' ?>" href="<?= url('/') ?>">
            <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-home"></use></svg>首页
        </a>
        <a class="bottom-tab<?= str_starts_with($path, '/archives') ? ' active' : '' ?>" href="<?= url('/archives') ?>">
            <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-clock"></use></svg>归档
        </a>
        <a class="bottom-tab<?= str_starts_with($path, '/me') ? ' active' : '' ?>" href="<?= url('/me') ?>">
            <svg class="icon"><use href="<?= e(asset('icons.svg')) ?>#i-user"></use></svg>我的
        </a>
    </nav>
<?php endif; ?>

<script>
    window.NB_PJAX = <?= $enablePjax ? 'true' : 'false' ?>;
    window.NB_COLOR_MODE = <?= json_encode($colorMode, JSON_UNESCAPED_UNICODE) ?>;
    window.NB_DARK_FROM = <?= json_encode($darkFrom, JSON_UNESCAPED_UNICODE) ?>;
    window.NB_DARK_TO = <?= json_encode($darkTo, JSON_UNESCAPED_UNICODE) ?>;
    window.NB_CONTACT = <?= json_encode((string) ($site['site.social_mail'] ?? '站点邮箱'), JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="<?= asset('js/app.js') ?>" defer></script>
<?= hook('theme.footer') ?>
<?= (string) setting('seo.stat_code', '') ?>
</body>
</html>
