<?php
declare(strict_types=1);

/**
 * nbblog 唯一入口（前后台共用，按路由分流）
 */
define('NB_ROOT', __DIR__);
define('NB_START', microtime(true));

require NB_ROOT . '/app/bootstrap.php';

\Nb\Core\App::instance()->run();
