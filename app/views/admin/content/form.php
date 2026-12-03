<?php
/**
 * 后台内容编辑
 *
 * @var array|null $item
 * @var array $categories
 */
$isEdit = $item !== null;
// 新建文章默认直接发布
$status = (string) ($item['status'] ?? 'publish');

$publishedValue = '';
if ($isEdit && !empty($item['published_at'])) {
    $time           = strtotime((string) $item['published_at']);
    $publishedValue = $time === false ? '' : date('Y-m-d\TH:i', $time);
}

$statusOptions = [
    'draft'   => '草稿',
    'pending' => '待审核',
    'publish' => '发布',
    'private' => '私密',
];

$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2><?= $isEdit ? '编辑内容' : '新建内容' ?></h2>
        <p><?= $isEdit ? '修改后记得点击右侧「保存」' : '支持 Markdown 语法，图片可用外链或上传后的地址' ?></p>
    </div>
    <a class="btn btn-sm btn-ghost" href="<?= url('/admin/contents') ?>"><?= $icon('i-chevron') ?>返回列表</a>
</div>

<form method="post" action="<?= url('/admin/contents/save') ?>" class="edit-grid" autocomplete="off"
      data-content-type="<?= e((string) ($item['type'] ?? 'post')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $isEdit ? (int) $item['id'] : 0 ?>">

    <div>
        <div class="panel-card md-editor">
            <div class="panel-card__body" style="padding:14px 18px 0">
                <input class="edit-title" type="text" name="title" maxlength="200" required autofocus
                       placeholder="请输入标题" value="<?= e((string) ($item['title'] ?? '')) ?>">
            </div>

            <div class="md-bar">
                <span class="md-bar__label">正文（Markdown）</span>

                <div class="md-tools">
                    <button class="md-tool" type="button" data-md-insert="bold" title="加粗（Ctrl+B）"><b>B</b></button>
                    <button class="md-tool" type="button" data-md-insert="italic" title="斜体（Ctrl+I）"><i>I</i></button>
                    <button class="md-tool" type="button" data-md-insert="strike" title="删除线"><s>S</s></button>
                    <button class="md-tool" type="button" data-md-insert="code" title="行内代码（Ctrl+`）">&lt;/&gt;</button>

                    <span class="md-sep"></span>

                    <button class="md-tool" type="button" data-md-insert="h1" title="一级标题">H1</button>
                    <button class="md-tool" type="button" data-md-insert="h2" title="二级标题">H2</button>
                    <button class="md-tool" type="button" data-md-insert="h3" title="三级标题">H3</button>
                    <button class="md-tool" type="button" data-md-insert="quote" title="引用">❝</button>

                    <span class="md-sep"></span>

                    <button class="md-tool" type="button" data-md-insert="ul" title="无序列表">•</button>
                    <button class="md-tool" type="button" data-md-insert="ol" title="有序列表">1.</button>
                    <button class="md-tool" type="button" data-md-insert="task" title="任务列表">☑</button>
                    <button class="md-tool" type="button" data-md-insert="table" title="插入表格">▦</button>
                    <button class="md-tool" type="button" data-md-insert="hr" title="分隔线">―</button>
                    <button class="md-tool" type="button" data-md-insert="codeblock" title="代码块">{ }</button>

                    <span class="md-sep"></span>

                    <button class="md-tool" type="button" data-md-insert="image" title="上传图片">
                        <svg class="icon icon-sm" aria-hidden="true"><use href="<?= admin_asset('icons.svg') ?>#i-image"></use></svg>
                    </button>
                    <button class="md-tool" type="button" data-md-insert="link" title="插入链接（Ctrl+K）">
                        <svg class="icon icon-sm" aria-hidden="true"><use href="<?= admin_asset('icons.svg') ?>#i-link"></use></svg>
                    </button>

                    <span class="md-sep"></span>

                    <button class="md-tool" type="button" data-md-focus title="专注模式（Ctrl+Shift+F）">⛶</button>
                    <button class="md-tool" type="button" data-md-help title="快捷键与语法速查">?</button>
                </div>

                <span class="md-count"><b data-md-count>0</b> 字</span>
            </div>

            <textarea class="md-area" name="content" rows="22" data-md-area
                      placeholder="# 标题&#10;&#10;正文内容…"><?= e((string) ($item['content'] ?? '')) ?></textarea>

            <div class="md-foot">
                <span class="tiny faint">点工具栏的图片图标可直接上传图片并插入正文</span>

                <div class="row" style="gap:8px">
                    <button class="btn btn-sm" type="button" data-md-preview>预览</button>
                    <button class="btn btn-sm btn-primary" type="submit">保存</button>
                </div>
            </div>
        </div>

        <?php /* 编辑器扩展点：插件可在此替换摘要上方的正文编辑器（如 TinyMCE） */ ?>
        <?= hook('admin.content.editor', ['item' => $item, 'isEdit' => $isEdit]) ?>

        <div class="md-preview" data-md-preview-modal hidden>
            <div class="md-preview__mask" data-md-preview-close></div>
            <div class="md-preview__body">
                <div class="md-preview__head">
                    <span>预览</span>
                    <button class="icon-btn" type="button" data-md-preview-close aria-label="关闭">
                        <?= $icon('i-x') ?>
                    </button>
                </div>
                <div class="md-preview__content prose" data-md-preview-content></div>
            </div>
        </div>

        <div class="panel-card">
            <div class="panel-card__head"><h3>摘要</h3></div>
            <div class="panel-card__body">
                <div class="form-row" style="margin-bottom:0">
                    <textarea class="textarea form-control" name="excerpt" rows="3" maxlength="500"
                              placeholder="留空自动截取正文前 120 字"><?= e((string) ($item['excerpt'] ?? '')) ?></textarea>
                    <p class="form-hint">显示在列表卡片与搜索结果中</p>
                </div>
            </div>
        </div>
    </div>

    <aside>
        <div class="panel-card">
            <div class="panel-card__head"><h3>发布设置</h3></div>
            <div class="side-panel">
                <div class="form-row">
                    <label class="form-label">状态</label>
                    <select class="select form-control" name="status">
                        <?php foreach ($statusOptions as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $status === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <label class="form-label">分类</label>
                    <select class="select form-control" name="category_id">
                        <option value="0">未分类</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= (int) ($item['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '' ?>>
                                <?= e($category['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($categories === []): ?>
                        <p class="form-hint">还没有分类，可在「分类管理」中添加</p>
                    <?php endif; ?>
                </div>

                <div class="form-row">
                    <label class="form-label">话题（逗号分隔）</label>
                    <input class="input form-control" type="text" name="topics" maxlength="200"
                           placeholder="独立开发,ThinkPHP" value="<?= e((string) ($topics_text ?? '')) ?>">
                    <p class="form-hint">多个话题用英文逗号分隔，不存在的会自动创建</p>
                </div>

                <div class="form-row">
                    <label class="form-label">发布时间</label>
                    <input class="input form-control" type="datetime-local" name="published_at" value="<?= e($publishedValue) ?>">
                    <p class="form-hint">留空则发布时取当前时间</p>
                </div>

                <div class="form-row">
                    <label class="form-label">别名（URL）</label>
                    <input class="input form-control" type="text" name="slug" maxlength="200"
                           placeholder="留空自动生成" value="<?= e((string) ($item['slug'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">封面</label>

                    <?php $coverValue = (string) ($item['cover'] ?? ''); ?>

                    <div class="cover-picker" data-cover>
                        <div class="cover-picker__preview" data-cover-preview>
                            <img src="<?= e($coverValue) ?>" alt="" data-cover-img <?= $coverValue === '' ? 'hidden' : '' ?>>
                            <div class="cover-picker__empty" data-cover-empty <?= $coverValue !== '' ? 'hidden' : '' ?>>
                                <svg class="icon" aria-hidden="true"><use href="<?= admin_asset('icons.svg') ?>#i-image"></use></svg>
                                <span>点击上传封面</span>
                                <em>建议 1200×800</em>
                            </div>
                        </div>

                        <div class="row" style="gap:8px;margin-top:10px">
                            <button class="btn btn-sm" type="button" data-cover-upload>上传</button>
                            <a class="btn btn-sm btn-ghost" href="<?= url('/admin/media') ?>" target="_blank" rel="noopener">媒体库</a>
                            <button class="btn btn-sm btn-ghost" type="button" data-cover-clear>清除</button>
                        </div>

                        <input class="input form-control" type="text" name="cover" data-cover-input
                               placeholder="或粘贴图片地址" value="<?= e($coverValue) ?>" style="margin-top:10px">
                        <p class="form-hint">有封面时卡片显示配图，留空则为纯文字</p>

                        <input type="file" accept="image/*" data-cover-file hidden>
                    </div>
                </div>

                <div class="form-row">
                    <label class="form-label">自定义模板</label>
                    <input class="input form-control" type="text" name="template" maxlength="30"
                           placeholder="选填，如 about" value="<?= e((string) ($item['template'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="checkbox-line">
                        <input type="hidden" name="is_top" value="0">
                        <input type="checkbox" name="is_top" value="1" <?= (int) ($item['is_top'] ?? 0) === 1 ? 'checked' : '' ?>>
                        <span>置顶显示</span>
                    </label>
                </div>

                <div class="form-row" style="margin-bottom:18px">
                    <label class="form-label">评论</label>
                    <select class="select form-control" name="allow_comment">
                        <option value="1" <?= (int) ($item['allow_comment'] ?? 1) === 1 ? 'selected' : '' ?>>允许评论</option>
                        <option value="0" <?= (int) ($item['allow_comment'] ?? 1) === 0 ? 'selected' : '' ?>>关闭评论</option>
                    </select>
                </div>

                <button class="btn btn-primary btn-block" type="submit"><?= $icon('i-check') ?>发布 / 保存</button>

                <?php if ($isEdit): ?>
                    <p class="center mt-12">
                        <a class="link-btn" href="<?= e($item['url']) ?>" target="_blank" rel="noopener">查看前台</a>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isEdit): ?>
            <div class="panel-card">
                <div class="panel-card__head"><h3>内容信息</h3></div>
                <div class="panel-card__body">
                    <dl class="kv-list">
                        <dt>浏览</dt><dd><?= (int) $item['views'] ?></dd>
                        <dt>评论</dt><dd><?= (int) $item['comments'] ?></dd>
                        <dt>字数</dt><dd><?= (int) $item['word_count'] ?></dd>
                        <dt>创建</dt><dd><?= e((string) $item['create_time']) ?></dd>
                        <dt>更新</dt><dd><?= e((string) $item['update_time']) ?></dd>
                    </dl>
                </div>
            </div>
        <?php endif; ?>
    </aside>
</form>
