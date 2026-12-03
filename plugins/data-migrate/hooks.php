<?php
/**
 * 插件：数据转移
 *
 * 后台入口 /admin/data-migrate：
 *   1. 选择来源程序（WordPress / Z-Blog PHP / emlog）
 *   2. 上传数据库导出的 .sql（WordPress 也可用 .xml）
 *   3. 预览统计 → 确认执行导入
 */

declare(strict_types=1);

use Nb\Core\Auth;
use Nb\Core\Log;
use Nb\Core\Request;
use NbPlugin\DataMigrate\Importer;

require_once __DIR__ . '/lib/SqlDump.php';
require_once __DIR__ . '/lib/Importer.php';

$nbMigrateRequest = Request::capture();
$nbMigratePath    = rtrim((string) $nbMigrateRequest->path(), '/');

if ($nbMigratePath !== '/admin/data-migrate') {
    return;
}

if (!Auth::check() || !Auth::isSuper()) {
    flash('error', '只有超级管理员可以执行数据转移');

    header('Location: ' . url('/admin/login'), true, 302);
    exit;
}

@set_time_limit(600);
@ini_set('memory_limit', '512M');

$nbMigrateTmp   = NB_ROOT . '/storage/tmp';
$nbMigrateCache = $nbMigrateTmp . '/migrate-cache.json';
$nbMigrateMsg   = ['type' => '', 'text' => ''];

if (!is_dir($nbMigrateTmp)) {
    @mkdir($nbMigrateTmp, 0755, true);
}

$nbMigrateMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$nbMigrateStep   = (string) ($_GET['step'] ?? '');
$nbMigrateClean  = static function () use ($nbMigrateCache): void {
    @unlink($nbMigrateCache);
};

// ---------------------------------------------------------------- 解析（预览）
if ($nbMigrateMethod === 'POST' && $nbMigrateStep === 'preview') {
    if (!csrf_verify()) {
        $nbMigrateMsg = ['type' => 'error', 'text' => '页面已过期，请刷新后重试'];
    } else {
        $source = (string) ($_POST['source'] ?? '');
        $file   = $nbMigrateRequest->file('package');

        if (!isset(Importer::SOURCES[$source])) {
            $nbMigrateMsg = ['type' => 'error', 'text' => '请选择要迁移的来源程序'];
        } elseif ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $nbMigrateMsg = ['type' => 'error', 'text' => '请选择数据库导出文件（.sql 或 .xml）'];
        } else {
            $ext = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, ['sql', 'xml', 'txt'], true)) {
                $nbMigrateMsg = ['type' => 'error', 'text' => '只支持 .sql / .xml 文件'];
            } elseif ((int) ($file['size'] ?? 0) > 80 * 1024 * 1024) {
                $nbMigrateMsg = ['type' => 'error', 'text' => '文件不能超过 80MB，请在导出时排除日志类表'];
            } else {
                $uploaded = $nbMigrateTmp . '/migrate-upload.' . $ext;

                if (!@move_uploaded_file((string) $file['tmp_name'], $uploaded)) {
                    $nbMigrateMsg = ['type' => 'error', 'text' => '文件保存失败，请检查 storage/tmp 权限'];
                } else {
                    try {
                        $importer = new Importer($source, (int) (Auth::id() ?: 1));
                        $data     = $importer->collect($uploaded);

                        @file_put_contents($nbMigrateCache, json_encode([
                            'source'   => $source,
                            'file'     => (string) $file['name'],
                            'time'     => date('Y-m-d H:i:s'),
                            'data'     => $data,
                        ], JSON_UNESCAPED_UNICODE));

                        @unlink($uploaded);

                        $nbMigrateMsg = [
                            'type' => 'success',
                            'text' => sprintf(
                                '解析完成：%d 个分类、%d 篇文章、%d 条评论、%d 个标签',
                                count((array) ($data['categories'] ?? [])),
                                count((array) ($data['posts'] ?? [])),
                                count((array) ($data['comments'] ?? [])),
                                count(array_unique(array_merge([], ...array_map(
                                    static fn (array $post): array => (array) ($post['tags'] ?? []),
                                    (array) ($data['posts'] ?? [])
                                ))))
                            ),
                        ];
                    } catch (\Throwable $e) {
                        @unlink($uploaded);
                        Log::error('数据转移解析失败', ['source' => $source, 'message' => $e->getMessage()]);
                        $nbMigrateMsg = ['type' => 'error', 'text' => '解析失败：' . $e->getMessage()];
                    }
                }
            }
        }
    }

    if ($nbMigrateMsg['type'] === 'error') {
        $nbMigrateClean();
    }
}

