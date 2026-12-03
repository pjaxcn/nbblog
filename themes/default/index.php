<?php
/**
 * 首页列表
 *
 * @var array  $site
 * @var array  $items
 * @var array  $pager
 * @var string $active  当前筛选：'' / post / note
 */
use Nb\Model\ContentModel;

$siteName = (string) ($site['site.name'] ?? 'nbblog');
$subtitle = (string) ($site['site.subtitle'] ?? '');
$desc     = (string) ($site['site.description'] ?? '');

$showEditor = !in_array(theme_option('show_editor', true), [false, 0, '0', ''], true);

// ?edit={id}：把已有笔记读进发布框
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
<section class="hero">
    <h1><?= e($siteName) ?></h1>
    <p class="hero-sub"><?= e($subtitle !== '' ? $subtitle : $desc) ?></p>

    <div class="tabs">
        <a class="tab<?= $active === '' ? ' is-active' : '' ?>" href="<?= url('/') ?>">全部</a>
        <a class="tab<?= $active === 'post' ? ' is-active' : '' ?>" href="<?= url('/') ?>?type=post">文章</a>
        <a class="tab<?= $active === 'note' ? ' is-active' : '' ?>" href="<?= url('/') ?>?type=note">笔记</a>
    </div>
</section>

<div class="layout">
    <div class="layout-main">
        <?php if ($showEditor && auth_check()): ?>
            <form class="card editor-box<?= $editNote !== null ? ' is-editing' : '' ?>" id="note-editor"
                  method="post" action="<?= url('/note/publish') ?>" data-no-pjax>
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
                        <button class="tool" type="button" data-md="emoji" title="插入表情">☺</button>
                        <button class="tool" type="button" data-md="topic" title="插入话题">#</button>
                        <button class="tool" type="button" data-md="image" title="插入图片">▣</button>
                        <button class="tool" type="button" data-md="link" title="插入链接">↗</button>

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
                        <span class="tiny muted" data-editor-status></span>
                    </div>

                    <button class="btn btn-primary btn-sm editor-submit" type="submit">
                        <?= $editNote !== null ? '保存修改' : '发布' ?>
                    </button>
                </div>
            </form>
        <?php elseif ($showEditor): ?>
            <div class="card editor-guest">
                <span class="muted">登录后可以发布笔记、评论</span>
                <button class="btn btn-primary btn-sm" type="button" data-auth-open="login">登录 / 注册</button>
            </div>
        <?php endif; ?>

        <div class="post-list">
            <?php if ($items === []): ?>
                <div class="card empty">
                    <h2>还没有内容</h2>
                    <p class="muted">登录后台发布第一篇文章，或导入旧站数据后再回来看看。</p>
                    <a class="btn btn-primary btn-sm" href="<?= url('/admin/login') ?>">去后台发布</a>
                </div>
            <?php endif; ?>

            <?php foreach ($items as $item): ?>
                <?= partial('card', ['item' => $item]) ?>
            <?php endforeach; ?>
        </div>

        <?= partial('pager', ['pager' => $pager]) ?>
    </div>

    <?= partial('sidebar') ?>
</div>
