<?php
/**
 * 右侧边栏
 *
 * 显示哪些模块由「站点设置 → 右侧边栏模块」按页面类型勾选决定；
 * 顺序按固定规则：内容详情页 文章目录 → 作者卡 → 相关推荐，
 * 其他页面 作者卡 → 页面信息 → 友链说明 → 数据 → 热力图 → 话题 → 分类 → 订阅。
 *
 * @var string     $scope     页面类型：home / category / content / page / me
 * @var array      $modules   已勾选的模块 key
 * @var array      $toc       文章目录（内容页）
 * @var array      $related   相关推荐（内容页）
 * @var array      $item      当前内容
 * @var array|null $page_item 当前独立页面
 */
use Nb\Model\CategoryModel;
use Nb\Model\ContentModel;
use Nb\Model\TopicModel;
use Nb\Model\UserModel;

$scope    = (string) ($scope ?? 'home');
$modules  = is_array($modules ?? null) ? $modules : [];
$toc      = is_array($toc ?? null) ? $toc : [];
$related  = is_array($related ?? null) ? $related : [];
$pageItem = is_array($page_item ?? null) ? $page_item : null;

if ($modules === []) {
    return;
}

$orders = [
    'home'     => ['profile', 'stats', 'heatmap', 'topics', 'categories', 'cta'],
    'category' => ['profile', 'pageinfo', 'linksnote', 'stats', 'heatmap', 'topics', 'categories', 'cta'],
    'content'  => ['toc', 'profile', 'related', 'stats', 'heatmap', 'topics', 'categories', 'cta'],
    'page'     => ['profile', 'pageinfo', 'linksnote', 'stats', 'heatmap', 'topics', 'categories', 'cta'],
    'me'       => ['profile', 'stats', 'heatmap', 'topics', 'categories', 'cta'],
];

$order  = $orders[$scope] ?? $orders['home'];
$render = array_values(array_intersect($order, $modules));

if ($render === []) {
    return;
}

// 超管可以拖动调整右栏卡片顺序，顺序单独存在 theme.right_order
$canSort = \Nb\Core\Auth::isSuper();

if ($canSort) {
    $savedOrder = (string) setting('theme.right_order', '');

    if ($savedOrder !== '') {
        $decoded = str_starts_with($savedOrder, '[')
            ? json_decode($savedOrder, true)
            : array_map('trim', explode(',', $savedOrder));

        if (is_array($decoded) && $decoded !== []) {
            $custom = array_values(array_intersect($decoded, $render));
            $render = array_merge($custom, array_values(array_diff($render, $custom)));
        }
    }
}

$siteName = (string) ($site['site.name'] ?? 'nbblog');
$desc     = (string) ($site['site.description'] ?? '');
$github   = (string) ($site['site.social_github'] ?? '');
$mail     = (string) ($site['site.social_mail'] ?? '');

// 作者卡展示站点主人（超管 id=1，即后台个人中心里那个人）；
// 哪一项没填就退回站点名 / 站点描述，保证卡片不会空着
$owner = null;

try {
    $owner = UserModel::find(1);
} catch (\Throwable) {
    $owner = null;
}

$ownerName   = trim((string) ($owner['nickname'] ?? ''));
$ownerAvatar = trim((string) ($owner['avatar'] ?? ''));
$ownerBio    = trim((string) ($owner['bio'] ?? ''));

$stats      = ['posts' => 0, 'notes' => 0, 'views' => 0, 'total' => 0];
$heatmap    = [];
$topics     = [];
$categories = [];
$days       = 0;

