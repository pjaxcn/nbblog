<?php
declare(strict_types=1);

namespace Nb\Controller\Admin;

use Nb\Core\Auth;
use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\Request;
use Nb\Core\Response;
use Nb\Core\View;
use Nb\Model\UpdateModel;

/**
 * 后台程序更新
 */
final class UpdateController
{
    private const SESSION_KEY = 'nb_update_result';

    public function index(Request $request): Response
    {
        $result = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        $history = [];

        try {
            $history = DB::table('updates')->where('type', 'update')->orderBy('id', 'DESC')->limit(10)->get();
        } catch (\Throwable) {
            $history = [];
        }

        return View::render('admin/update/index', [
            'title'   => '程序更新',
            'current' => NB_VERSION,
            'source'  => UpdateModel::sourceUrl(),
            'isStore' => UpdateModel::isStoreSource(),
            'env'     => UpdateModel::environment(),
            'result'  => is_array($result) ? $result : null,
            'history' => $history,
        ], 'admin/layout');
    }

    public function check(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/update'));
        }

        $result = UpdateModel::check();
        $_SESSION[self::SESSION_KEY] = $result;

        // AJAX：直接把结果区块渲染成 HTML 片段回去，前端替换即可
        if ($ajax) {
            $html = $this->renderResult($result);

            return Response::json([
                'code' => 0,
                'data' => [
                    'html'       => $html,
                    'ok'         => (bool) ($result['ok'] ?? false),
                    'has_update' => (bool) ($result['has_update'] ?? false),
                    'message'    => (string) ($result['message'] ?? ''),
                ],
            ]);
        }

        // 只有失败时才用 flash 提示；「已是最新版本 / 发现新版本」由页面内区块展示，
        // 避免同一个结果出现两条重复提示
        if (!$result['ok']) {
            flash('error', $result['message']);
        }

        return Response::redirect(url('/admin/update'));
    }

    /** 渲染「检查结果」片段（与页面首屏共用同一份模板） */
    private function renderResult(array $result): string
    {
        $file = NB_ROOT . '/app/views/admin/update/result.php';

        if (!is_file($file)) {
            return '';
        }

        ob_start();

        try {
            (static function (string $__file, array $result): void {
                include $__file;
            })($file, $result);
        } catch (\Throwable $e) {
            ob_end_clean();

            return '<div class="alert alert-error mb-16">结果渲染失败：' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . '</div>';
        }

        return (string) ob_get_clean();
    }

    public function apply(Request $request): Response
    {
        $ajax = $request->wantsJson() || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');

        if (!csrf_verify()) {
            if ($ajax) {
                return Response::json(['code' => 1, 'msg' => '页面已过期，请刷新后重试'], 419);
            }

            flash('error', '页面已过期，请刷新后重试');

            return Response::redirect(url('/admin/update'));
        }

        // 更新页默认勾选「升级前备份数据库」，传 0 表示跳过
        $backupDb = $request->str('backup_db', '1') === '1';

        // AJAX：走 SSE，边升级边把日志推给前端
        if ($ajax) {
            $this->applyStream($backupDb);
        }

        $result = UpdateModel::apply($backupDb);

        if ($result['ok']) {
            // 成功不再弹顶部绿色横幅：结果由页面里的「升级结果」面板 + 右上角胶囊提示，
            // 横幅会和面板重复，看着也碍事
            Log::info('升级成功', ['user' => Auth::id(), 'to' => $result['message']]);
        } else {
            flash('error', $result['message']);
            Log::error('升级失败', ['user' => Auth::id(), 'message' => $result['message'], 'log' => $result['log']]);
        }

        $_SESSION[self::SESSION_KEY] = [
            'ok'      => $result['ok'],
            'applied' => true,
            'log'     => $result['log'],
        ];

        return Response::redirect(url('/admin/update'));
    }

    /**
     * 升级过程用 SSE 实时推送日志
     *
     * 注意：升级会覆盖 app/ 目录（包括本文件），但当前请求已加载到内存，不影响执行。
     */
    private function applyStream(bool $backupDb): never
    {
        // 关掉所有输出缓冲，并告诉 nginx 别缓存
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        @set_time_limit(300);
        ignore_user_abort(true);

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Accel-Buffering: no');
        header('Connection: keep-alive');

        $emit = static function (string $event, array $payload): void {
            echo 'event: ' . $event . "\n";
            echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";

            if (ob_get_level() > 0) {
                @ob_flush();
            }

            @flush();
        };

        $emit('log', ['line' => '开始升级，请勿关闭页面…']);

        $onLog = static function (string $line) use ($emit): void {
            $emit('log', ['line' => $line]);
        };

        try {
            $result = UpdateModel::apply($backupDb, $onLog);
        } catch (\Throwable $e) {
            $result = [
                'ok'      => false,
                'message' => '升级异常：' . $e->getMessage(),
                'log'     => [],
            ];
        }

        $_SESSION[self::SESSION_KEY] = [
            'ok'      => (bool) $result['ok'],
            'applied' => true,
            'log'     => array_values((array) ($result['log'] ?? [])),
        ];

        if ($result['ok']) {
            Log::info('升级成功', ['user' => Auth::id(), 'to' => $result['message']]);
        } else {
            Log::error('升级失败', [
                'user'    => Auth::id(),
                'message' => $result['message'],
                'log'     => $result['log'] ?? [],
            ]);
        }

        $emit('done', [
            'ok'      => (bool) $result['ok'],
            'message' => (string) ($result['message'] ?? ''),
            'log'     => array_values((array) ($result['log'] ?? [])),
        ]);

        exit;
    }
}