// ---------------------------------------------------------------- 执行导入
if ($nbMigrateMethod === 'POST' && $nbMigrateStep === 'import') {
    if (!csrf_verify()) {
        $nbMigrateMsg = ['type' => 'error', 'text' => '页面已过期，请刷新后重试'];
    } elseif (!is_file($nbMigrateCache)) {
        $nbMigrateMsg = ['type' => 'error', 'text' => '没有待导入的数据，请重新上传文件'];
    } else {
        $cache = json_decode((string) file_get_contents($nbMigrateCache), true);

        if (!is_array($cache) || !isset($cache['data'])) {
            $nbMigrateMsg = ['type' => 'error', 'text' => '预览数据已损坏，请重新上传'];
        } else {
            try {
                $importer = new Importer((string) ($cache['source'] ?? 'wordpress'), (int) (Auth::id() ?: 1));
                $stat     = $importer->import((array) $cache['data']);

                $nbMigrateMsg = [
                    'type' => 'success',
                    'text' => sprintf(
                        '导入完成：新增 %d 个分类、%d 篇文章、%d 条评论、%d 个标签，跳过 %d 篇文章 / %d 条评论',
                        $stat['categories'],
                        $stat['posts'],
                        $stat['comments'],
                        $stat['tags'],
                        $stat['skipped_posts'],
                        $stat['skipped_comments']
                    ),
                ];

                Log::warning('执行数据转移', ['source' => $cache['source'] ?? '', 'stat' => $stat, 'user' => Auth::id()]);
                $nbMigrateClean();
            } catch (\Throwable $e) {
                Log::error('数据转移导入失败', ['message' => $e->getMessage()]);
                $nbMigrateMsg = ['type' => 'error', 'text' => '导入失败：' . $e->getMessage()];
            }
        }
    }
}

if ($nbMigrateMethod === 'POST' && $nbMigrateStep === 'cancel') {
    $nbMigrateClean();
    $nbMigrateMsg = ['type' => 'success', 'text' => '已清除待导入数据'];
}

// ---------------------------------------------------------------- 读预览
$nbMigratePreview = null;

if (is_file($nbMigrateCache)) {
    $decoded = json_decode((string) file_get_contents($nbMigrateCache), true);

    if (is_array($decoded) && isset($decoded['data'])) {
        $nbMigratePreview = $decoded;
    }
}

$nbMigrateFlash = flash_pull();
$nbMigrateCss   = admin_asset('css/admin.css');
$nbMigrateIcon  = static fn (string $name): string
    => '<svg class="icon icon-sm" aria-hidden="true"><use href="' . admin_asset('icons.svg') . '#' . $name . '"></use></svg>';

$previewPosts = (array) ($nbMigratePreview['data']['posts'] ?? []);
$previewTags  = [];

foreach ($previewPosts as $previewPost) {
    foreach ((array) ($previewPost['tags'] ?? []) as $tag) {
        $previewTags[$tag] = true;
    }
}

