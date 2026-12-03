<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * HTTP 异常，用于在任意位置中断请求并渲染错误页
 */
final class HttpException extends \RuntimeException
{
    public function __construct(private int $statusCode = 404, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::defaultMessage($statusCode));
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    private static function defaultMessage(int $status): string
    {
        return match ($status) {
            400     => '请求参数有误',
            401     => '请先登录',
            403     => '没有访问权限',
            404     => '页面不存在',
            405     => '请求方式不被允许',
            429     => '请求过于频繁，请稍后再试',
            default => '服务器内部错误',
        };
    }
}
