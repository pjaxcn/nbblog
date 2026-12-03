<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\Config;
use Nb\Core\DB;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\CommentModel;
use Nb\Model\ContentModel;

/**
 * 后台仪表盘
 */
final class DashboardController
{
    public function index(Request $request): Response
    {
        $db = ['ok' => false, 'version' => '', 'tables' => 0, 'error' => ''];

        try {
            $db['version'] = (string) DB::pdo()->query('SELECT VERSION()')->fetchColumn();
            $db['tables']  = (int) DB::pdo()->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
            $db['ok']      = true;
        } catch (\Throwable $e) {
            $db['error'] = $e->getMessage();
        }

        $contentStats = self::contentStats();
        $commentStats = CommentModel::counts();

        $recent = [];
        try {
            $recent = ContentModel::adminPaginate([], 1, 6)['items'];
        } catch (\Throwable) {
            $recent = [];
        }

        return View::render('admin/dashboard', [
            'title'  => '仪表盘',
            'stats'  => [
                'contents' => $contentStats['all'] ?? 0,
                'publish'  => $contentStats['publish'] ?? 0,
                'draft'    => $contentStats['draft'] ?? 0,
                'comments' => $commentStats['all'] ?? 0,
                'pending'  => $commentStats['pending'] ?? 0,
                'views'    => self::totalViews(),
            ],
            'recent' => $recent,
            'info'   => [
                'version'  => NB_VERSION,
                'php'      => PHP_VERSION,
                'theme'    => (string) Config::get('THEME', 'default'),
                'prefix'   => (string) Config::get('DB_PREFIX', 'nb_'),
                'database' => (string) Config::get('DB_NAME', ''),
                'user'     => (string) (Auth::user()['nickname'] ?? Auth::user()['username'] ?? ''),
            ],
            'db'     => $db,
        ], 'admin/layout');
    }

    /** @return array<string, int> */
    private static function contentStats(): array
    {
        $rows = DB::select(
            'SELECT `status`, COUNT(*) AS c FROM `' . DB::tableName('contents') . '` GROUP BY `status`'
        );

        $counts = ['all' => 0, 'publish' => 0, 'draft' => 0, 'pending' => 0, 'private' => 0, 'trash' => 0];

        foreach ($rows as $row) {
            $status          = (string) $row['status'];
            $counts[$status] = (int) $row['c'];

            if ($status !== 'trash') {
                $counts['all'] += (int) $row['c'];
            }
        }

        return $counts;
    }

    private static function totalViews(): int
    {
        try {
            return (int) DB::select(
                'SELECT COALESCE(SUM(`views`), 0) AS v FROM `' . DB::tableName('contents') . '` WHERE `status` = ?',
                ['publish']
            )[0]['v'];
        } catch (\Throwable) {
            return 0;
        }
    }
}
