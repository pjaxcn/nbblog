<?php
/**
 * 个人中心
 *
 * @var array  $me
 * @var array  $comments
 * @var string $joined
 */
$initial = mb_substr((string) ($me['nickname'] !== '' ? $me['nickname'] : $me['username']), 0, 1);
?>
<div class="page-head">
    <h1>个人中心</h1>
    <p class="muted">管理你的资料、密码与评论</p>
</div>

<div class="layout">
    <div class="layout-main">
        <div class="card">
            <h2>资料设置</h2>
            <form method="post" action="<?= url('/me/profile') ?>" autocomplete="off">
                <?= csrf_field() ?>
                <div class="grid grid-2">
                    <label class="field">
                        <span class="field-label">昵称</span>
                        <input class="input" type="text" name="nickname" value="<?= e((string) $me['nickname']) ?>" maxlength="50" required>
                    </label>
                    <label class="field">
                        <span class="field-label">邮箱</span>
                        <input class="input" type="email" name="email" value="<?= e((string) $me['email']) ?>" maxlength="120" required>
                    </label>
                </div>
                <div class="field">
                    <span class="field-label">头像（可上传，也可直接贴外链）</span>

                    <div class="me-avatar" data-avatar>
                        <span class="me-avatar__preview" data-avatar-preview>
                            <?php if ((string) $me['avatar'] !== ''): ?>
                                <img src="<?= e((string) $me['avatar']) ?>" alt="" data-avatar-img>
                            <?php else: ?>
                                <span class="me-avatar__empty" data-avatar-empty><?= e(mb_substr((string) $me['nickname'], 0, 1)) ?></span>
                            <?php endif; ?>
                        </span>

                        <div class="me-avatar__body">
                            <input class="input" type="text" name="avatar" value="<?= e((string) $me['avatar']) ?>"
                                   maxlength="255" placeholder="https://… 或点下方上传" data-avatar-input>

                            <div class="me-avatar__actions">
                                <button class="btn btn-sm" type="button" data-avatar-upload>上传图片</button>
                                <button class="btn btn-sm" type="button" data-avatar-clear>清除</button>
                                <span class="me-avatar__tip" data-avatar-tip hidden></span>
                            </div>
                        </div>

                        <input type="file" accept="image/*" data-avatar-file hidden>
                    </div>
                </div>
                <label class="field">
                    <span class="field-label">一句话简介</span>
                    <input class="input" type="text" name="bio" value="<?= e((string) $me['bio']) ?>" maxlength="255">
                </label>
                <button class="btn btn-primary" type="submit">保存资料</button>
            </form>
        </div>

        <div class="card">
            <h2>修改密码</h2>
            <form method="post" action="<?= url('/me/password') ?>" autocomplete="off">
                <?= csrf_field() ?>
                <div class="grid grid-3">
                    <label class="field">
                        <span class="field-label">当前密码</span>
                        <input class="input" type="password" name="current_password" required>
                    </label>
                    <label class="field">
                        <span class="field-label">新密码</span>
                        <input class="input" type="password" name="new_password" required>
                    </label>
                    <label class="field">
                        <span class="field-label">确认新密码</span>
                        <input class="input" type="password" name="confirm_password" required>
                    </label>
                </div>
                <button class="btn" type="submit">更新密码</button>
                <span class="muted">修改后其他设备需要重新登录</span>
            </form>
        </div>

        <?php if (($oauth ?? []) !== []): ?>
            <div class="card">
                <h2>第三方账号</h2>
                <p class="muted tiny" style="margin:-6px 0 12px">绑定后可以直接用对应平台登录这个账号</p>

                <ul class="me-bind">
                    <?php foreach ($oauth as $provider => $info): ?>
                        <li class="me-bind__item">
                            <span class="me-bind__icon me-bind__icon--<?= e($provider) ?>">
                                <?php if ($provider === 'qq'): ?>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2c3.2 0 5.6 2.4 5.6 5.6 0 .9-.1 1.8-.4 2.6 1.2 1.6 2.3 3.6 2.6 5.1.2 1-.1 1.6-.7 1.6-.5 0-1-.5-1.6-1.3.2.9.3 1.7.3 2.3 0 1.5-.8 2.4-2 2.9.5.4.8.9.8 1.4 0 .9-1.1 1.5-2.6 1.5-1 0-1.9-.3-2.5-.8-.3.1-.9.2-1.5.2s-1.2-.1-1.5-.2c-.6.5-1.5.8-2.5.8-1.5 0-2.6-.6-2.6-1.5 0-.5.3-1 .8-1.4-1.2-.5-2-1.4-2-2.9 0-.6.1-1.4.3-2.3-.6.8-1.1 1.3-1.6 1.3-.6 0-.9-.6-.7-1.6.3-1.5 1.4-3.5 2.6-5.1-.3-.8-.4-1.7-.4-2.6C6.4 4.4 8.8 2 12 2z"/></svg>
                                <?php elseif ($provider === 'wechat'): ?>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M8.7 3C4.9 3 1.8 5.6 1.8 8.8c0 1.8 1 3.4 2.6 4.5l-.7 2.1 2.4-1.2c.8.2 1.7.4 2.6.4h.6a5 5 0 0 1-.2-1.4c0-3 2.9-5.5 6.5-5.5h.6C15.5 5 12.4 3 8.7 3zm-2.3 3.4a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8zm4.6 0a.9.9 0 1 1 0 1.8.9.9 0 0 1 0-1.8z"/><path fill="currentColor" d="M22.2 13.3c0-2.7-2.7-4.9-6-4.9s-6 2.2-6 4.9 2.7 4.9 6 4.9c.7 0 1.4-.1 2-.3l2 1-.5-1.7c1.5-.9 2.5-2.3 2.5-3.9zm-8-1.2a.8.8 0 1 1 0 1.6.8.8 0 0 1 0-1.6zm4 0a.8.8 0 1 1 0 1.6.8.8 0 0 1 0-1.6z"/></svg>
                                <?php else: ?>
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2C6.5 2 2 6.6 2 12.2c0 4.5 2.9 8.3 6.8 9.7.5.1.7-.2.7-.5v-1.9c-2.8.6-3.4-1.2-3.4-1.2-.5-1.2-1.1-1.5-1.1-1.5-.9-.6.1-.6.1-.6 1 .1 1.5 1 1.5 1 .9 1.6 2.4 1.1 3 .9.1-.7.4-1.1.6-1.4-2.2-.3-4.6-1.1-4.6-5 0-1.1.4-2 1-2.7-.1-.3-.4-1.3.1-2.7 0 0 .8-.3 2.7 1a9.3 9.3 0 0 1 5 0c1.9-1.3 2.7-1 2.7-1 .5 1.4.2 2.4.1 2.7.6.7 1 1.6 1 2.7 0 3.9-2.3 4.7-4.6 5 .4.3.7 1 .7 2v3c0 .3.2.6.7.5A10.2 10.2 0 0 0 22 12.2C22 6.6 17.5 2 12 2z"/></svg>
                                <?php endif; ?>
                            </span>

                            <span class="me-bind__body">
                                <strong><?= e((string) $info['name']) ?></strong>
                                <span class="muted tiny" data-oauth-state>
                                    <?php if ($info['bound']): ?>
                                        已绑定<?= $info['nickname'] !== '' ? '：' . e((string) $info['nickname']) : '' ?>
                                        <?= $info['time'] !== '' ? ' · ' . e(substr((string) $info['time'], 0, 10)) : '' ?>
                                    <?php else: ?>
                                        未绑定
                                    <?php endif; ?>
                                </span>
                            </span>

                            <?php /* 解绑走 AJAX：成功后这里直接变成「绑定」按钮 */ ?>
                            <span class="me-bind__act"
                                  data-oauth-act
                                  data-provider="<?= e((string) $provider) ?>"
                                  data-name="<?= e((string) $info['name']) ?>"
                                  data-bound="<?= $info['bound'] ? '1' : '0' ?>">
                                <?php if ($info['bound']): ?>
                                    <button class="btn btn-sm" type="button" data-oauth-unbind>解绑</button>
                                <?php else: ?>
                                    <a class="btn btn-sm btn-primary" href="<?= url('/auth/' . $provider) ?>?bind=1">绑定</a>
                                <?php endif; ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>我的收藏 <span class="muted"><?= count($favorites ?? []) ?></span></h2>

            <?php if (($favorites ?? []) === []): ?>
                <p class="muted">还没有收藏内容，在卡片上点「收藏」即可。</p>
            <?php else: ?>
                <ul class="my-comments">
                    <?php foreach ($favorites as $favorite): ?>
                        <li>
                            <div class="my-comments__head">
                                <?php if (($favorite['type'] ?? 'note') === 'post'): ?>
                                    <a href="<?= e($favorite['url']) ?>"><?= e($favorite['title']) ?></a>
                                <?php else: ?>
                                    <span><?= e($favorite['title']) ?></span>
                                <?php endif; ?>
                                <span class="chip"><?= e($favorite['type_label']) ?></span>
                                <span class="muted">收藏于 <?= e($favorite['date']) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>我的点赞 <span class="muted"><?= count($likes ?? []) ?></span></h2>

            <?php if (($likes ?? []) === []): ?>
                <p class="muted">还没有点赞内容，在卡片上点「♡」即可。</p>
            <?php else: ?>
                <ul class="my-comments">
                    <?php foreach ($likes as $like): ?>
                        <li>
                            <div class="my-comments__head">
                                <?php if (($like['type'] ?? 'note') === 'post'): ?>
                                    <a href="<?= e($like['url']) ?>"><?= e($like['title']) ?></a>
                                <?php else: ?>
                                    <span><?= e($like['title']) ?></span>
                                <?php endif; ?>
                                <span class="chip"><?= e($like['type_label']) ?></span>
                                <span class="muted">点赞于 <?= e($like['date']) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>我的评论 <span class="muted"><?= count($comments) ?></span></h2>

            <?php if ($comments === []): ?>
                <p class="muted">还没有发表过评论。</p>
            <?php else: ?>
                <ul class="my-comments">
                    <?php foreach ($comments as $comment): ?>
                        <li>
                            <div class="my-comments__head">
                                <a href="<?= e($comment['url'] !== '' ? $comment['url'] : '#') ?>"><?= e($comment['title']) ?></a>
                                <span class="muted"><?= e($comment['ago']) ?></span>
                                <?php if ($comment['status'] === 'pending'): ?>
                                    <span class="chip">待审核</span>
                                <?php endif; ?>
                            </div>
                            <p class="my-comments__body"><?= e(\Nb\Core\Str::limit((string) $comment['content'], 90)) ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <aside class="layout-side">
        <div class="card profile-card">
            <div class="profile-avatar">
                <?php if ((string) $me['avatar'] !== ''): ?>
                    <img src="<?= e((string) $me['avatar']) ?>" alt="">
                <?php else: ?>
                    <?= e($initial) ?>
                <?php endif; ?>
            </div>
            <h3 class="profile-name"><?= e((string) ($me['nickname'] !== '' ? $me['nickname'] : $me['username'])) ?></h3>
            <p class="muted profile-desc"><?= e((string) ($me['bio'] !== '' ? $me['bio'] : '这个人很安静，什么都没写。')) ?></p>
            <p class="muted">加入于 <?= e($joined) ?></p>

            <div class="profile-links">
                <?php if (\Nb\Core\Auth::isSuper()): ?>
                    <a class="btn btn-sm" href="<?= url('/admin') ?>">管理后台</a>
                <?php endif; ?>
                <a class="btn btn-sm" href="<?= url('/logout') ?>">退出登录</a>
            </div>
        </div>
    </aside>
</div>
