<?php
/**
 * 后台友情链接
 *
 * @var array $items
 */
$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$pending = array_values(array_filter($items, static fn (array $row): bool => (int) $row['status'] === 0));
?>
<div class="page-head">
    <div>
        <h2>友情链接</h2>
        <p>共 <?= count($items) ?> 条<?= $pending !== [] ? '，待审核 ' . count($pending) . ' 条' : '' ?> · 通过后前台 /links 立即可见</p>
    </div>
</div>

<div class="panel-card">
    <div class="panel-card__head">
        <h3 data-link-form-title>添加友链</h3>
        <span class="faint tiny">名称与链接必填</span>
    </div>
    <div class="panel-card__body">
        <form method="post" action="<?= url('/admin/links/save') ?>" data-link-form>
            <?= csrf_field() ?>
            <?php /* 编辑时由列表里的「编辑」按钮填进来；0 表示新增 */ ?>
            <input type="hidden" name="id" value="0" data-link-id>
            <div class="form-row">
                <label class="form-label">站点名称</label>
                <input class="input form-control" type="text" name="name" maxlength="50" required>
            </div>
            <div class="form-row">
                <label class="form-label">站点链接</label>
                <input class="input form-control" type="url" name="url" placeholder="https://" required>
            </div>
            <div class="form-row">
                <label class="form-label">一句话描述</label>
                <input class="input form-control" type="text" name="description" maxlength="120">
            </div>
            <div class="form-row">
                <label class="form-label">Logo 地址</label>
                <input class="input form-control" type="text" name="logo" placeholder="留空则显示名称首字">
            </div>
            <div class="form-row">
                <label class="form-label">排序</label>
                <input class="input form-control" type="number" name="sort" value="10" style="max-width:120px">
                <span class="faint tiny">数字小的靠前</span>
            </div>
            <div class="row" style="align-items:center;gap:10px">
                <button class="btn btn-primary" type="submit" data-link-submit><?= $icon('i-check') ?>添加友链</button>
                <button class="btn btn-sm btn-ghost" type="button" data-link-cancel hidden>取消编辑</button>
            </div>
        </form>
    </div>
</div>

<div class="panel-card">
    <div class="panel-card__head">
        <h3>友链列表</h3>
    </div>

    <?php if ($items === []): ?>
        <div class="empty"><?= $icon('i-link') ?>还没有友链。</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>站点</th>
                    <th>描述</th>
                    <th>排序</th>
                    <th>状态</th>
                    <th class="actions">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <?php $approved = (int) $item['status'] === 1; ?>
                    <tr data-id="<?= (int) $item['id'] ?>"
                        data-name="<?= e((string) $item['name']) ?>"
                        data-url="<?= e((string) $item['url']) ?>"
                        data-desc="<?= e((string) $item['description']) ?>"
                        data-logo="<?= e((string) $item['logo']) ?>"
                        data-sort="<?= (int) $item['sort'] ?>">
                        <td>
                            <div class="cell-title">
                                <a href="<?= e((string) $item['url']) ?>" target="_blank" rel="noopener"><?= e((string) $item['name']) ?></a>
                            </div>
                            <div class="faint tiny"><?= e((string) $item['url']) ?></div>
                        </td>
                        <td class="muted"><?= e((string) $item['description']) ?></td>
                        <td class="muted"><?= (int) $item['sort'] ?></td>
                        <td>
                            <span class="badge <?= $approved ? 'badge-ok' : 'badge-warn' ?>">
                                <?= $approved ? '已显示' : '待审核' ?>
                            </span>
                        </td>
                        <td class="actions">
                            <div class="row-actions">
                                <button class="link-btn" type="button" data-link-edit>编辑</button>

                                <?php if (!$approved): ?>
                                    <form class="inline-form" method="post" action="<?= url('/admin/links/approve') ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <button class="link-btn" type="submit">通过</button>
                                    </form>
                                <?php endif; ?>
                                <form class="inline-form" method="post" action="<?= url('/admin/links/delete') ?>"
                                      data-confirm="删除友链「<?= e((string) $item['name']) ?>」？">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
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

<script>
// 友链：点列表里的「编辑」把数据灌进上方表单，提交时带 id 走更新
(function () {
    if (window.__nbLinkEditBound) { return; }
    window.__nbLinkEditBound = true;

    var form = document.querySelector('[data-link-form]');

    if (!form) { return; }

    var idInput  = form.querySelector('[data-link-id]');
    // 标题在 panel-card__head 里，不在 form 内部，必须从 document 找
    var titleEl  = document.querySelector('[data-link-form-title]');
    var submitEl = form.querySelector('[data-link-submit]');
    var cancelEl = form.querySelector('[data-link-cancel]');

    var defaultTitle  = titleEl ? titleEl.textContent : '添加友链';
    var defaultSubmit = submitEl ? submitEl.innerHTML : '添加友链';

    function field(name) {
        return form.querySelector('[name="' + name + '"]');
    }

    function setField(name, value, isNumber) {
        var el = field(name);

        if (!el) { return; }

        el.value = value;

        if (isNumber) {
            el.value = String(parseInt(value, 10) || 0);
        }
    }

    function resetForm() {
        if (idInput) { idInput.value = '0'; }

        setField('name', '');
        setField('url', '');
        setField('description', '');
        setField('logo', '');
        setField('sort', '10', true);

        if (titleEl) { titleEl.textContent = defaultTitle; }
        if (submitEl) { submitEl.innerHTML = defaultSubmit; }
        if (cancelEl) { cancelEl.hidden = true; }
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-link-edit]');

        if (!btn) { return; }

        event.preventDefault();

        var tr = btn.closest('tr');

        if (!tr) { return; }

        if (idInput) { idInput.value = tr.getAttribute('data-id') || '0'; }

        setField('name', tr.getAttribute('data-name') || '');
        setField('url', tr.getAttribute('data-url') || '');
        setField('description', tr.getAttribute('data-desc') || '');
        setField('logo', tr.getAttribute('data-logo') || '');
        setField('sort', tr.getAttribute('data-sort') || '10', true);

        var name = tr.getAttribute('data-name') || '';

        if (titleEl) { titleEl.textContent = '编辑友链：' + name; }
        if (submitEl) { submitEl.textContent = '保存修改'; }
        if (cancelEl) { cancelEl.hidden = false; }

        form.scrollIntoView({ behavior: 'smooth', block: 'start' });

        var nameEl = field('name');

        if (nameEl) { nameEl.focus({ preventScroll: true }); }
    });

    if (cancelEl) {
        cancelEl.addEventListener('click', function (event) {
            event.preventDefault();
            resetForm();
        });
    }

    // 提交成功后页面会重载，这里兜个底：重复提交时清掉 id
    form.addEventListener('submit', function () {
        if (submitEl) { submitEl.disabled = true; }
    });
})();
</script>
