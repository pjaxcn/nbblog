<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 按天滚动日志：storage/log/YYYY-MM-DD.log
 */
final class Log
{
    private static string $dir = '';

    public static function write(string $level, string $message, array $context = []): void
    {
        $dir = self::$dir !== '' ? self::$dir : NB_ROOT . '/storage/log';

        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $line = sprintf(
            "[%s] %s: %s%s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $message,
            $context === [] ? '' : ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ''
        );

        @file_put_contents($dir . '/' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    public static function debug(string $message, array $context = []): void
    {
        if (Config::bool('APP_DEBUG', false)) {
            self::write('debug', $message, $context);
        }
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }
}
