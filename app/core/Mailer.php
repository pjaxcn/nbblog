<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 极简 SMTP 发信（ssl / starttls / 无加密），不依赖 Composer
 */
final class Mailer
{
    /** 读取邮件配置（来源：后台「站点设置 → 邮件通知」） */
    public static function config(): array
    {
        $username = (string) setting('mail.username', '');

        return [
            'enabled'    => (string) setting('mail.enabled', '0') === '1',
            'host'       => trim((string) setting('mail.host', '')),
            'port'       => (int) setting('mail.port', '465'),
            'encryption' => strtolower((string) setting('mail.encryption', 'ssl')),
            'username'   => $username,
            'password'   => (string) setting('mail.password', ''),
            'from'       => trim((string) setting('mail.from', '')) ?: $username,
            'from_name'  => (string) setting('mail.from_name', (string) setting('site.name', 'nbblog')),
        ];
    }

    public static function enabled(): bool
    {
        $config = self::config();

        return $config['enabled'] && $config['host'] !== '';
    }

    /**
     * 发送 HTML 邮件
     *
     * @return array{ok:bool, message:string}
     */
    public static function send(string $to, string $subject, string $html): array
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '收件邮箱格式不正确'];
        }

        $config = self::config();

        if (!$config['enabled']) {
            return ['ok' => false, 'message' => '邮件服务未启用（站点设置 → 邮件通知）'];
        }

        if ($config['host'] === '') {
            return ['ok' => false, 'message' => '未配置 SMTP 服务器'];
        }

        if ($config['from'] === '') {
            return ['ok' => false, 'message' => '未配置发件邮箱'];
        }

        try {
            self::smtp($config, $to, $subject, $html);

            return ['ok' => true, 'message' => '已发送'];
        } catch (\Throwable $e) {
            Log::error('邮件发送失败', ['to' => $to, 'message' => $e->getMessage()]);

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** 换行安全的 SMTP 会话 */
    private static function smtp(array $config, string $to, string $subject, string $html): void
    {
        $host    = $config['host'];
        $port    = $config['port'] > 0 ? $config['port'] : 465;
        $enc     = $config['encryption'];
        $remote  = ($enc === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ]);

        $socket = @stream_socket_client($remote, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            throw new \RuntimeException('无法连接 SMTP 服务器（' . ($errstr !== '' ? $errstr : (string) $errno) . '）');
        }

        stream_set_timeout($socket, 12);

        $read = static function () use ($socket): string {
            $data = '';

            while (($line = fgets($socket, 515)) !== false) {
                $data .= $line;

                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }

            return $data;
        };

        $command = static function (string $payload, array $expect = [250]) use ($socket, $read): string {
            fwrite($socket, $payload . "\r\n");
            $response = $read();
            $code     = (int) substr($response, 0, 3);

            if (!in_array($code, $expect, true)) {
                throw new \RuntimeException('SMTP 返回错误：' . trim($response));
            }

            return $response;
        };

        $read(); // 服务器问候

        $ehlo = 'EHLO ' . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $command($ehlo);

        if ($enc === 'tls') {
            $command('STARTTLS', [220]);

            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new \RuntimeException('STARTTLS 握手失败');
            }

            $command($ehlo);
        }

        if ($config['username'] !== '') {
            $command('AUTH LOGIN', [334]);
            $command(base64_encode($config['username']), [334]);
            $command(base64_encode($config['password']), [235]);
        }

        $from = $config['from'];
        $command('MAIL FROM:<' . $from . '>');
        $command('RCPT TO:<' . $to . '>', [250, 251]);
        $command('DATA', [354]);

        $headers = [
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode($config['from_name']) . '?= <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];

        $body = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html), 76, "\r\n");

        fwrite($socket, $body . "\r\n.\r\n");
        $response = $read();

        if ((int) substr($response, 0, 3) !== 250) {
            throw new \RuntimeException('邮件数据被拒绝：' . trim($response));
        }

        $command('QUIT', [221]);
        fclose($socket);
    }

    /** 统一的邮件外框 */
    public static function wrap(string $title, string $contentHtml): string
    {
        $siteName = (string) setting('site.name', 'nbblog');
        $siteUrl  = (string) setting('site.domain', '');
        $url      = $siteUrl !== '' ? rtrim($siteUrl, '/') : '';

        return '<div style="margin:0;padding:24px 12px;background:#f5f6f8;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,\'Helvetica Neue\',Arial,sans-serif">'
            . '<div style="max-width:520px;margin:0 auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 8px 24px rgba(20,24,32,.08)">'
            . '<div style="padding:20px 24px;background:linear-gradient(90deg,#2f8bfd,#6a5cff 52%,#a24bff);color:#fff">'
            . '<div style="font-size:16px;font-weight:700">' . e($siteName) . '</div>'
            . '<div style="font-size:12px;opacity:.85;margin-top:4px">' . e($title) . '</div>'
            . '</div>'
            . '<div style="padding:24px;color:#2b3038;font-size:14px;line-height:1.8">' . $contentHtml . '</div>'
            . '<div style="padding:14px 24px 20px;color:#8b93a1;font-size:12px;border-top:1px solid #eef0f3">'
            . '此邮件由系统自动发送，请勿直接回复。'
            . ($url !== '' ? ' <a href="' . e($url) . '" style="color:#3366ff;text-decoration:none">' . e($url) . '</a>' : '')
            . '</div></div></div>';
    }

    /** 评论通知：管理员 / 内容作者 / 被回复者 */
    public static function notifyComment(array $comment, array $content, ?array $parent = null): void
    {
        if (!self::enabled()) {
            return;
        }

        $siteName = (string) setting('site.name', 'nbblog');
        $base     = rtrim((string) setting('site.domain', ''), '/');
        $link     = $base . (string) ($content['url'] ?? '') . '#comments';
        $title    = (string) ($content['title'] ?? '');
        $author   = (string) ($comment['nickname'] ?? '访客');
        $body     = (string) ($comment['content'] ?? '');

        $html = self::wrap('收到新评论', '<p style="margin:0 0 12px">《' . e($title) . '》收到一条新评论：</p>'
            . '<div style="padding:12px 14px;background:#f7f8fa;border-radius:10px;border-left:3px solid #3366ff">'
            . '<div style="font-size:13px;color:#6b7280;margin-bottom:6px">' . e($author) . '</div>'
            . '<div style="white-space:pre-wrap">' . e(mb_substr($body, 0, 500)) . '</div></div>'
            . '<p style="margin:16px 0 0"><a href="' . e($link) . '" style="color:#3366ff">查看并回复 →</a></p>');

        $recipients = [];

        // 管理员 / 站长
        if ((string) setting('mail.notify_comment', '1') === '1') {
            $adminMail = trim((string) setting('mail.notify_email', ''));

            if ($adminMail === '') {
                $adminMail = trim((string) setting('site.social_mail', ''));
            }

            if ($adminMail !== '' && filter_var($adminMail, FILTER_VALIDATE_EMAIL)) {
                $recipients[$adminMail] = true;
            }
        }

        // 内容作者
        if ((string) setting('mail.notify_author', '1') === '1' && (int) ($content['author_id'] ?? 0) > 0) {
            $authorRow = DB::table('users')->where('id', (int) $content['author_id'])->first();

            if ($authorRow !== null && !empty($authorRow['email'])) {
                $recipients[(string) $authorRow['email']] = true;
            }
        }

        // 被回复者
        if ($parent !== null && (string) setting('mail.notify_reply', '1') === '1') {
            if (!empty($parent['email'])) {
                $recipients[(string) $parent['email']] = true;
            } elseif (!empty($parent['user_id'])) {
                $row = DB::table('users')->where('id', (int) $parent['user_id'])->first();

                if ($row !== null && !empty($row['email'])) {
                    $recipients[(string) $row['email']] = true;
                }
            }
        }

        // 评论者本人不用收
        if (!empty($comment['email'])) {
            unset($recipients[(string) $comment['email']]);
        }

        foreach (array_keys($recipients) as $to) {
            self::send($to, '【' . $siteName . '】新评论：' . mb_substr($title, 0, 30), $html);
        }
    }
}
