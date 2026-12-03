<?php
/**
 * 设置补全工具
 *
 * 用途：安装后「站点设置」里大面积为空时，把缺失的默认设置补回去。
 * 用法：放到站点根目录（与 index.php、.env 同级），浏览器访问 /repair-settings.php，
 *       执行完立刻删除本文件。
 *
 * 只做 INSERT / UPDATE，不改动已有值（除了空字符串会被填充默认值）。
 */

declare(strict_types=1);

$root = __DIR__;

// ---------------------------------------------------------------- 读 .env
$env = [];

if (is_file($root . '/.env')) {
    foreach (preg_split('/\r\n|\r|\n/', (string) file_get_contents($root . '/.env')) ?: [] as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$k, $v] = explode('=', $line, 2);
        $env[trim($k)] = trim($v, " \t\"'");
    }
}

$dbHost   = $env['DB_HOST'] ?? '127.0.0.1';
$dbPort   = $env['DB_PORT'] ?? '3306';
$dbName   = $env['DB_NAME'] ?? '';
$dbUser   = $env['DB_USER'] ?? '';
$dbPass   = $env['DB_PASS'] ?? '';
$dbPrefix = $env['DB_PREFIX'] ?? 'nb_';
$appName  = $env['APP_NAME'] ?? 'nbblog';

$siteName = trim((string) ($_GET['name'] ?? '')) ?: ($appName !== '' ? $appName : 'nbblog');

// ---------------------------------------------------------------- 默认设置
$defaults = [
    ['site', 'site.name', $siteName],
    ['site', 'site.subtitle', ''],
    ['site', 'site.description', $siteName . ' - 基于 nbblog 构建'],
    ['site', 'site.url', $env['APP_URL'] ?? ''],
    ['site', 'site.domain', rtrim((string) ($env['APP_URL'] ?? ''), '/')],
    ['site', 'site.icp', ''],
    ['site', 'site.copyright', '© ' . date('Y') . ' ' . $siteName],
    ['site', 'site.favicon', ''],
    ['site', 'site.theme_color', '#3366ff'],
    ['site', 'site.theme_default', 'auto'],
    ['site', 'site.per_page', '10'],
    ['site', 'site.start_date', date('Y-m-d')],
    ['site', 'site.social_github', ''],
    ['site', 'site.social_mail', ''],
    ['seo', 'seo.title', $siteName],
    ['seo', 'seo.description', $siteName . ' - 基于 nbblog 构建'],
    ['seo', 'seo.keywords', '博客'],
    ['seo', 'seo.stat_code', ''],
    ['comment', 'comment.enabled', '1'],
    ['comment', 'comment.audit', '1'],
    ['comment', 'comment.allow_guest', '1'],
    ['comment', 'comment.interval', '30'],
    ['comment', 'comment.hourly_limit', '20'],
    ['comment', 'comment.sensitive', ''],
    ['user', 'user.register_enabled', '0'],
    ['user', 'user.register_verify_email', '0'],
    ['storage', 'storage.max_size', '5'],
    ['mail', 'mail.enabled', '0'],
    ['mail', 'mail.host', ''],
    ['mail', 'mail.port', '465'],
    ['mail', 'mail.encryption', 'ssl'],
    ['mail', 'mail.username', ''],
    ['mail', 'mail.password', ''],
    ['mail', 'mail.from', ''],
    ['mail', 'mail.from_name', $siteName],
    ['mail', 'mail.notify_email', ''],
];

$log   = [];
$error = '';

try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName),
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $table = $dbPrefix . 'settings';

    $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();

    if ($exists === false) {
        throw new RuntimeException('找不到数据表 ' . $table . '，请先完成安装');
    }

    $stmt = $pdo->prepare(
        "INSERT INTO `{$table}` (`group_name`,`item_key`,`item_value`,`autoload`,`update_time`)
         VALUES (?,?,?,1,NOW())
         ON DUPLICATE KEY UPDATE `item_value` = VALUES(`item_value`)"
    );

    foreach ($defaults as [$group, $key, $value]) {
        $current = $pdo->prepare("SELECT `item_value` FROM `{$table}` WHERE `item_key` = ? LIMIT 1");
        $current->execute([$key]);
        $old = $current->fetchColumn();

        if ($old === false) {
            $stmt->execute([$group, $key, $value]);
            $log[] = ['insert', $key, $value];
            continue;
        }

        // 已有值但为空 → 补默认值；非空则保留
        if (trim((string) $old) === '' && trim($value) !== '') {
            $stmt->execute([$group, $key, $value]);
            $log[] = ['fill', $key, $value];
        }
    }

    $total = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    $log[] = ['info', 'settings 表当前共 ' . $total . ' 条', ''];
} catch (Throwable $e) {
    $error = $e->getMessage();
}

?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>设置补全</title>
<style>
body{margin:0;padding:28px;background:#f3f5fa;font-family:system-ui,-apple-system,"Segoe UI","PingFang SC",sans-serif;color:#1a1f2b}
.card{max-width:720px;margin:0 auto;background:#fff;border:1px solid #eef1f7;border-radius:14px;padding:22px 24px;box-shadow:0 22px 50px -36px rgba(20,30,60,.4)}
h1{margin:0 0 6px;font-size:18px}
p.sub{margin:0 0 16px;font-size:12.5px;color:#8b93a4}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{text-align:left;padding:7px 8px;border-bottom:1px solid #f4f6fb}
th{color:#8b93a4;font-weight:500;font-size:12px}
code{background:#f4f6fb;padding:1px 6px;border-radius:5px;font-size:12px}
.tag{display:inline-block;padding:1px 7px;border-radius:6px;font-size:11.5px}
.tag-insert{background:#eaf1ff;color:#2f5cff}
.tag-fill{background:#fdf3e7;color:#b45309}
.tag-info{background:#f0fdf4;color:#15803d}
.err{padding:12px 14px;border-radius:10px;background:#fdecea;color:#b91c1c;font-size:13px;line-height:1.7}
.note{margin-top:16px;padding:12px 14px;border-radius:10px;background:#f7f9fc;font-size:12.5px;color:#5b6478;line-height:1.8}
</style>
</head>
<body>
<div class="card">
    <h1>设置补全</h1>
    <p class="sub">数据库 <?= htmlspecialchars($dbName, ENT_QUOTES) ?> · 前缀 <?= htmlspecialchars($dbPrefix, ENT_QUOTES) ?> · 站点名 <?= htmlspecialchars($siteName, ENT_QUOTES) ?></p>

    <?php if ($error !== ''): ?>
        <div class="err"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
    <?php else: ?>
        <table>
            <thead><tr><th>动作</th><th>设置项</th><th>值</th></tr></thead>
            <tbody>
            <?php foreach ($log as [$kind, $key, $value]): ?>
                <tr>
                    <td>
                        <span class="tag tag-<?= $kind === 'insert' ? 'insert' : ($kind === 'fill' ? 'fill' : 'info') ?>">
                            <?= $kind === 'insert' ? '新增' : ($kind === 'fill' ? '补空' : '完成') ?>
                        </span>
                    </td>
                    <td><code><?= htmlspecialchars((string) $key, ENT_QUOTES) ?></code></td>
                    <td><?= htmlspecialchars((string) $value, ENT_QUOTES) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="note">
            现在去后台「站点设置 → 基本信息」确认站点名称是否正常。<br>
            <strong>请立即删除本文件</strong>（<?= htmlspecialchars(basename(__FILE__), ENT_QUOTES) ?>），不要留在服务器上。
        </div>
    <?php endif; ?>
</div>
</body>
</html>
