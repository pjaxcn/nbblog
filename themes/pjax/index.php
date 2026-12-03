<?php
/**
 * 首页时间线
 *
 * @var array  $items
 * @var array  $pager
 * @var string $active  '' / post / note
 */
use Nb\Model\ContentModel;

$subtitle = (string) ($site['site.subtitle'] ?? '');
$desc     = (string) ($site['site.description'] ?? '');

$stats = ['posts' => 0, 'notes' => 0, 'total' => 0];

try {
    $stats = ContentModel::stats();
} catch (\Throwable) {
    // 忽略
}

$showCounts = !in_array(theme_option('tabbar_counts', true), [false, 0, '0', ''], true);
$showEditor = !in_array(theme_option('show_editor', true), [false, 0, '0', ''], true);

// 卡片菜单点「编辑」跳过来：?edit={id}，把这条笔记读进发布框
$editNote = null;
$editId   = (int) ($_GET['edit'] ?? 0);

if ($editId > 0 && auth_check()) {
    try {
        $maybe = ContentModel::find($editId);

        if ($maybe !== null
            && ($maybe['type'] ?? '') === 'note'
            && ((int) ($maybe['author_id'] ?? 0) === (int) (auth_user()['id'] ?? 0) || \Nb\Core\Auth::isSuper())) {
            $editNote = $maybe;
        }
    } catch (\Throwable) {
        $editNote = null;
    }
}
?>
<?php if ($showEditor && auth_check()): ?>
    <form class="card editor-box<?= $editNote !== null ? ' is-editing' : '' ?>" id="note-editor" method="post" action="<?= url('/note/publish') ?>"
          data-no-pjax>
        <?= csrf_field() ?>

        <?php if ($editNote !== null): ?>
            <input type="hidden" name="id" value="<?= (int) $editNote['id'] ?>">
            <div class="editor-box__notice">
                正在编辑这条笔记，保存后立即更新
                <a href="<?= url('/') ?>">取消</a>
            </div>
        <?php endif; ?>

        <textarea name="content" rows="2" class="editor-box__input" data-editor-input
                  placeholder="今天想记下点什么？支持 #话题"><?= e((string) ($editNote['content'] ?? '')) ?></textarea>

        <div class="editor-bar">
            <div class="editor-tools">
                <button class="tool" type="button" data-md="emoji" title="插入表情">
                    <svg class="icon icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                        <circle cx="12" cy="12" r="9"/>
                        <path d="M8.6 14.4c.8 1.2 2 1.9 3.4 1.9s2.6-.7 3.4-1.9"/>
                        <circle cx="9" cy="9.6" r=".7" fill="currentColor" stroke="none"/>
                        <circle cx="15" cy="9.6" r=".7" fill="currentColor" stroke="none"/>
                    </svg>
                </button>

                <button class="tool" type="button" data-md="topic" title="插入话题">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-tag"></use></svg>
                </button>

                <button class="tool" type="button" data-md="image" title="插入图片">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-image"></use></svg>
                </button>

                <button class="tool" type="button" data-md="link" title="插入链接">
                    <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-link"></use></svg>
                </button>

                <span class="tiny faint" data-editor-status></span>

                <div class="emoji-pop" data-emoji-pop hidden>
                    <div class="emoji-tabs">
                        <button class="emoji-tab is-active" type="button" data-emoji-group="smile">表情</button>
                        <button class="emoji-tab" type="button" data-emoji-group="gesture">手势</button>
                        <button class="emoji-tab" type="button" data-emoji-group="object">物件</button>
                        <button class="emoji-tab" type="button" data-emoji-group="symbol">符号</button>
                        <button class="emoji-tab" type="button" data-emoji-group="kaomoji">颜文字</button>
                    </div>
                    <div class="emoji-grid" data-emoji-grid></div>
                </div>

                <input type="file" accept="image/*" data-editor-image hidden>
            </div>

            <button class="btn btn-primary btn-sm editor-submit" type="submit">
                <?= $editNote !== null ? '保存修改' : '发布' ?>
            </button>
        </div>
    </form>
<?php else: ?>
    <div class="card" style="padding:12px 16px;display:flex;align-items:center;justify-content:space-between;gap:12px">
        <span class="small muted">登录后可以发布笔记、评论</span>
        <button class="btn btn-sm btn-primary" type="button" data-auth-open="login">
            <?= (string) setting('user.register_enabled', '0') === '1' ? '登录 / 注册' : '登录' ?>
        </button>
    </div>
<?php endif; ?>

<div class="tabbar">
    <a class="tab<?= $active === '' ? ' active' : '' ?>" href="<?= url('/') ?>">
        全部<?php if ($showCounts && (int) ($stats['total'] ?? 0) > 0): ?><span class="count"><?= (int) $stats['total'] ?></span><?php endif; ?>
    </a>
    <a class="tab<?= $active === 'note' ? ' active' : '' ?>" href="<?= url('/') ?>?type=note">
        笔记<?php if ($showCounts && (int) ($stats['notes'] ?? 0) > 0): ?><span class="count"><?= (int) $stats['notes'] ?></span><?php endif; ?>
    </a>
    <a class="tab<?= $active === 'post' ? ' active' : '' ?>" href="<?= url('/') ?>?type=post">
        文章<?php if ($showCounts && (int) ($stats['posts'] ?? 0) > 0): ?><span class="count"><?= (int) $stats['posts'] ?></span><?php endif; ?>
    </a>
</div>

<?php if ($active === '' && $subtitle . $desc !== ''): ?>
    <div class="card" style="padding:12px 18px">
        <span class="small muted"><?= e($subtitle !== '' ? $subtitle : $desc) ?></span>
    </div>
<?php endif; ?>

<?php if ($items === []): ?>
    <div class="card" style="padding:34px;text-align:center">
        <h2 style="font-size:18px;margin:0 0 6px">还没有内容</h2>
        <p class="muted small" style="margin:0 0 14px">登录后台发布第一篇，或导入旧站数据后再来看看。</p>
        <a class="btn btn-sm btn-primary" href="<?= url('/admin/login') ?>">去后台发布</a>
    </div>
<?php endif; ?>

<?php foreach ($items as $item): ?>
    <?= partial('card', ['item' => $item]) ?>
<?php endforeach; ?>

<?= partial('pager', ['pager' => $pager]) ?>
