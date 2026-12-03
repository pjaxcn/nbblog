<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;
use Nb\Core\Log;
use Nb\Core\Mailer;

/**
 * 邮箱验证码（注册验证 / 其他场景）
 */
final class EmailCodeModel
{
    public const PURPOSE_REGISTER = 'register';

    private static bool $tableReady = false;

    /** 首次使用时建表 */
    public static function ensureTable(): void
    {
        if (self::$tableReady) {
            return;
        }

        self::$tableReady = true;

        try {
            DB::statement(
                'CREATE TABLE IF NOT EXISTS `' . DB::tableName('email_codes') . '` ('
                . '`id` int unsigned NOT NULL AUTO_INCREMENT,'
                . '`email` varchar(120) NOT NULL DEFAULT \'\','
                . '`code` varchar(10) NOT NULL DEFAULT \'\','
                . '`purpose` varchar(20) NOT NULL DEFAULT \'\','
                . '`used` tinyint NOT NULL DEFAULT 0,'
                . '`ip` varchar(45) NOT NULL DEFAULT \'\','
                . '`expires_at` datetime DEFAULT NULL,'
                . '`create_time` datetime DEFAULT NULL,'
                . 'PRIMARY KEY (`id`),'
                . 'KEY `idx_email_purpose` (`email`, `purpose`)'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
        } catch (\Throwable $e) {
            Log::error('创建邮箱验证码表失败', ['message' => $e->getMessage()]);
        }
    }

    /**
     * 发送验证码
     *
     * @return array{ok:bool, message:string}
     */
    public static function send(string $email, string $purpose, string $ip = ''): array
    {
        self::ensureTable();

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => '请输入正确的邮箱'];
        }

        if (!Mailer::enabled()) {
            return ['ok' => false, 'message' => '站点还没配置邮件服务，暂时无法验证邮箱'];
        }

        // 限频：60 秒一次、每小时 5 次
        $recent = DB::table('email_codes')
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->whereRaw('`create_time` > ?', [date('Y-m-d H:i:s', time() - 60)])
            ->first();

        if ($recent !== null) {
            return ['ok' => false, 'message' => '验证码发送过于频繁，请 60 秒后再试'];
        }

        $hourly = DB::table('email_codes')
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->whereRaw('`create_time` > ?', [date('Y-m-d H:i:s', time() - 3600)])
            ->count();

        if ($hourly >= 5) {
            return ['ok' => false, 'message' => '发送次数过多，请稍后再试'];
        }

        $code = (string) random_int(100000, 999999);

        DB::table('email_codes')->insert([
            'email'       => $email,
            'code'        => $code,
            'purpose'     => $purpose,
            'used'        => 0,
            'ip'          => mb_substr($ip, 0, 45),
            'expires_at'  => date('Y-m-d H:i:s', time() + 900),
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        $siteName = (string) setting('site.name', 'nbblog');
        $title    = $purpose === self::PURPOSE_REGISTER ? '注册验证码' : '邮箱验证码';

        $html = Mailer::wrap($title, '<p style="margin:0 0 16px">你正在注册 <strong>' . e($siteName) . '</strong> 的账号，验证码如下（15 分钟内有效）：</p>'
            . '<div style="text-align:center;margin:8px 0 18px">'
            . '<span style="display:inline-block;padding:12px 22px;border-radius:10px;background:#f1f5ff;color:#2f5cff;font-size:26px;font-weight:700;letter-spacing:6px">' . e($code) . '</span>'
            . '</div>'
            . '<p style="margin:0;color:#6b7280;font-size:13px">如果这不是你本人的操作，请忽略本邮件。</p>');

        $result = Mailer::send($email, '【' . $siteName . '】' . $title, $html);

        if (!$result['ok']) {
            Log::warning('注册验证码邮件发送失败', ['email' => $email, 'message' => $result['message']]);

            return ['ok' => false, 'message' => '邮件发送失败：' . $result['message']];
        }

        return ['ok' => true, 'message' => '验证码已发送，请查收邮件（含垃圾箱）'];
    }

    /** 校验并消费验证码 */
    public static function verify(string $email, string $code, string $purpose): bool
    {
        self::ensureTable();

        $code = (string) preg_replace('/\D/', '', $code);

        if (strlen($code) !== 6) {
            return false;
        }

        $row = DB::table('email_codes')
            ->where('email', $email)
            ->where('code', $code)
            ->where('purpose', $purpose)
            ->where('used', 0)
            ->orderBy('id', 'DESC')
            ->first();

        if ($row === null) {
            return false;
        }

        if (strtotime((string) $row['expires_at']) < time()) {
            return false;
        }

        DB::table('email_codes')->where('id', (int) $row['id'])->update(['used' => 1]);

        return true;
    }
}
