<?php
declare(strict_types=1);

/**
 * 引导文件：自动加载、配置、会话、错误处理
 */

if (!defined('NB_ROOT')) {
    exit('Direct access denied');
}

// ---------------------------------------------------------------- 自动加载
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Nb\\')) {
        return;
    }

    $relative = substr($class, 3);
    $parts    = explode('\\', $relative);
    $file      = array_pop($parts);
    $namespace = strtolower((string) array_shift($parts));

    $map = [
        'core'       => 'core',
        'controller' => 'controllers',
        'model'      => 'models',
    ];

    if (!isset($map[$namespace])) {
        return;
    }

    $dirs = array_map(static fn (string $s): string => strtolower($s), $parts);
    $path = NB_ROOT . '/app/' . $map[$namespace]
        . ($dirs ? '/' . implode('/', $dirs) : '')
        . '/' . $file . '.php';

    if (is_file($path)) {
        require $path;
    }
});

// ---------------------------------------------------------------- 版本号
$nbVersion = require NB_ROOT . '/app/version.php';
define('NB_VERSION', $nbVersion['version']);

require NB_ROOT . '/app/helpers.php';

\Nb\Core\Config::load(NB_ROOT . '/.env');

error_reporting(E_ALL);
ini_set('display_errors', \Nb\Core\Config::bool('APP_DEBUG', false) ? '1' : '0');
date_default_timezone_set((string) \Nb\Core\Config::get('APP_TIMEZONE', 'Asia/Shanghai'));

// ---------------------------------------------------------------- 会话
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 86400 * 7,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on'),
    ]);
    session_name('NBSESSID');
    session_start();
}

// ---------------------------------------------------------------- 未安装引导
if (PHP_SAPI !== 'cli' && !is_file(NB_ROOT . '/storage/install.lock')) {
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    if (!str_contains($uri, '/install')) {
        header('Location: ' . \Nb\Core\Request::basePath() . '/install/', true, 302);
        exit;
    }
}
