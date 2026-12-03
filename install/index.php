<?php
declare(strict_types=1);

/**
 * nbblog 安装器（独立入口，不依赖框架）
 * 装完后建议删除 install/ 目录
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root     = dirname(__DIR__);
$lockFile = $root . '/storage/install.lock';
$installed = is_file($lockFile);

$errors  = [];
$done    = false;
$adminUrl = '';

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 按引号/注释感知切分 SQL 语句 */
function splitSql(string $sql): array
{
    $statements = [];
    $buffer     = '';
    $inString   = false;
    $quote      = '';
    $length     = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];

        if ($inString) {
            $buffer .= $char;

            if ($char === '\\') {
                $buffer .= $sql[$i + 1] ?? '';
                $i++;
                continue;
            }

            if ($char === $quote) {
                if (($sql[$i + 1] ?? '') === $quote) {
                    $buffer .= $quote;
                    $i++;
                    continue;
                }
                $inString = false;
            }

            continue;
        }

        if ($char === '-' && ($sql[$i + 1] ?? '') === '-') {
            while ($i < $length && $sql[$i] !== "\n") {
                $i++;
            }
            $buffer .= "\n";
            continue;
        }

        if ($char === "'" || $char === '"') {
            $inString = true;
            $quote    = $char;
            $buffer .= $char;
            continue;
        }

        if ($char === ';') {
            if (trim($buffer) !== '') {
                $statements[] = trim($buffer);
            }
            $buffer = '';
            continue;
        }

        $buffer .= $char;
    }

    if (trim($buffer) !== '') {
        $statements[] = trim($buffer);
    }

    return $statements;
}

