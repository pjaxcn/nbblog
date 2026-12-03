<?php
/**
 * 后台分类管理
 *
 * @var array $categories
 * @var array|null $edit
 */
$isEdit = $edit !== null;
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
?>
<div class="page-head">
    <div>
        <h2>分类管理</h2>
        <p>共 <?= count($categories) ?> 个分类 · 删除分类时其下内容会归入「未分类」</p>
    </div>
</div>

<div class="split-2">
    <div class="panel-card">
        <div class="panel-card__head">
            <h3>全部分类</h3>
            <?php if ($isEdit): ?>
                <a class="link-btn" href="<?= url('/admin/categories') ?>">取消编辑</a>
            <?php endif; ?>
        </div>

        <?php if ($categories === []): ?>
            <div class="empty"><?= $icon('i-tag') ?>还没有分类，先在右侧创建。</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>名称</th>
                        <th>别名</th>
                        <th>描述</th>
                        <th class="num">内容</th>
                        <th class="num">排序</th>
                        <th>状态</th>
                        <th class="actions">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($categories as $category): ?>
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <a href="<?= url('/admin/categories?id=' . $category['id']) ?>"><?= e($category['name']) ?></a>
                                </div>
                            </td>
                            <td class="muted">/<?= e($category['slug']) ?></td>
                            <td class="muted"><?= e(\Nb\Core\Str::limit((string) $category['description'], 36, '')) ?></td>
                            <td class="num"><?= (int) $category['count'] ?></td>
                            <td class="num"><?= (int) $category['sort'] ?></td>
                            <td>
                                <button class="switch<?= (int) $category['status'] === 1 ? ' on' : '' ?>" type="button"
                                        data-cat-toggle="<?= (int) $category['id'] ?>"
                                        title="点击切换显示 / 隐藏"></button>
                            </td>
                            <td class="actions">
                                <div class="row-actions">
                                    <a class="link-btn" href="<?= url('/admin/categories?id=' . $category['id']) ?>">编辑</a>
                                    <a class="link-btn" href="<?= e($category['url']) ?>" target="_blank" rel="noopener">查看</a>
                                    <form class="inline-form" method="post" action="<?= url('/admin/categories/delete') ?>"
                                          data-confirm="删除分类「<?= e($category['name']) ?>」？其下内容会变为未分类。">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                                        <button class="link-btn is-danger" type="submit">删除</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="panel-card">
        <div class="panel-card__head">
            <h3><?= $isEdit ? '编辑分类' : '新建分类' ?></h3>
        </div>
        <div class="panel-card__body">
            <form method="post" action="<?= url('/admin/categories/save') ?>" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

                <div class="form-row">
                    <label class="form-label">名称 <i>*</i></label>
                    <input class="input form-control" type="text" name="name" maxlength="50" required
                           value="<?= e((string) ($edit['name'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">别名（URL）</label>
                    <input class="input form-control" type="text" name="slug" maxlength="80"
                           placeholder="留空自动生成" value="<?= e((string) ($edit['slug'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">描述</label>
                    <input class="input form-control" type="text" name="description" maxlength="255"
                           value="<?= e((string) ($edit['description'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">排序</label>
                    <input class="input form-control" type="number" name="sort" value="<?= (int) ($edit['sort'] ?? 0) ?>">
                    <p class="form-hint">数字小的排前面</p>
                </div>

                <div class="form-row">
                    <label class="form-label">状态</label>
                    <select class="select form-control" name="status">
                        <option value="1" <?= (int) ($edit['status'] ?? 1) === 1 ? 'selected' : '' ?>>显示</option>
                        <option value="0" <?= (int) ($edit['status'] ?? 1) === 0 ? 'selected' : '' ?>>隐藏</option>
                    </select>
                </div>

                <button class="btn btn-primary btn-block" type="submit"><?= $isEdit ? '保存修改' : '创建分类' ?></button>
            </form>
        </div>
    </div>
</div>
