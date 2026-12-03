<?php
/**
 * 登录 / 注册 / 找回密码弹窗
 *
 * @var array $site
 */
$registerOn = (string) setting('user.register_enabled', '0') === '1';
$authMode   = (string) ($_GET['auth'] ?? '');
?>
<div class="auth-modal" data-auth-modal hidden>
    <div class="auth-modal__mask" data-auth-close></div>

    <div class="auth-modal__body" role="dialog" aria-modal="true" aria-label="账号">
        <button class="auth-modal__close" type="button" data-auth-close aria-label="关闭">×</button>

        <div class="auth-tabs">
            <button class="auth-tab is-active" type="button" data-auth-tab="login">登录</button>
            <?php if ($registerOn): ?>
                <button class="auth-tab" type="button" data-auth-tab="register">注册</button>
            <?php endif; ?>
        </div>

        <form class="auth-form" id="auth-login-form" data-auth-panel="login"
              method="post" action="<?= url('/login') ?>" autocomplete="on">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e((string) ($_GET['next'] ?? '')) ?>">

            <h3 class="auth-title">欢迎回来</h3>
            <p class="auth-sub">登录后可以评论、点赞、收藏和发笔记</p>

            <label class="auth-field">
                <span>账号</span>
                <input type="text" name="account" placeholder="用户名或邮箱" autocomplete="username" required>
            </label>

            <label class="auth-field">
                <span>密码</span>
                <input type="password" name="password" placeholder="请输入密码" autocomplete="current-password" required>
            </label>

            <?php if (isset($_GET['captcha'])): ?>
                <?php /* 连续输错 3 次后才出现 */ ?>
                <?php $cap = login_captcha_render(); ?>
                <label class="auth-field auth-field--captcha">
                    <span><?= (int) $cap['a'] ?> + <?= (int) $cap['b'] ?> = ?</span>
                    <input type="text" name="captcha" inputmode="numeric" maxlength="4"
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

            <button class="auth-submit" type="submit">登录</button>

            <?php /* 第三方登录：由插件注入（如 QQ 登录） */ ?>
            <?= hook('theme.auth.extra') ?>
        </form>

        <?php if ($registerOn): ?>
            <form class="auth-form" id="auth-register-form" data-auth-panel="register"
                  method="post" action="<?= url('/register') ?>" autocomplete="on" hidden>
                <?= csrf_field() ?>
                <input type="hidden" name="next" value="<?= e((string) ($_GET['next'] ?? '')) ?>">

                <h3 class="auth-title">创建账号</h3>
                <p class="auth-sub">注册后即可评论、点赞与收藏</p>

                <label class="auth-field">
                    <span>用户名</span>
                    <input type="text" name="username" placeholder="2-20 位字母、数字或中文" maxlength="20" required>
                </label>

                <label class="auth-field">
                    <span>邮箱</span>
                    <input type="email" name="email" placeholder="用于登录与通知" required>
                </label>

                <label class="auth-field">
                    <span>密码</span>
                    <input type="password" name="password" placeholder="至少 6 位" minlength="6" autocomplete="new-password" required>
                </label>

                <label class="auth-field">
                    <span>确认密码</span>
                    <input type="password" name="password_confirm" placeholder="再次输入密码" minlength="6" autocomplete="new-password" required>
                </label>

                <?php if ((string) setting('user.register_verify_email', '0') === '1'): ?>
                    <div class="auth-field">
                        <input type="text" name="code" placeholder="邮箱验证码（6 位数字）" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required>
                        <button class="auth-code-btn" type="button"
                                data-send-code data-send-url="<?= url('/register/send') ?>">获取验证码</button>
                    </div>
                <?php endif; ?>

                <p class="auth-error" data-auth-error hidden></p>

                <button class="auth-submit" type="submit">注册并登录</button>

                <div class="auth-switch">已有账号？<a href="#" data-auth-tab="login">返回登录</a></div>
            </form>
        <?php endif; ?>

        <form class="auth-form" id="auth-reset-form" data-auth-panel="reset"
              method="post" action="<?= url('/password/reset') ?>" hidden>
            <?= csrf_field() ?>

            <h3 class="auth-title">找回密码</h3>
            <p class="auth-sub">输入注册邮箱，通过验证码重置密码</p>

            <label class="auth-field">
                <span>邮箱</span>
                <input type="email" name="email" placeholder="注册时使用的邮箱" autocomplete="email" required>
            </label>

            <label class="auth-field">
                <span>验证码</span>
                <input type="text" name="code" placeholder="邮箱验证码" inputmode="numeric" maxlength="6" required>
                <button class="auth-code-btn" type="button" data-send-code>获取验证码</button>
            </label>

            <label class="auth-field">
                <span>新密码</span>
                <input type="password" name="password" placeholder="至少 6 位" minlength="6" autocomplete="new-password" required>
            </label>

            <label class="auth-field">
                <span>确认密码</span>
                <input type="password" name="password_confirm" placeholder="再次输入新密码" minlength="6" autocomplete="new-password" required>
            </label>

            <p class="auth-error" data-auth-error hidden></p>

            <button class="auth-submit" type="submit">重置密码</button>

            <div class="auth-switch">想起密码了？<a href="#" data-auth-tab="login">返回登录</a></div>
        </form>
    </div>
</div>
