<?php
/**
 * 后台独立页面编辑
 *
 * @var array|null $item
 */
$isEdit = $item !== null;
$status = (string) ($item['status'] ?? 'publish');

$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2><?= $isEdit ? '编辑页面' : '新建页面' ?></h2>
        <p>支持 Markdown，保存后可通过 /别名 访问</p>
    </div>
    <a class="btn btn-sm btn-ghost" href="<?= url('/admin/pages') ?>"><?= $icon('i-chevron') ?>返回列表</a>
</div>

<form method="post" action="<?= url('/admin/pages/save') ?>" class="edit-grid" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $isEdit ? (int) $item['id'] : 0 ?>">

    <div>
        <div class="panel-card">
            <div class="panel-card__body" style="padding:14px 18px 0">
                <input class="edit-title" type="text" name="title" maxlength="120" required autofocus
                       placeholder="页面标题，如：关于本站" value="<?= e((string) ($item['title'] ?? '')) ?>">
            </div>
            <div class="toolbar">
                <span class="faint tiny">Markdown：# 标题 · **粗体** · `代码` · 列表 · 表格 · 链接</span>
            </div>
            <textarea class="edit-area code" name="content" rows="22"
                      placeholder="页面正文…"><?= e((string) ($item['content'] ?? '')) ?></textarea>
        </div>

        <div class="panel-card">
            <div class="panel-card__head"><h3>SEO</h3></div>
            <div class="panel-card__body">
                <div class="form-row">
                    <label class="form-label">SEO 标题</label>
                    <input class="input form-control" type="text" name="seo_title" maxlength="200"
                           placeholder="留空使用页面标题" value="<?= e((string) ($item['seo_title'] ?? '')) ?>">
                </div>
                <div class="form-row" style="margin-bottom:0">
                    <label class="form-label">SEO 描述</label>
                    <textarea class="textarea form-control" name="seo_description" rows="2" maxlength="255"
                              placeholder="显示在页面顶部与搜索结果中"><?= e((string) ($item['seo_description'] ?? '')) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <aside>
        <div class="panel-card">
            <div class="panel-card__head"><h3>页面设置</h3></div>
            <div class="side-panel">
                <div class="form-row">
                    <label class="form-label">状态</label>
                    <select class="select form-control" name="status">
                        <option value="publish" <?= $status === 'publish' ? 'selected' : '' ?>>已发布</option>
                        <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>草稿</option>
                        <option value="private" <?= $status === 'private' ? 'selected' : '' ?>>私密</option>
                    </select>
                </div>

                <div class="form-row">
                    <label class="form-label">别名（URL）</label>
                    <input class="input form-control" type="text" name="slug" maxlength="120"
                           placeholder="留空自动生成，如 about" value="<?= e((string) ($item['slug'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">排序</label>
                    <input class="input form-control" type="number" name="sort"
                           value="<?= (int) ($item['sort'] ?? 0) ?>" style="max-width:120px">
                    <p class="form-hint">数字小的排前面</p>
                </div>

                <div class="form-row">
                    <label class="form-label">图标</label>
                    <input class="input form-control" type="text" name="icon" maxlength="30"
                           placeholder="选填，如 doc / link / mail" value="<?= e((string) ($item['icon'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">页面模板</label>
                    <select class="select form-control" name="template">
                        <?php foreach (($pageTemplates ?? ['default' => '默认页面']) as $tplKey => $tplLabel): ?>
                            <option value="<?= e((string) $tplKey) ?>"
                                <?= (string) ($item['template'] ?? 'default') === (string) $tplKey ? 'selected' : '' ?>>
                                <?= e((string) $tplLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-hint">选项由当前主题提供；主题没有对应模板时按默认页面渲染</p>
                </div>

                <div class="form-row">
                    <label class="checkbox-line">
                        <input type="hidden" name="in_nav" value="0">
                        <input type="checkbox" name="in_nav" value="1" <?= (int) ($item['in_nav'] ?? 1) === 1 ? 'checked' : '' ?>>
                        <span>在前台导航显示</span>
                    </label>
                </div>

                <button class="btn btn-primary btn-block" type="submit"><?= $icon('i-check') ?>保存页面</button>

                <?php if ($isEdit): ?>
                    <p class="center mt-12">
                        <a class="link-btn" href="<?= url('/' . $item['slug']) ?>" target="_blank" rel="noopener">查看页面</a>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isEdit): ?>
            <div class="panel-card">
                <div class="panel-card__head"><h3>页面信息</h3></div>
                <div class="panel-card__body">
                    <dl class="kv-list">
                        <dt>浏览</dt><dd><?= (int) $item['views'] ?></dd>
                        <dt>创建</dt><dd><?= e((string) $item['create_time']) ?></dd>
                        <dt>更新</dt><dd><?= e((string) $item['update_time']) ?></dd>
                    </dl>
                </div>
            </div>
        <?php endif; ?>
    </aside>
</form>
