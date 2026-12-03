<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 钩子：动作型（run）、过滤型（filter）、输出型（render）
 */
final class Hook
{
    /** @var array<string, array<int, array<int, callable>>> */
    private static array $listeners = [];

    public static function add(string $name, callable $callback, int $priority = 10): void
    {
        self::$listeners[$name][$priority][] = $callback;
        ksort(self::$listeners[$name]);
    }

    public static function has(string $name): bool
    {
        return !empty(self::$listeners[$name]);
    }

    /** 动作：只通知，忽略返回值 */
    public static function run(string $name, array $args = []): void
    {
        foreach (self::sorted($name) as $callback) {
            $callback(...array_values($args));
        }
    }

    /** 过滤：依次加工并返回最终值 */
    public static function filter(string $name, mixed $value, array $args = []): mixed
    {
        foreach (self::sorted($name) as $callback) {
            $value = $callback($value, ...array_values($args));
        }

        return $value;
    }

    /** 输出：收集所有监听器的输出并拼接 */
    public static function render(string $name, array $args = []): string
    {
        $html = '';

        foreach (self::sorted($name) as $callback) {
            ob_start();
            $callback(...array_values($args));
            $html .= (string) ob_get_clean();
        }

        return $html;
    }

    public static function remove(string $name): void
    {
        unset(self::$listeners[$name]);
    }

    public static function all(): array
    {
        return self::$listeners;
    }

    private static function sorted(string $name): array
    {
        if (empty(self::$listeners[$name])) {
            return [];
        }

        $callbacks = [];
        foreach (self::$listeners[$name] as $group) {
            foreach ($group as $callback) {
                $callbacks[] = $callback;
            }
        }

        return $callbacks;
    }
}
