<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 响应封装
 */
final class Response
{
    private string $body;
    private int $status;
    private array $headers;

    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->body    = $body;
        $this->status  = $status;
        $this->headers = $headers + ['Content-Type' => 'text/html; charset=UTF-8'];
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return new self($json === false ? '{}' : $json, $status, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    /** 以附件形式输出文件 */
    public static function file(string $path, string $downloadName = ''): self
    {
        $content = (string) file_get_contents($path);
        $name    = $downloadName !== '' ? $downloadName : basename($path);

        return new self($content, 200, [
            'Content-Type'        => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . str_replace('"', '', $name) . '"',
            'Content-Length'      => (string) strlen($content),
        ]);
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }

            header('X-Content-Type-Options: nosniff');
        }

        echo $this->body;
    }
}
