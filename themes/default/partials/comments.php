<?php
/**
 * 评论区
 *
 * @var array $item  内容
 * @var array $comments 两层评论树
 */
$currentUser = auth_user();
$count       = (int) ($comment_count ?? $item['comments'] ?? 0);
$audit       = (string) setting('comment.audit', '1') === '1';
$enabled     = (string) setting('comment.enabled', '1') === '1';
$allowGuest  = (string) setting('comment.allow_guest', '1') === '1';
?>
<section class="card comments" id="comments">
    <h3 class="comments-title">
        评论 <span class="muted"><?= $count ?></span>
        <span class="muted" style="font-size:12px;font-weight:400">最新在前</span>
    </h3>

    <?php if ($comments === []): ?>
        <p class="muted comments-empty">还没有评论，来说点什么吧。</p>
    <?php else: ?>
        <ul class="comment-list">
            <?php foreach ($comments as $comment): ?>
                <li class="comment">
                    <div class="comment-avatar">
                        <?php if (($comment['avatar'] ?? '') !== ''): ?>
                            <img src="<?= e($comment['avatar']) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <?= e($comment['initial']) ?>
                        <?php endif; ?>
                    </div>
                    <div class="comment-main">
                        <div class="comment-head">
                            <?php if (($comment['website'] ?? '') !== ''): ?>
                                <a class="comment-name" href="<?= e($comment['website']) ?>" target="_blank" rel="nofollow noopener"><?= e($comment['nickname']) ?></a>
                            <?php else: ?>
                                <strong class="comment-name"><?= e($comment['nickname']) ?></strong>
                            <?php endif; ?>
                            <time class="muted"><?= e($comment['ago']) ?></time>
                        </div>
                        <div class="comment-body"><?= nl2br(e($comment['content'])) ?></div>
                        <div class="comment-actions">
                            <button type="button" class="link-btn" data-reply
                                    data-parent="<?= (int) $comment['id'] ?>"
                                    data-name="<?= e($comment['nickname']) ?>">回复</button>
                        </div>

                        <?php if ($comment['replies'] !== []): ?>
                            <ul class="comment-replies">
                                <?php foreach ($comment['replies'] as $reply): ?>
                                    <li class="comment">
                                        <div class="comment-avatar is-sm">
                                            <?php if (($reply['avatar'] ?? '') !== ''): ?>
                                                <img src="<?= e($reply['avatar']) ?>" alt="" loading="lazy">
                                            <?php else: ?>
                                                <?= e($reply['initial']) ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="comment-main">
                                            <div class="comment-head">
                                                <strong class="comment-name"><?= e($reply['nickname']) ?></strong>
                                                <time class="muted"><?= e($reply['ago']) ?></time>
                                            </div>
                                            <div class="comment-body"><?= nl2br(e($reply['content'])) ?></div>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if (!$enabled): ?>
        <p class="muted">本站已关闭评论。</p>
    <?php elseif (!$allowGuest && $currentUser === null): ?>
        <p class="muted"><a href="<?= url('/login?next=' . urlencode('/' . ($item['type'] === 'post' ? 'post' : 'note') . '/' . $item['slug'])) ?>">登录</a> 后即可评论。</p>
    <?php else: ?>
        <form class="comment-form" method="post" action="<?= url('/comment') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="content_id" value="<?= (int) $item['id'] ?>">
            <input type="hidden" name="back" value="<?= e('/' . ($item['type'] === 'post' ? 'post' : 'note') . '/' . $item['slug']) ?>">
            <input type="hidden" name="parent_id" value="0" data-reply-parent>

            <div class="reply-hint" data-reply-hint hidden>
                正在回复 <strong data-reply-name></strong>
                <button type="button" class="link-btn" data-reply-cancel>取消</button>
            </div>

            <?php if ($currentUser === null): ?>
                <div class="comment-fields">
                    <label class="field">
                        <span class="field-label">昵称</span>
                        <input class="input" type="text" name="nickname" maxlength="50" required>
                    </label>
                    <label class="field">
                        <span class="field-label">邮箱（不公开）</span>
                        <input class="input" type="email" name="email" maxlength="120">
                    </label>
                    <label class="field">
                        <span class="field-label">网站（选填）</span>
                        <input class="input" type="text" name="website" maxlength="120">
                    </label>
                </div>
            <?php else: ?>
                <p class="muted comment-as">以 <strong><?= e((string) ($currentUser['nickname'] !== '' ? $currentUser['nickname'] : $currentUser['username'])) ?></strong> 的身份评论</p>
            <?php endif; ?>

            <label class="field">
                <span class="field-label">评论内容</span>
                <textarea class="input" name="content" rows="4" maxlength="1000" required placeholder="友善地留下你的看法…"></textarea>
            </label>

            <?php /* 表情：点按钮展开，点某个 emoji 就插到光标处 */ ?>
            <div class="comment-tools">
                <button class="comment-tool" type="button" data-emoji-toggle aria-expanded="false">😊 表情</button>
                <span class="muted" style="font-size:12px">支持直接粘贴 emoji</span>
            </div>

            <div class="emoji-panel" data-emoji-panel hidden>
                <?php foreach (comment_emoji_groups() as $group => $list): ?>
                    <div class="emoji-panel__group">
                        <span class="emoji-panel__title"><?= e($group) ?></span>
                        <div class="emoji-panel__grid">
                            <?php foreach ($list as $emoji): ?>
                                <button class="emoji-item" type="button" data-emoji="<?= e($emoji) ?>"><?= e($emoji) ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php /* 算术验证：后台「评论 → 评论验证」开启后才有 */ ?>
            <?php if (comment_verify_mode() === 'math'): ?>
                <?php $captcha = comment_captcha(); ?>
                <div class="comment-captcha">
                    <span class="muted" style="font-size:12px">
                        <?= (int) $captcha['a'] ?> + <?= (int) $captcha['b'] ?> = ?
                    </span>
                    <input class="input" name="captcha" inputmode="numeric" maxlength="3"
                           autocomplete="off" placeholder="填答案" required>
                </div>
            <?php endif; ?>

            <div class="comment-submit">
                <button class="btn btn-primary" type="submit">发表评论</button>
                <?php if ($audit): ?>
                    <span class="muted">评论需审核后显示</span>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</section>