function envLine(string $key, string $value): string
{
    if ($value === '') {
        return $key . '=';
    }

    if (preg_match('/[\s#"\']/', $value)) {
        return $key . '="' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    return $key . '=' . $value;
}

/** 环境检查项 */
$checks = [
    'PHP 版本 ≥ 8.1'  => version_compare(PHP_VERSION, '8.1.0', '>='),
    'PDO MySQL 扩展'  => extension_loaded('pdo_mysql'),
    'mbstring 扩展'   => extension_loaded('mbstring'),
    'json 扩展'       => extension_loaded('json'),
    '根目录可写'       => is_writable($root),
    'storage 可写'    => is_dir($root . '/storage') ? is_writable($root . '/storage') : is_writable($root),
];

$form = [
    'site_name'   => (string) ($_POST['site_name'] ?? 'nbblog'),
    'site_url'    => (string) ($_POST['site_url'] ?? ''),
    'db_host'     => (string) ($_POST['db_host'] ?? '127.0.0.1'),
    'db_port'     => (string) ($_POST['db_port'] ?? '3306'),
    'db_name'     => (string) ($_POST['db_name'] ?? 'nbblog'),
    'db_user'     => (string) ($_POST['db_user'] ?? 'root'),
    'db_pass'     => (string) ($_POST['db_pass'] ?? ''),
    'db_prefix'   => (string) ($_POST['db_prefix'] ?? 'nb_'),
    'admin_user'  => (string) ($_POST['admin_user'] ?? 'admin'),
    'admin_pass'  => (string) ($_POST['admin_pass'] ?? ''),
    'admin_email' => (string) ($_POST['admin_email'] ?? ''),
];

if (!$installed && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $siteName  = trim($form['site_name']);
    $siteUrl   = trim($form['site_url']);
    $dbHost    = trim($form['db_host']);
    $dbPort    = trim($form['db_port']);
    $dbName    = trim($form['db_name']);
    $dbUser    = trim($form['db_user']);
    $dbPass    = $form['db_pass'];
    $dbPrefix  = trim($form['db_prefix']);
    $adminUser = trim($form['admin_user']);
    $adminPass = $form['admin_pass'];
    $adminMail = trim($form['admin_email']);

    if ($siteName === '') {
        $errors[] = '请填写站点名称';
    }

    if ($adminUser === '' || !preg_match('/^[A-Za-z0-9_\-\.@]{2,50}$/', $adminUser)) {
        $errors[] = '管理员账号需为 2–50 位字母、数字或 _ - . @';
    }

    if (strlen($adminPass) < 6) {
        $errors[] = '管理员密码至少 6 位';
    }

    if ($adminMail !== '' && !filter_var($adminMail, FILTER_VALIDATE_EMAIL)) {
        $errors[] = '管理员邮箱格式不正确';
    }

    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
        $errors[] = '数据库名只能包含字母、数字、下划线';
    }

    if (!preg_match('/^[A-Za-z0-9_]*$/', $dbPrefix) || strlen($dbPrefix) > 20) {
        $errors[] = '表前缀只能包含字母、数字、下划线（最多 20 位）';
    }

    if ($errors === []) {
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $dbHost, $dbPort);
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            $exists = $pdo->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ' . $pdo->quote($dbName))->fetchColumn();

            if (!$exists) {
                $pdo->exec(sprintf(
                    'CREATE DATABASE `%s` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                    $dbName
                ));
            }

            $pdo->exec(sprintf('USE `%s`', $dbName));

            $sqlFile = __DIR__ . '/database.sql';

            if (!is_file($sqlFile)) {
                throw new RuntimeException('缺少 install/database.sql');
            }

            $sql = str_replace('{{prefix}}', $dbPrefix, (string) file_get_contents($sqlFile));

            // 建表语句含 DDL，会被 MySQL 隐式提交，不做事务包裹
            foreach (splitSql($sql) as $statement) {
                $pdo->exec($statement);
            }

            $pdo->beginTransaction();

            // 管理员账号
            $stmt = $pdo->prepare(sprintf(
                'INSERT INTO `%susers` (`username`,`email`,`password`,`nickname`,`role_id`,`status`,`auth_version`,`create_time`,`update_time`)
                 VALUES (?,?,?,?,1,1,0,NOW(),NOW())',
                $dbPrefix
            ));
            $stmt->execute([
                $adminUser,
                $adminMail !== '' ? $adminMail : $adminUser . '@localhost',
                password_hash($adminPass, PASSWORD_DEFAULT),
                $adminUser,
            ]);

            // 程序版本（取 app/version.php，避免安装器里写死）
            $nbVersionMeta = is_file($root . '/app/version.php')
                ? (array) require $root . '/app/version.php'
                : [];
            $nbVersion = (string) ($nbVersionMeta['version'] ?? '2.0.0');

            // 基础设置
            $settings = [
                ['site', 'site.name', $siteName],
                ['site', 'site.subtitle', ''],
                ['site', 'site.description', $siteName . ' - 基于 nbblog 构建'],
                ['site', 'site.url', $siteUrl],
                ['site', 'site.domain', ''],
                ['site', 'site.icp', ''],
                ['site', 'site.copyright', '© ' . date('Y') . ' ' . $siteName],
                ['site', 'site.favicon', ''],
                ['site', 'site.theme_color', '#3366ff'],
                ['site', 'site.theme_default', 'auto'],
                ['site', 'site.per_page', '10'],
                ['site', 'site.start_date', date('Y-m-d')],
                ['seo', 'seo.title', $siteName],
                ['seo', 'seo.description', $siteName . ' - 基于 nbblog 构建'],
                ['seo', 'seo.keywords', '博客'],
                ['seo', 'seo.stat_code', ''],
                ['comment', 'comment.enabled', '1'],
                ['comment', 'comment.audit', '1'],
                ['comment', 'comment.allow_guest', '1'],
                ['user', 'user.register_enabled', '0'],
                ['system', 'system.version', $nbVersion],
            ];

            $insert = $pdo->prepare(sprintf(
                'INSERT INTO `%ssettings` (`group_name`,`item_key`,`item_value`,`autoload`,`update_time`)
                 VALUES (?,?,?,1,NOW())
                 ON DUPLICATE KEY UPDATE `item_value` = VALUES(`item_value`)',
                $dbPrefix
            ));

            foreach ($settings as [$group, $key, $value]) {
                $insert->execute([$group, $key, $value]);
            }

            // 自检：站点名称必须真的写进去，否则后台会显示空白
            $savedName = $pdo->query(sprintf(
                "SELECT `item_value` FROM `%ssettings` WHERE `item_key` = 'site.name' LIMIT 1",
                $dbPrefix
            ))->fetchColumn();

            if ($savedName === false || trim((string) $savedName) === '') {
                throw new RuntimeException('站点名称写入失败（settings 表异常），请检查数据库权限后重试');
            }

            // 主题记录：扫描 themes/ 目录，版本与作者取自各自的 theme.json
            $themeStmt = $pdo->prepare(sprintf(
                'INSERT INTO `%sthemes` (`theme_id`,`name`,`version`,`author`,`status`,`create_time`,`update_time`)
                 VALUES (?,?,?,?,?,NOW(),NOW())
                 ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `version` = VALUES(`version`), `author` = VALUES(`author`)',
                $dbPrefix
            ));

            foreach (glob($root . '/themes/*/theme.json') ?: [] as $themeFile) {
                $themeId = basename(dirname($themeFile));
                $themeMeta = json_decode((string) @file_get_contents($themeFile), true);

                if (!is_array($themeMeta)) {
                    continue;
                }

                $themeStmt->execute([
                    $themeId,
                    (string) ($themeMeta['name'] ?? $themeId),
                    (string) ($themeMeta['version'] ?? '1.0.0'),
                    (string) ($themeMeta['author'] ?? 'nbblog'),
                    $themeId === 'default' ? 1 : 0,
                ]);
            }

            // 确保 default 一定被启用
            $pdo->exec(sprintf(
                "UPDATE `%sthemes` SET `status` = 1 WHERE `theme_id` = 'default'",
                $dbPrefix
            ));

            $pdo->commit();
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = '安装失败：' . $e->getMessage();
        }
    }

    if ($errors === []) {
        // 目录准备
        foreach (['storage', 'storage/cache', 'storage/log', 'storage/tmp', 'storage/backups', 'uploads'] as $dir) {
            $path = $root . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0755, true);
            }
        }

        // 推断站点地址
        if ($siteUrl === '') {
            $scheme = (($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http';
            $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $dir    = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'))), '/');
            if ($dir === '/install') {
                $dir = '';
            }
            $siteUrl = $scheme . '://' . $host . $dir;
        }

        $env = implode("\n", [
            envLine('APP_NAME', $siteName),
            envLine('APP_URL', $siteUrl),
            'APP_DEBUG=0',
            'APP_TIMEZONE=Asia/Shanghai',
            'THEME=default',
            '',
            'DB_TYPE=mysql',
            envLine('DB_HOST', $dbHost),
            envLine('DB_PORT', $dbPort),
            envLine('DB_NAME', $dbName),
            envLine('DB_USER', $dbUser),
            envLine('DB_PASS', $dbPass),
            envLine('DB_PREFIX', $dbPrefix),
            'DB_CHARSET=utf8mb4',
            '',
        ]);

        if (@file_put_contents($root . '/.env', $env) === false) {
            $errors[] = '无法写入 .env（请检查根目录权限）';
        } elseif (@file_put_contents($lockFile, date('Y-m-d H:i:s') . "\n") === false) {
            $errors[] = '无法写入 storage/install.lock';
        } else {
            // 探测伪静态是否生效：能正常返回 /admin/login 就用伪静态，否则退回动态（带 index.php）
            $urlMode = 'plain';

            if ($siteUrl !== '' && isset($pdo) && $pdo instanceof PDO) {
                $probe = rtrim($siteUrl, '/') . '/admin/login';
                $ctx   = stream_context_create([
                    'http' => [
                        'timeout'       => 5,
                        'ignore_errors' => true,
                        'header'        => "User-Agent: nbblog-installer\r\n",
                    ],
                    'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
                ]);

                @file_get_contents($probe, false, $ctx);

                $code = 0;

                if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', (string) $http_response_header[0], $m)) {
                    $code = (int) $m[1];
                }

                $urlMode = $code === 200 ? 'pretty' : 'plain';

                try {
                    $stmt = $pdo->prepare(sprintf(
                        'INSERT INTO `%ssettings` (`group_name`,`item_key`,`item_value`,`autoload`,`update_time`)
                         VALUES (?,?,?,1,NOW())
                         ON DUPLICATE KEY UPDATE `item_value` = VALUES(`item_value`)',
                        $dbPrefix
                    ));
                    $stmt->execute(['site', 'site.url_mode', $urlMode]);
                } catch (Throwable $e) {
                    // 探测结果写不进去也不影响安装，保持 auto
                }
            }

            $done     = true;
            $adminUrl = ($siteUrl !== '' ? rtrim($siteUrl, '/') : '')
                . ($urlMode === 'plain' ? '/index.php/admin/login' : '/admin/login');
            $urlModeLabel = $urlMode === 'plain' ? '动态（带 index.php）' : '伪静态';
        }
    }
}

