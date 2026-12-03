<?php
/**
 * 后台用户管理
 *
 * @var array $items
 * @var array $pager
 * @var array $filters
 * @var array $roles
 * @var array|null $edit
 */
$isEdit = $edit !== null;
$kw     = (string) ($filters['keyword'] ?? '');
$roleId = (int) ($filters['role_id'] ?? 0);

$icon = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';
$currentId = \Nb\Core\Auth::id();
?>
<div class="page-head">
    <div>
        <h2>用户管理</h2>
        <p>共 <?= (int) $pager['total'] ?> 个账号 · 超级管理员不可删除</p>
    </div>
    <?php if ($isEdit): ?>
        <a class="btn btn-sm btn-ghost" href="<?= url('/admin/users') ?>"><?= $icon('i-plus') ?>新建用户</a>
    <?php endif; ?>
</div>

<div class="split-2">
    <div class="panel-card">
        <div class="filterbar">
            <form method="get" action="<?= url('/admin/users') ?>" class="grow">
                <input class="input" type="search" name="keyword" value="<?= e($kw) ?>" placeholder="搜索用户名 / 昵称 / 邮箱">
                <select class="select" name="role_id">
                    <option value="">全部角色</option>
                    <?php foreach ($roles as $role): ?>
                        <option value="<?= (int) $role['id'] ?>" <?= $roleId === (int) $role['id'] ? 'selected' : '' ?>>
                            <?= e($role['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-sm" type="submit"><?= $icon('i-search') ?>筛选</button>
                <?php if ($kw !== '' || $roleId > 0): ?>
                    <a class="link-btn" href="<?= url('/admin/users') ?>">重置</a>
                <?php endif; ?>
            </form>
        </div>

        <?php if ($items === []): ?>
            <div class="empty"><?= $icon('i-user') ?>没有匹配的用户。</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>用户</th>
                        <th>邮箱</th>
                        <th>角色</th>
                        <th>状态</th>
                        <th>最后登录</th>
                        <th class="actions">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <span class="avatar" style="width:26px;height:26px;font-size:11px">
                                        <?php if ((string) ($item['avatar'] ?? '') !== ''): ?>
                                            <img src="<?= e((string) $item['avatar']) ?>" alt="">
                                        <?php else: ?>
                                            <?= e($item['initial']) ?>
                                        <?php endif; ?>
                                    </span>
                                    <?= e($item['nickname'] !== '' ? $item['nickname'] : $item['username']) ?>
                                    <?php if ((int) $item['id'] === $currentId): ?>
                                        <span class="badge badge-info">我</span>
                                    <?php endif; ?>
                                </div>
                                <div class="cell-sub">@<?= e($item['username']) ?></div>
                                <?php if (!empty($bindings[(int) $item['id']])): ?>
                                    <div class="cell-sub" style="margin-top:3px">
                                        <?php foreach ($bindings[(int) $item['id']] as $provider => $info): ?>
                                            <span class="badge badge-info" style="margin-right:4px">
                                                <?= e($providers[$provider] ?? $provider) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="muted"><?= e($item['email']) ?></td>
                            <td>
                                <span class="badge <?= $item['is_super'] ? 'badge-warn' : '' ?>"><?= e($item['role_name']) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= (int) $item['status'] === 1 ? 'badge-ok' : 'badge-danger' ?>">
                                    <?= (int) $item['status'] === 1 ? '正常' : '已禁用' ?>
                                </span>
                            </td>
                            <td class="muted"><?= e($item['last_login']) ?></td>
                            <td class="actions">
                                <div class="row-actions">
                                    <a class="link-btn" href="<?= url('/admin/users?id=' . $item['id']) ?>">编辑</a>
                                    <?php if (!$item['is_super'] && (int) $item['id'] !== $currentId): ?>
                                        <form class="inline-form" method="post" action="<?= url('/admin/users/delete') ?>"
                                              data-confirm="删除用户「<?= e($item['username']) ?>」？其评论会保留为游客评论。">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <button class="link-btn is-danger" type="submit">删除</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?= partial('pager', ['pager' => $pager]) ?>
        <?php endif; ?>
    </div>

    <div class="panel-card">
        <div class="panel-card__head">
            <h3><?= $isEdit ? '编辑用户' : '新建用户' ?></h3>
        </div>
        <div class="panel-card__body">
            <form method="post" action="<?= url('/admin/users/save') ?>" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">

                <div class="form-row">
                    <label class="form-label">用户名 <i>*</i></label>
                    <input class="input form-control" type="text" name="username" maxlength="50"
                           value="<?= e((string) ($edit['username'] ?? '')) ?>"
                           <?= $isEdit ? 'readonly' : 'required' ?>>
                    <?php if ($isEdit): ?><p class="form-hint">用户名创建后不可修改</p><?php endif; ?>
                </div>

                <div class="form-row">
                    <label class="form-label">昵称</label>
                    <input class="input form-control" type="text" name="nickname" maxlength="50"
                           placeholder="留空同用户名" value="<?= e((string) ($edit['nickname'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">邮箱</label>
                    <input class="input form-control" type="email" name="email" maxlength="120"
                           value="<?= e((string) ($edit['email'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">
                        头像
                        <span class="faint tiny">— 留空表示不修改，用户可在个人中心自己换</span>
                    </label>
                    <input class="input form-control" type="text" name="avatar" maxlength="255"
                           placeholder="https://… 或 /uploads/…"
                           value="<?= e((string) ($edit['avatar'] ?? '')) ?>">
                </div>

                <div class="form-row">
                    <label class="form-label">密码 <?= $isEdit ? '' : '<i>*</i>' ?></label>
                    <input class="input form-control" type="password" name="password" autocomplete="new-password"
                           placeholder="<?= $isEdit ? '留空表示不修改' : '至少 6 位' ?>" <?= $isEdit ? '' : 'required' ?>>
                    <?php if ($isEdit): ?><p class="form-hint">修改后该用户需重新登录</p><?php endif; ?>
                </div>

                <div class="form-row">
                    <label class="form-label">角色</label>
                    <select class="select form-control" name="role_id">
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['id'] ?>"
                                <?= (int) ($edit['role_id'] ?? 0) === (int) $role['id'] ? 'selected' : '' ?>>
                                <?= e($role['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <label class="form-label">状态</label>
                    <select class="select form-control" name="status">
                        <option value="1" <?= (int) ($edit['status'] ?? 1) === 1 ? 'selected' : '' ?>>正常</option>
                        <option value="0" <?= (int) ($edit['status'] ?? 1) === 0 ? 'selected' : '' ?>>禁用（无法登录）</option>
                    </select>
                </div>

                <button class="btn btn-primary btn-block" type="submit">
                    <?= $isEdit ? '保存修改' : '创建用户' ?>
                </button>
            </form>
        </div>
    </div>

    <?php if ($isEdit && !empty($providers)): ?>
        <?php $mine = $bindings[(int) ($edit['id'] ?? 0)] ?? []; ?>
        <div class="panel-card">
            <div class="panel-card__head">
                <h3>第三方账号</h3>
                <span class="faint tiny">已启用的登录插件：<?= e(implode('、', array_values($providers))) ?></span>
            </div>
            <div class="panel-card__body" data-oauth-list>
                <?php if ($mine === []): ?>
                    <p class="tiny faint" style="margin:0">这个用户还没有绑定第三方账号。</p>
                <?php else: ?>
                    <?php foreach ($mine as $provider => $info): ?>
                        <div class="row" style="justify-content:space-between;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--line, #eef1f7)">
                            <div>
                                <strong style="font-size:13px"><?= e($providers[$provider] ?? $provider) ?></strong>
                                <?php if (($info['nickname'] ?? '') !== ''): ?>
                                    <span class="tiny faint" style="margin-left:6px"><?= e((string) $info['nickname']) ?></span>
                                <?php endif; ?>
                                <?php if (($info['time'] ?? '') !== ''): ?>
                                    <span class="tiny faint" style="margin-left:6px">绑定于 <?= e(substr((string) $info['time'], 0, 10)) ?></span>
                                <?php endif; ?>
                            </div>

                            <div class="oauth-row"
                                 data-oauth-act
                                 data-provider="<?= e((string) $provider) ?>"
                                 data-name="<?= e($providers[$provider] ?? $provider) ?>"
                                 data-user="<?= (int) ($edit['id'] ?? 0) ?>"
                                 data-bound="1">
                                <button class="btn btn-sm btn-danger" type="button"
                                        data-oauth-unbind
                                        data-user-id="<?= (int) ($edit['id'] ?? 0) ?>">解绑</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
