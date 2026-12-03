<?php
/**
 * 错误页（完整页面，不套 layout）
 *
 * @var int    $status
 * @var string $message
 */
$titles = [403 => '没有权限', 404 => '页面走丢了', 500 => '服务器开小差了'];
$title  = $titles[$status] ?? '出错了';
?><!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($status . ' · ' . $title) ?></title>
    <link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="error-body">
<div class="error-wrap">
    <div class="error-code"><?= e((string) $status) ?></div>
    <h1><?= e($title) ?></h1>
    <p class="muted"><?= e($message) ?></p>
    <div class="error-actions">
        <a class="btn btn-primary" href="<?= url('/') ?>">返回首页</a>
        <a class="btn" href="<?= url('/admin') ?>">进入后台</a>
    </div>
</div>
</body>
</html>