$action = h((string) ($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'));
$allOk  = !in_array(false, array_values($checks), true);
?><!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装 nbblog</title>
<style>
    :root { --accent:#3366ff; --border:#e3e8ef; --muted:#6b7688; --ok:#12a150; --err:#e5484d; }
    * { box-sizing: border-box; }
    body { margin:0; background:#f5f7fa; color:#1b2333; font:15px/1.7 -apple-system,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif; }
    .wrap { max-width:760px; margin:48px auto; padding:0 20px 60px; }
    h1 { font-size:26px; margin:0 0 4px; }
    .sub { color:var(--muted); margin:0 0 26px; }
    .card { background:#fff; border:1px solid var(--border); border-radius:14px; padding:24px; margin-bottom:18px;
            box-shadow:0 1px 2px rgba(16,24,40,.04),0 8px 24px rgba(16,24,40,.05); }
    h2 { font-size:16px; margin:0 0 16px; }
    .checks { display:grid; grid-template-columns:1fr 1fr; gap:8px 18px; margin:0; padding:0; list-style:none; }
    .checks li { color:var(--muted); font-size:14px; }
    .ok { color:var(--ok); } .no { color:var(--err); }
    .grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    label { display:block; font-size:13px; color:var(--muted); margin-bottom:6px; }
    input { width:100%; padding:10px 12px; border:1px solid var(--border); border-radius:9px; font-size:15px; background:#fafbfd; }
    input:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px rgba(51,102,255,.14); background:#fff; }
    .field { margin-bottom:14px; }
    .btn { display:inline-block; width:100%; padding:12px; border:0; border-radius:10px; background:var(--accent);
           color:#fff; font-size:15px; cursor:pointer; margin-top:6px; }
    .btn:hover { filter:brightness(1.05); }
    .alert { padding:10px 14px; border-radius:9px; margin-bottom:14px; font-size:14px; }
    .alert-error { background:#fdecec; color:var(--err); }
    .alert-ok { background:#e9f8f0; color:var(--ok); }
    code { background:#eef1f6; padding:2px 6px; border-radius:5px; font-size:.9em; }
    .tip { font-size:13px; color:var(--muted); margin-top:14px; }
    a { color:var(--accent); }
</style>
</head>
<body>
<div class="wrap">
    <h1>nbblog 安装向导</h1>
    <p class="sub">零框架依赖的轻量博客程序 · 版本 2.0.0</p>

    <?php if ($installed): ?>
        <div class="card">
            <h2>已安装</h2>
            <p>检测到 <code>storage/install.lock</code>，程序已经安装完成。</p>
            <p>如需重新安装，请先删除 <code>storage/install.lock</code>（会清空数据库表）。</p>
            <p>请访问 <code>/admin/login</code> 进入后台。</p>
        </div>
    <?php elseif ($done): ?>
        <div class="card">
            <div class="alert alert-ok">安装成功，数据表前缀为 <code><?= h($form['db_prefix']) ?></code>。</div>
            <h2>下一步</h2>
            <ul>
                <li>后台地址：<a href="<?= h($adminUrl) ?>"><?= h($adminUrl) ?></a>
                    <span style="color:#8b93a4;font-size:12.5px">（连接方式：<?= h($urlModeLabel ?? '自动') ?>）</span>
                </li>
                <li>管理员账号：<code><?= h($form['admin_user']) ?></code></li>
                <li>安全建议：删除 <code>install/</code> 目录，并将 <code>.env</code> 权限设为 600</li>
            </ul>
        </div>
    <?php else: ?>
        <div class="card">
            <h2>环境检查</h2>
            <ul class="checks">
                <?php foreach ($checks as $label => $pass): ?>
                    <li class="<?= $pass ? 'ok' : 'no' ?>"><?= $pass ? '✓' : '✕' ?> <?= h($label) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <?php if ($errors !== []): ?>
            <div class="alert alert-error"><?= implode('<br>', array_map('h', $errors)) ?></div>
        <?php endif; ?>

        <form class="card" method="post" action="<?= $action ?>" autocomplete="off">
            <h2>站点信息</h2>
            <div class="field">
                <label>站点名称</label>
                <input type="text" name="site_name" value="<?= h($form['site_name']) ?>" required>
            </div>
            <div class="field">
                <label>站点地址（留空自动识别）</label>
                <input type="text" name="site_url" value="<?= h($form['site_url']) ?>" placeholder="https://example.com">
            </div>

            <h2 style="margin-top:24px">数据库</h2>
            <div class="grid">
                <div class="field">
                    <label>主机</label>
                    <input type="text" name="db_host" value="<?= h($form['db_host']) ?>" required>
                </div>
                <div class="field">
                    <label>端口</label>
                    <input type="text" name="db_port" value="<?= h($form['db_port']) ?>" required>
                </div>
                <div class="field">
                    <label>数据库名（不存在会自动创建）</label>
                    <input type="text" name="db_name" value="<?= h($form['db_name']) ?>" required>
                </div>
                <div class="field">
                    <label>表前缀</label>
                    <input type="text" name="db_prefix" value="<?= h($form['db_prefix']) ?>" required>
                </div>
                <div class="field">
                    <label>用户名</label>
                    <input type="text" name="db_user" value="<?= h($form['db_user']) ?>" required>
                </div>
                <div class="field">
                    <label>密码</label>
                    <input type="password" name="db_pass" value="<?= h($form['db_pass']) ?>">
                </div>
            </div>

            <h2 style="margin-top:24px">管理员</h2>
            <div class="grid">
                <div class="field">
                    <label>账号</label>
                    <input type="text" name="admin_user" value="<?= h($form['admin_user']) ?>" required>
                </div>
                <div class="field">
                    <label>密码（至少 6 位）</label>
                    <input type="password" name="admin_pass" required>
                </div>
                <div class="field">
                    <label>邮箱（选填，用于登录与通知）</label>
                    <input type="text" name="admin_email" value="<?= h($form['admin_email']) ?>">
                </div>
            </div>

            <button class="btn" type="submit" <?= $allOk ? '' : 'disabled' ?>>开始安装</button>
            <?php if (!$allOk): ?>
                <p class="tip">请先解决上面标红的检查项。</p>
            <?php else: ?>
                <p class="tip">安装过程会创建 <?= h($form['db_prefix']) ?> 前缀的 18 张数据表。</p>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
