<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 字符串工具
 */
final class Str
{
    /** 生成 URL 友好的 slug（保留中文，去掉标点） */
    public static function slug(string $text): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/[\s\x{3000}]+/u', '-', $text) ?? $text;
        $text = preg_replace('/[^\p{Han}\p{L}\p{N}\-_.]+/u', '', $text) ?? $text;
        $text = preg_replace('/-{2,}/', '-', $text) ?? $text;

        return trim(strtolower($text), '-_.');
    }

    public static function excerpt(string $html, int $length = 120): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($html)) ?? '');

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '…' : $text;
    }

    public static function limit(string $text, int $length, string $suffix = '…'): string
    {
        return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . $suffix : $text;
    }

    public static function random(int $length = 16): string
    {
        return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
    }

    /** 秒数转「x 分钟前」等相对时间 */
    public static function ago(string $datetime): string
    {
        $time = strtotime($datetime);

        if ($time === false) {
            return $datetime;
        }

        $diff = time() - $time;

        return match (true) {
            $diff < 60      => '刚刚',
            $diff < 3600    => intdiv($diff, 60) . ' 分钟前',
            $diff < 86400   => intdiv($diff, 3600) . ' 小时前',
            $diff < 2592000 => intdiv($diff, 86400) . ' 天前',
            default         => date('Y-m-d', $time),
        };
    }
}
