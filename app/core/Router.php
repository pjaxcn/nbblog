<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 路由：静态优先、支持 {param} 占位与中间件
 */
final class Router
{
    /** @var array<string, array<int, array{regex:string, params:array<string>, handler:mixed, middleware:array}> */
    private array $routes = ['GET' => [], 'POST' => [], 'PUT' => [], 'PATCH' => [], 'DELETE' => []];

    private string $prefix = '';
    private array $middleware = [];

    public function get(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    public function post(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    public function any(string $path, mixed $handler, array $middleware = []): void
    {
        foreach (array_keys($this->routes) as $method) {
            $this->add($method, $path, $handler, $middleware);
        }
    }

    /** 路由分组：统一前缀与中间件 */
    public function group(string $prefix, callable $callback, array $middleware = []): void
    {
        $prevPrefix = $this->prefix;
        $prevMw     = $this->middleware;

        $this->prefix     = $prevPrefix . '/' . trim($prefix, '/');
        $this->middleware = array_merge($prevMw, $middleware);

        $callback($this);

        $this->prefix     = $prevPrefix;
        $this->middleware = $prevMw;
    }

    private function add(string $method, string $path, mixed $handler, array $middleware): void
    {
        $full = rtrim($this->prefix . '/' . trim($path, '/'), '/');
        $full = $full === '' ? '/' : $full;

        $params = [];
        $regex  = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/',
            static function (array $m) use (&$params): string {
                $params[] = $m[1];
                return '([^/]+)';
            },
            $full
        );

        $this->routes[$method][] = [
            'regex'      => '#^' . ($regex === null ? preg_quote($full, '#') : $regex) . '$#',
            'params'     => $params,
            'handler'    => $handler,
            'middleware' => array_merge($this->middleware, $middleware),
            'static'     => $params === [],
        ];
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path   = $request->path();

        if (!isset($this->routes[$method])) {
            throw new HttpException(405, '不支持的请求方式');
        }

        // 静态路由优先，避免被 {param} 抢占
        $candidates = $this->routes[$method];

        usort($candidates, static fn (array $a, array $b): int => $a['static'] === $b['static'] ? 0 : ($a['static'] ? -1 : 1));

        foreach ($candidates as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            $args = [];
            foreach ($route['params'] as $index => $name) {
                $value = $matches[$index + 1] ?? null;

                // 路径参数可能是 URL 编码（中文 slug 等），这里解码后再交给控制器
                if (is_string($value) && $value !== '' && str_contains($value, '%')) {
                    $value = rawurldecode($value);
                }

                $args[$name] = $value;
            }

            foreach ($route['middleware'] as $middleware) {
                $result = $middleware($request);
                if ($result instanceof Response) {
                    return $result;
                }
            }

            return $this->call($route['handler'], $request, $args);
        }

        throw new HttpException(404, '页面不存在：' . $path);
    }

    private function call(mixed $handler, Request $request, array $args): Response
    {
        if (is_callable($handler)) {
            $result = $handler($request, ...array_values($args));
        } elseif (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            $instance = is_object($class) ? $class : new $class();
            $result   = $instance->{$method}($request, ...array_values($args));
        } else {
            throw new HttpException(500, '路由处理器无效');
        }

        if ($result instanceof Response) {
            return $result;
        }

        if ($result === null) {
            throw new HttpException(500, '路由未返回响应');
        }

        return Response::html((string) $result);
    }
}
