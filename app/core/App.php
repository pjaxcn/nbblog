<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 应用容器与启动流程
 */
final class App
{
    private static ?self $instance = null;

    private Router $router;

    /** @var array<string, mixed> */
    private array $bindings = [];

    private bool $booted = false;

    private function __construct()
    {
        $this->router = new Router();
    }

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function bind(string $id, callable|object $resolver): void
    {
        $this->bindings[$id] = $resolver;
    }

    public function make(string $id): mixed
    {
        if (!isset($this->bindings[$id])) {
            return new $id();
        }

        $resolver = $this->bindings[$id];

        return is_callable($resolver) ? $resolver($this) : $resolver;
    }

    public function run(): void
    {
        $request = Request::capture();

        try {
            $this->boot();

            $response = $this->router->dispatch($request);
        } catch (HttpException $e) {
            $response = $this->errorResponse($e->getStatusCode(), $e->getMessage(), $request);
        } catch (\Throwable $e) {
            Log::error($e->getMessage(), [
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
                'trace' => explode("\n", $e->getTraceAsString())[0] ?? '',
            ]);

            $debug   = Config::bool('APP_DEBUG', false);
            $message = $debug
                ? $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine()
                : '服务器内部错误，请稍后再试';

            $response = $this->errorResponse(500, $message, $request);
        }

        $response->send();

        Hook::run('response.after', ['response' => $response]);
    }

    private function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $this->booted = true;

        Hook::run('app.boot', ['app' => $this]);

        // 加载已启用插件（插件在此注册钩子，也可注册自己的路由）
        try {
            \Nb\Model\PluginModel::boot();
        } catch (\Throwable $e) {
            Log::error('插件加载异常', ['message' => $e->getMessage()]);
        }

        $routes = require NB_ROOT . '/app/routes.php';
        $routes($this->router);
    }

    private function errorResponse(int $status, string $message, Request $request): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['code' => $status, 'msg' => $message], $status);
        }

        if (View::path('error') === null) {
            return Response::html(
                '<!doctype html><meta charset="utf-8"><title>' . $status . '</title>'
                . '<div style="font-family:system-ui;padding:60px;text-align:center">'
                . '<h1 style="font-size:64px;margin:0">' . $status . '</h1><p>' . e($message) . '</p></div>',
                $status
            );
        }

        return new Response(View::capture('error', ['status' => $status, 'message' => $message]), $status);
    }
}
