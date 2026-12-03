<?php
/**
 * 后台登录（独立页面）
 *
 * @var string $error
 * @var string $next
 * @var string $account
 * @var array  $site
 */
$siteName = (string) ($site['site.name'] ?? 'nbblog');
$icon = static fn (string $name, string $class = 'icon icon-sm'): string
    => '<svg class="' . $class . '" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?><!doctype html>
<html lang="zh-CN" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>登录 · <?= e($siteName) ?> 管理后台</title>
    <link rel="stylesheet" href="<?= admin_asset('css/admin.css') ?>">
</head>
<body class="alogin-body">

<div class="alogin">
    <span class="alogin__glow alogin__glow--a"></span>
    <span class="alogin__glow alogin__glow--b"></span>

    <div class="alogin__card">
        <div class="alogin__brand">
            <span class="alogin__logo">N</span>
            <span class="alogin__site"><?= e($siteName) ?></span>
            <span class="alogin__badge">管理后台</span>
        </div>

        <h1 class="alogin__title">用户登录</h1>
        <p class="alogin__sub">欢迎回来，请输入您的账号信息</p>

        <?php if (!empty($error)): ?>
            <div class="alogin__error">
                <?= $icon('i-bell') ?>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form class="alogin__form" method="post" action="<?= url('/admin/login') ?>" id="alogin-form" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next ?? '/admin') ?>">

            <label class="auth-field">
                <?= $icon('i-user') ?>
                <input type="text" name="account" id="alogin-account" value="<?= e($account ?? '') ?>"
                       placeholder="用户名 / 邮箱" required autocomplete="username" autofocus>
            </label>

            <label class="auth-field">
                <?= $icon('i-lock') ?>
                <input type="password" name="password" id="alogin-password" placeholder="请输入密码" required autocomplete="current-password">
                <button class="alogin__eye" type="button" id="alogin-eye" aria-label="显示密码"><?= $icon('i-eye') ?></button>
            </label>

            <?php if (!empty($needCaptcha) && !empty($captcha)): ?>
                <?php /* 连续输错 3 次后才出现：挡住脚本爆破，正常登录看不到 */ ?>
                <label class="auth-field auth-field--captcha">
                    <?= $icon('i-shield') ?>
                    <span class="auth-captcha__q"><?= (int) $captcha['a'] ?> + <?= (int) $captcha['b'] ?> = ?</span>
                    <input type="text" name="captcha" id="alogin-captcha" inputmode="numeric"
                           maxlength="4" placeholder="答案" required autocomplete="off">
                </label>
            <?php endif; ?>

            <div class="auth-row">
                <label class="auth-check">
                    <input type="checkbox" id="alogin-remember" value="1">
                    <span>记住账号</span>
                </label>
                <a class="auth-link" href="<?= url('/') ?>" target="_blank" rel="noopener">返回首页</a>
            </div>

            <button class="auth-submit" type="submit">
                <span>立即登录</span>
                <?= $icon('i-arrow-right') ?>
            </button>
        </form>

        <div class="auth-dashed alogin__dashed"><span>仅限管理员访问</span></div>
    </div>
</div>

<script>
(function () {
    'use strict';
    var KEY = 'nb_admin_account';
    var form = document.getElementById('alogin-form');
    var account = document.getElementById('alogin-account');
    var remember = document.getElementById('alogin-remember');
    var pwd = document.getElementById('alogin-password');
    var eye = document.getElementById('alogin-eye');

    if (form && account && remember) {
        try {
            var saved = localStorage.getItem(KEY);
            if (saved) {
                account.value = saved;
                remember.checked = true;
            }
        } catch (e) {}

        form.addEventListener('submit', function () {
            try {
                if (remember.checked && account.value.trim() !== '') {
                    localStorage.setItem(KEY, account.value.trim());
                } else {
                    localStorage.removeItem(KEY);
                }
            } catch (e) {}
        });
    }

    if (eye && pwd) {
        eye.addEventListener('click', function () {
            var show = pwd.type === 'password';
            pwd.type = show ? 'text' : 'password';
            eye.classList.toggle('is-on', show);
            eye.setAttribute('aria-label', show ? '隐藏密码' : '显示密码');
        });
    }
})();
</script>
</body>
</html>
