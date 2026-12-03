<?php
/**
 * 前台登录
 *
 * @var string $error
 * @var string $next
 * @var string $account
 */
?>
<form class="card auth-card" method="post" action="<?= url('/login') ?>" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= e($next) ?>">

    <h1 class="auth-title">登录</h1>
    <p class="muted auth-tip">支持用户名或邮箱登录</p>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <label class="field">
        <span class="field-label">账号</span>
        <input class="input" type="text" name="account" value="<?= e($account) ?>" required autofocus>
    </label>

    <label class="field">
        <span class="field-label">密码</span>
        <input class="input" type="password" name="password" required>
    </label>

    <button class="btn btn-primary btn-block" type="submit">登录</button>

    <?php if ((string) setting('user.register_enabled', '0') === '1'): ?>
        <p class="auth-switch muted">还没有账号？<a href="<?= url('/register') ?>">注册</a></p>
    <?php endif; ?>
</form>