try {
    if (in_array('stats', $render, true)) {
        $stats = ContentModel::stats();
        $days  = ContentModel::runningDays();
    }

    if (in_array('heatmap', $render, true)) {
        $heatmap = ContentModel::heatmap(364);
    }

    if (in_array('topics', $render, true)) {
        $topics = TopicModel::all(12);
    }

    if (in_array('categories', $render, true)) {
        $categories = CategoryModel::all();
    }
} catch (\Throwable) {
    // 数据未初始化时保持空
}
?>
<div class="rail-stack" data-sort-list="rail">
    <?php foreach ($render as $key): ?>
        <div class="rail-block" data-rail="<?= e($key) ?>"<?= $canSort ? ' draggable="true"' : '' ?>>
            <?php if ($canSort): ?>
                <span class="rail-drag" title="拖动调整顺序" aria-hidden="true">⠿</span>
            <?php endif; ?>

        <?php if ($key === 'profile'): ?>
            <div class="card author-card">
                <div class="avatar">
                    <?php if ($ownerAvatar !== ''): ?>
                        <?php /* 管理员头像（个人中心上传的那张） */ ?>
                        <img src="<?= e($ownerAvatar) ?>" alt="<?= e($ownerName !== '' ? $ownerName : $siteName) ?>" loading="lazy">
                    <?php elseif (trim((string) ($site['site.favicon'] ?? '')) !== ''): ?>
                        <img src="<?= e((string) $site['site.favicon']) ?>" alt="<?= e($siteName) ?>">
                    <?php else: ?>
                        <?= e(mb_substr($ownerName !== '' ? $ownerName : $siteName, 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div class="author-card__name"><?= e($ownerName !== '' ? $ownerName : $siteName) ?></div>
                <div class="author-card__bio"><?= e($ownerBio !== '' ? $ownerBio : $desc) ?></div>

                <div class="flex gap-6" style="justify-content:center;margin-top:12px">
                    <a class="social" href="<?= url('/about') ?>" title="关于">
                        <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-user"></use></svg>
                    </a>
                    <?php if ($mail !== ''): ?>
                        <a class="social" href="mailto:<?= e($mail) ?>" title="邮件">
                            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-mail"></use></svg>
                        </a>
                    <?php endif; ?>
                    <?php if ($github !== ''): ?>
                        <a class="social" href="<?= e($github) ?>" target="_blank" rel="noopener" title="GitHub">
                            <svg class="icon icon-sm"><use href="<?= e(asset('icons.svg')) ?>#i-github"></use></svg>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($key === 'toc'): ?>
            <?php if ($toc !== []): ?>
                <div class="card panel">
                    <div class="panel__title">文章目录</div>
                    <ul class="rail-toc">
                        <?php foreach ($toc as $heading): ?>
                            <li class="rail-toc__l<?= (int) ($heading['level'] ?? 2) ?>">
                                <a href="#<?= e((string) $heading['id']) ?>"><?= e((string) $heading['text']) ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

        <?php elseif ($key === 'related'): ?>
            <?php if ($related !== []): ?>
                <div class="card panel">
                    <div class="panel__title">相关推荐</div>
                    <?php foreach ($related as $rel): ?>
                        <a class="topic-row" href="<?= e((string) $rel['url']) ?>">
                            <span><?= e((string) $rel['title']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($key === 'pageinfo'): ?>
            <?php if ($pageItem !== null): ?>
                <div class="card panel">
                    <div class="panel__title">页面信息</div>
                    <div class="topic-row"><span>标题</span><em><?= e((string) ($pageItem['title'] ?? '')) ?></em></div>
                    <div class="topic-row"><span>浏览</span><em><?= (int) ($pageItem['views'] ?? 0) ?></em></div>
                    <div class="topic-row"><span>更新</span><em><?= e(substr((string) ($pageItem['update_time'] ?? $pageItem['create_time'] ?? ''), 0, 10)) ?></em></div>
                </div>
            <?php endif; ?>

        <?php elseif ($key === 'linksnote'): ?>
            <div class="card panel">
                <div class="panel__title">友链说明</div>
                <div class="links-note small muted">
                    <?php
                    $note = trim((string) ($pageItem['seo_description'] ?? ''));

                    echo e($note !== '' ? $note : '欢迎交换友链，请通过邮件与我们联系，收到后会尽快回访。');
                    ?>
                </div>
            </div>

        <?php elseif ($key === 'stats'): ?>
            <div class="card stats">
                <div>
                    <div class="stat__num"><?= (int) $days ?></div>
                    <div class="stat__label">Days</div>
                </div>
                <div>
                    <div class="stat__num"><?= (int) ($stats['notes'] ?? 0) ?></div>
                    <div class="stat__label">Notes</div>
                </div>
                <div>
                    <div class="stat__num"><?= (int) ($stats['posts'] ?? 0) ?></div>
                    <div class="stat__label">Posts</div>
                </div>
            </div>

        <?php elseif ($key === 'heatmap'): ?>
            <?php if ($heatmap !== []): ?>
                <div class="card panel">
                    <div class="panel__title">这一年</div>
                    <div class="heatmap">
                        <?php foreach ($heatmap as $cell): ?>
                            <i<?= (int) $cell['level'] > 0 ? ' data-l="' . (int) $cell['level'] . '"' : '' ?>
                               title="<?= e($cell['date'] . ' · ' . $cell['count'] . ' 条') ?>"></i>
                        <?php endforeach; ?>
                    </div>
                    <div class="between mt-12 tiny faint"><span>更少</span><span>更多</span></div>
                </div>
            <?php endif; ?>

        <?php elseif ($key === 'topics'): ?>
            <?php if ($topics !== []): ?>
                <div class="card panel">
                    <div class="panel__title">热门话题</div>
                    <?php foreach ($topics as $topic): ?>
                        <a class="topic-row" href="<?= e((string) $topic['url']) ?>">
                            <span><?= e((string) $topic['name']) ?></span>
                            <em><?= (int) ($topic['content_count'] ?? 0) ?></em>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($key === 'categories'): ?>
            <?php if ($categories !== []): ?>
                <div class="card panel">
                    <div class="panel__title">全部分类</div>
                    <?php foreach ($categories as $category): ?>
                        <a class="topic-row" href="<?= e((string) $category['url']) ?>">
                            <span><?= e((string) $category['name']) ?></span>
                            <em><?= (int) $category['count'] ?></em>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($key === 'cta'): ?>
            <div class="card cta-card">
                <div class="small bold">订阅更新</div>
                <div class="tiny faint mt-8" style="line-height:1.7">通过 RSS 第一时间收到新内容</div>
                <a class="btn btn-primary btn-sm" href="<?= url('/feed') ?>" data-no-pjax>RSS 订阅</a>
            </div>
        <?php endif; ?>
        </div>
    <?php endforeach; ?>

    <?= hook('theme.sidebar', ['context' => 'right']) ?>
</div>
