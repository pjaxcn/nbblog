<?php
/**
 * 评论区（挂在详情页 article 内部）
 *
 * @var array $item
 * @var array $comments 两层评论树
 */
$currentUser = auth_user();
$count       = (int) ($comment_count ?? $item['comments'] ?? 0);
$audit       = (string) setting('comment.audit', '1') === '1';
$enabled     = (string) setting('comment.enabled', '1') === '1';
$allowGuest  = (string) setting('comment.allow_guest', '1') === '1';
$backUrl     = '/' . (($item['type'] ?? 'note') === 'post' ? 'post' : 'note') . '/' . $item['slug'];
?>
<section id="comments" style="padding:20px 28px 26px">
    <div class="between mb-12">
        <h3 style="font-size:14.5px;font-weight:600;margin:0">评论 <span class="faint small"><?= $count ?></span></h3>
        <span class="small faint">最新在前</span>
    </div>

    <?php if (!$enabled): ?>
        <div class="empty" style="padding:22px 0">本站已关闭评论。</div>
    <?php elseif (!$allowGuest && $currentUser === null): ?>
        <div class="empty" style="padding:22px 0">
            <a href="#" data-auth-open="login">登录</a> 后即可评论
        </div>
    <?php else: ?>
        <form id="comment-form" class="card panel" style="background:var(--surface-2);box-shadow:none;margin-bottom:16px"
              method="post" action="<?= url('/comment') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="content_id" value="<?= (int) $item['id'] ?>">
            <input type="hidden" name="back" value="<?= e($backUrl) ?>">
            <input type="hidden" name="parent_id" value="0" data-reply-parent>

            <div id="reply-hint" data-reply-hint hidden
                 style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;padding:7px 12px;background:var(--brand-soft);border-radius:var(--r-sm)">
                <span class="small" style="color:var(--brand)">正在回复 <b data-reply-name></b></span>
                <button class="link-btn" type="button" data-reply-cancel>取消</button>
            </div>

            <?php if ($currentUser === null): ?>
                <div class="grid-2" style="gap:10px;margin-bottom:10px">
                    <input class="input form-control" name="nickname" maxlength="50" placeholder="昵称（必填）" required>
                    <input class="input form-control" name="email" type="email" maxlength="120" placeholder="邮箱（必填，不公开）" required>
                </div>
            <?php else: ?>
                <p class="tiny faint" style="margin:0 0 10px">
                    以 <strong><?= e((string) ($currentUser['nickname'] !== '' ? $currentUser['nickname'] : $currentUser['username'])) ?></strong> 的身份评论
                </p>
            <?php endif; ?>

            <textarea class="textarea form-control" name="content" rows="3" maxlength="1000"
                      placeholder="说点什么…（支持换行）" style="background:var(--surface)" required></textarea>

            <?php /* 表情：点按钮展开，点某个 emoji 就插到光标处 */ ?>
            <div class="comment-tools">
                <button class="comment-tool" type="button" data-emoji-toggle aria-expanded="false">😊 表情</button>
                <span class="tiny faint">支持直接粘贴 emoji</span>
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
                    <span class="tiny faint">
                        <?= (int) $captcha['a'] ?> + <?= (int) $captcha['b'] ?> = ?
                    </span>
                    <input class="input form-control" name="captcha" inputmode="numeric" maxlength="3"
                           autocomplete="off" placeholder="填答案" required>
                </div>
            <?php endif; ?>

            <div class="between mt-8">
                <span class="tiny faint"><?= $audit ? '评论需要审核后展示' : '友善发言，共建良好氛围' ?></span>
                <button class="btn btn-primary btn-sm" type="submit">发表评论</button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($comments === []): ?>
        <div class="empty" style="padding:26px 0">还没有评论，来说两句？</div>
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
                                            <div class="comment-actions">
                                                <button type="button" class="link-btn" data-reply
                                                        data-parent="<?= (int) $comment['id'] ?>"
                                                        data-name="<?= e($reply['nickname']) ?>">回复</button>
                                            </div>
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
</section>