?><!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>数据转移 · nbblog</title>
    <link rel="stylesheet" href="<?= e($nbMigrateCss) ?>">
    <style>
        body { margin: 0; padding: 24px; background: var(--surface-2); }
        .migrate-wrap { max-width: 880px; margin: 0 auto; }
        .migrate-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
        .migrate-top h2 { margin: 0; font-size: 20px; }
        .migrate-top p { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
        .migrate-src { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
        .migrate-src label {
            display: flex; align-items: center; gap: 8px; padding: 12px 14px;
            border: 1.5px solid var(--line-2); border-radius: var(--r-md);
            background: var(--surface); cursor: pointer; font-size: 13px;
            transition: border-color .16s, background-color .16s;
        }
        .migrate-src label:hover { border-color: var(--brand); }
        .migrate-src input { accent-color: var(--brand); }
        .migrate-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
        .migrate-stat { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin: 4px 0 16px; }
        .migrate-stat div { padding: 12px 14px; background: var(--surface-2); border-radius: var(--r-sm); }
        .migrate-stat b { display: block; font-size: 20px; }
        .migrate-stat span { font-size: 12px; color: var(--muted); }
        .migrate-list { margin: 0; padding: 0; list-style: none; font-size: 13px; }
        .migrate-list li { padding: 8px 0; border-top: 1px solid var(--line); display: flex; gap: 10px; align-items: baseline; }
        .migrate-list li:first-child { border-top: 0; }
        .migrate-list .faint { margin-left: auto; font-size: 12px; white-space: nowrap; }
        .migrate-note { font-size: 12px; color: var(--muted); line-height: 1.9; margin: 0; }
        .migrate-note code { padding: 1px 5px; border-radius: 4px; background: var(--surface-2); }
        @media (max-width: 720px) {
            .migrate-src, .migrate-stat { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
</head>
<body>
<div class="migrate-wrap">

    <div class="migrate-top">
        <div>
            <h2>数据转移</h2>
            <p>把 emlog / Z-Blog PHP / WordPress 的文章、分类、标签与评论导入本站</p>
        </div>
        <a class="btn btn-sm" href="<?= url('/admin/plugins') ?>">返回插件列表</a>
    </div>

    <?php foreach ($nbMigrateFlash as $item): ?>
        <div class="alert alert-<?= $item['type'] === 'success' ? 'ok' : 'error' ?>"><?= e((string) $item['message']) ?></div>
    <?php endforeach; ?>

    <?php if ($nbMigrateMsg['text'] !== ''): ?>
        <div class="alert alert-<?= $nbMigrateMsg['type'] === 'success' ? 'ok' : 'error' ?>"><?= e($nbMigrateMsg['text']) ?></div>
    <?php endif; ?>

    <div class="panel-card">
        <div class="panel-card__head"><h3>第一步 · 选择来源并上传导出文件</h3></div>
        <div class="panel-card__body">
            <form method="post" action="<?= url('/admin/data-migrate') ?>?step=preview" enctype="multipart/form-data">
                <?= csrf_field() ?>

                <div class="migrate-src">
                    <?php foreach (Importer::SOURCES as $key => $label): ?>
                        <label>
                            <input type="radio" name="source" value="<?= e($key) ?>"
                                <?= ($nbMigratePreview['source'] ?? 'wordpress') === $key ? 'checked' : '' ?>>
                            <span><?= e($label) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <label class="file-picker" data-migrate-picker>
                    <input class="file-input" type="file" name="package" accept=".sql,.xml" required>
                    <span class="file-picker__icon">
                        <?= $nbMigrateIcon('i-up') ?>
                    </span>
                    <span class="file-picker__body">
                        <span class="file-picker__text" data-migrate-file>点击选择，或把 .sql / .xml 拖到这里</span>
                        <span class="file-picker__hint">数据库导出文件 · 最大 80MB</span>
                    </span>
                </label>

                <div class="migrate-actions">
                    <button class="btn btn-primary btn-sm" type="submit"><?= $nbMigrateIcon('i-search') ?>解析并预览</button>
                    <span class="faint tiny">不会立刻写入，先看到统计再决定</span>
                </div>
            </form>
        </div>
    </div>

    <?php if ($nbMigratePreview !== null): ?>
        <?php
        $data       = (array) ($nbMigratePreview['data'] ?? []);
        $posts      = (array) ($data['posts'] ?? []);
        $categories = (array) ($data['categories'] ?? []);
        $comments   = (array) ($data['comments'] ?? []);
        ?>
        <div class="panel-card">
            <div class="panel-card__head">
                <h3>第二步 · 预览与导入</h3>
                <span class="badge badge-info">
                    <?= e(Importer::SOURCES[(string) ($nbMigratePreview['source'] ?? '')] ?? '') ?>
                    · <?= e((string) ($nbMigratePreview['file'] ?? '')) ?>
                </span>
            </div>
            <div class="panel-card__body">
                <div class="migrate-stat">
                    <div><b><?= count($categories) ?></b><span>分类</span></div>
                    <div><b><?= count($posts) ?></b><span>文章</span></div>
                    <div><b><?= count($comments) ?></b><span>评论</span></div>
                    <div><b><?= count($previewTags) ?></b><span>标签</span></div>
                </div>

                <?php if ($posts !== []): ?>
                    <ul class="migrate-list">
                        <?php foreach (array_slice($posts, 0, 8) as $previewPost): ?>
                            <li>
                                <span><?= e((string) ($previewPost['title'] ?? '无标题')) ?></span>
                                <span class="faint">
                                    <?= e((string) ($previewPost['category'] ?? '未分类')) ?>
                                    · <?= e(mb_substr((string) ($previewPost['created_at'] ?? ''), 0, 10)) ?>
                                </span>
                            </li>
                        <?php endforeach; ?>

                        <?php if (count($posts) > 8): ?>
                            <li class="faint">…… 还有 <?= count($posts) - 8 ?> 篇</li>
                        <?php endif; ?>
                    </ul>
                <?php else: ?>
                    <p class="faint">没有解析到文章，请确认导出的数据库包含文章表。</p>
                <?php endif; ?>

                <div class="migrate-actions">
                    <form method="post" action="<?= url('/admin/data-migrate') ?>?step=import">
                        <?= csrf_field() ?>
                        <button class="btn btn-primary btn-sm" type="submit"><?= $nbMigrateIcon('i-check') ?>开始导入</button>
                    </form>

                    <form method="post" action="<?= url('/admin/data-migrate') ?>?step=cancel">
                        <?= csrf_field() ?>
                        <button class="btn btn-sm" type="submit">放弃这次导入</button>
                    </form>

                    <span class="faint tiny">导入会新建内容，不会覆盖已有文章；同名分类与标签自动复用</span>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="panel-card">
        <div class="panel-card__head"><h3>各程序怎么导出</h3></div>
        <div class="panel-card__body">
            <p class="migrate-note">
                <strong>WordPress</strong>：用 phpMyAdmin / Adminer 选中数据库 → 导出 → 格式选 SQL（保留 <code>wp_posts</code>、<code>wp_terms</code>、<code>wp_term_taxonomy</code>、<code>wp_term_relationships</code>、<code>wp_comments</code>）；
                或者后台「工具 → 导出」下载 <code>.xml</code> 直接上传。
            </p>
            <p class="migrate-note">
                <strong>Z-Blog PHP</strong>：phpMyAdmin 导出 <code>zbp_post</code>、<code>zbp_category</code>、<code>zbp_tag</code>、<code>zbp_comment</code> 四张表为 SQL。
            </p>
            <p class="migrate-note">
                <strong>emlog</strong>：phpMyAdmin 导出 <code>emlog_blog</code>、<code>emlog_sort</code>、<code>emlog_tag</code>、<code>emlog_comment</code> 四张表为 SQL。
            </p>
            <p class="migrate-note" style="margin-top:10px">
                导入范围：分类、文章（含发布时间、浏览量）、标签（转为本站话题）、评论（标记为已通过）。
                用户、附件、页面模板、固定链接设置不会迁移；文章正文原样保留 Markdown / HTML。
            </p>
        </div>
    </div>
</div>

<script>
(function () {
    var input = document.querySelector('[data-migrate-picker] input[type="file"]');
    var label = document.querySelector('[data-migrate-file]');

    if (input && label) {
        input.addEventListener('change', function () {
            if (input.files && input.files.length) {
                label.textContent = input.files[0].name + ' · ' + Math.round(input.files[0].size / 1024) + ' KB';
            }
        });
    }
})();
</script>
</body>
</html>
<?php
exit;
