<?php
/**
 * 登录 / 注册布局
 *
 * @var string $title
 * @var string $content
 * @var array  $site
 */
?><!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e(($title ?? '登录') . ' · ' . ($site['site.name'] ?? 'nbblog')) ?></title>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="auth-body">
<div class="auth-wrap">
    <a class="auth-brand" href="<?= url('/') ?>">
        <span class="brand-mark">N</span>
        <strong><?= e((string) ($site['site.name'] ?? 'nbblog')) ?></strong>
    </a>
    <?= $content ?>
    <p class="auth-foot muted"><a href="<?= url('/') ?>">← 返回首页</a></p>
</div>
<script src="<?= asset('js/app.js') ?>" defer></script>
</body>
</html>
