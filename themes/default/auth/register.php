<?php
/**
 * 前台注册
 *
 * @var bool   $closed
 * @var string $error
 * @var string $next
 * @var string $account
 * @var string $email
 */
?>
<div class="card auth-card">
    <h1 class="auth-title">注册</h1>

    <?php if ($closed): ?>
        <p class="muted auth-tip">本站暂未开放注册，可联系站长开通账号。</p>
        <a class="btn btn-block" href="<?= url('/login') ?>">返回登录</a>
    <?php else: ?>
        <p class="muted auth-tip">创建账号后即可评论与收藏</p>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= url('/register') ?>" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">

            <label class="field">
                <span class="field-label">用户名</span>
                <input class="input" type="text" name="username" value="<?= e($account) ?>" required autofocus>
            </label>

            <label class="field">
                <span class="field-label">邮箱</span>
                <input class="input" type="email" name="email" value="<?= e($email) ?>" required>
            </label>

            <label class="field">
                <span class="field-label">密码（至少 6 位）</span>
                <input class="input" type="password" name="password" required>
            </label>

            <?php if ((string) setting('user.register_verify_email', '0') === '1'): ?>
                <div class="field field--code">
                    <span class="field-label">邮箱验证码</span>
                    <input class="input" type="text" name="code" inputmode="numeric" maxlength="6"
                           placeholder="6 位数字" autocomplete="one-time-code" required>
                    <button class="auth-code-btn" type="button"
                            data-send-code data-send-url="<?= url('/register/send') ?>">获取验证码</button>
                </div>
            <?php endif; ?>

            <button class="btn btn-primary btn-block" type="submit">注册</button>
        </form>

        <p class="auth-switch muted">已有账号？<a href="<?= url('/login') ?>">登录</a></p>
    <?php endif; ?>
</div>
