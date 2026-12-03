<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 登录防爆破
 *
 * 按「账号 + IP」组合统计，避免两个副作用：
 *   · 只按账号统计 → 别人知道你的用户名就能故意把你锁死
 *   · 只按 IP 统计   → 同一出口 IP 的多个用户会互相牵连
 *
 * 规则：
 *   窗口内失败 ≥3 次 → 下次登录要填算术题
 *   窗口内失败 ≥5 次 → 锁定 15 分钟（期间密码正确也拒绝）
 *   登录成功         → 计数清零
 */
final class LoginGuard
{
    /** 统计窗口：15 分钟 */
    private const WINDOW = 900;

    /** 窗口内失败达到这个数就锁定 */
    private const MAX_FAIL = 5;

    /** 锁定时长：15 分钟 */
    private const LOCK_SECONDS = 900;

    /** 失败几次后要求验证码 */
    private const CAPTCHA_AFTER = 3;

    /** 表是否已确认存在（每个请求只检查一次） */
    private static bool $ready = false;

    /**
     * 首次使用时确保表存在
     *
     * 在线更新只覆盖 app/、install/、version.json，**不会执行 database.sql 里的新表语句**。
     * 老站点升级上来后如果没有这张表，写失败记录会被 try/catch 吞掉，
     * 防护就变成「不报错也不生效」的静默失效。这里自动补建，规避这个问题。
     */
    private static function ensureTable(): void
    {
        if (self::$ready) {
            return;
        }

        self::$ready = true;

        try {
            $table = '`' . DB::prefix() . 'login_attempts`';

            DB::pdo()->exec(
                'CREATE TABLE IF NOT EXISTS ' . $table . ' ('
                . '`id` int unsigned NOT NULL AUTO_INCREMENT,'
                . "`attempt_key` char(32) NOT NULL DEFAULT '',"
                . "`account` varchar(120) NOT NULL DEFAULT '',"
                . "`ip` varchar(45) NOT NULL DEFAULT '',"
                . "`fail_count` smallint unsigned NOT NULL DEFAULT '0',"
                . '`locked_until` datetime DEFAULT NULL,'
                . '`last_fail_time` datetime DEFAULT NULL,'
                . '`create_time` datetime DEFAULT NULL,'
                . '`update_time` datetime DEFAULT NULL,'
                . 'PRIMARY KEY (`id`),'
                . 'UNIQUE KEY `uk_attempt` (`attempt_key`),'
                . 'KEY `idx_update` (`update_time`)'
                . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='登录失败记录（防爆破）'"
            );
        } catch (\Throwable $e) {
            Log::warning('登录防护表初始化失败', ['message' => $e->getMessage()]);
        }
    }

    /** 记录一次失败，返回当前窗口内的累计失败次数 */
    public static function fail(string $account, string $ip): int
    {
        self::ensureTable();

        $key = self::key($account, $ip);
        $now = date('Y-m-d H:i:s');

        $row = null;

        try {
            $row = DB::table('login_attempts')->where('attempt_key', $key)->first();
        } catch (\Throwable $e) {
            return 0;
        }

        if ($row === null) {
            try {
                DB::table('login_attempts')->insert([
                    'attempt_key'    => $key,
                    'account'        => mb_substr($account, 0, 120),
                    'ip'             => mb_substr($ip, 0, 45),
                    'fail_count'     => 1,
                    'locked_until'   => null,
                    'last_fail_time' => $now,
                    'create_time'    => $now,
                    'update_time'    => $now,
                ]);
            } catch (\Throwable $e) {
                // 表不存在等情况直接放过，不能因为风控挂掉登录本身
            }

            return 1;
        }

        $last      = (string) ($row['last_fail_time'] ?? '');
        $lockUntil = (string) ($row['locked_until'] ?? '');
        $count     = (int) ($row['fail_count'] ?? 0);

        // 上次失败已超出窗口、且当前不在锁定中 → 重新开始计数
        if ($last !== ''
            && (time() - strtotime($last)) > self::WINDOW
            && ($lockUntil === '' || strtotime($lockUntil) < time())
        ) {
            $count = 0;
        }

        $count++;

        $data = [
            'fail_count'     => $count,
            'last_fail_time' => $now,
            'update_time'    => $now,
        ];

        if ($count >= self::MAX_FAIL) {
            $data['locked_until'] = date('Y-m-d H:i:s', time() + self::LOCK_SECONDS);
        }

        try {
            DB::table('login_attempts')->where('attempt_key', $key)->update($data);
        } catch (\Throwable $e) {
            // 同上，写失败不影响主流程
        }

        // 顺手清理 30 天前的旧记录（千分之一概率触发，避免每次都删）
        if (random_int(1, 1000) === 1) {
            self::gc();
        }

        return $count;
    }

    /** 剩余锁定秒数，0 表示没被锁 */
    public static function lockedFor(string $account, string $ip): int
    {
        self::ensureTable();

        try {
            $row = DB::table('login_attempts')->where('attempt_key', self::key($account, $ip))->first();
        } catch (\Throwable $e) {
            return 0;
        }

        if ($row === null) {
            return 0;
        }

        $until = (string) ($row['locked_until'] ?? '');

        if ($until === '') {
            return 0;
        }

        $left = strtotime($until) - time();

        return $left > 0 ? $left : 0;
    }

    /** 当前窗口内的失败次数（超窗口的旧记录视为 0） */
    public static function failCount(string $account, string $ip): int
    {
        self::ensureTable();

        try {
            $row = DB::table('login_attempts')->where('attempt_key', self::key($account, $ip))->first();
        } catch (\Throwable $e) {
            return 0;
        }

        if ($row === null) {
            return 0;
        }

        $last = (string) ($row['last_fail_time'] ?? '');

        if ($last !== '' && (time() - strtotime($last)) > self::WINDOW) {
            return 0;
        }

        return (int) ($row['fail_count'] ?? 0);
    }

    /** 这次登录是否必须填验证码 */
    public static function needsCaptcha(string $account, string $ip): bool
    {
        return self::failCount($account, $ip) >= self::CAPTCHA_AFTER;
    }

    /**
     * 只按 IP 判断要不要出验证码
     *
     * GET 打开登录页时还不知道用户会填哪个账号，只能看这个 IP 最近有没有反复失败，
     * 免得分明已经被盯上了、页面还干干净净地让人试。
     */
    public static function ipNeedsCaptcha(string $ip): bool
    {
        self::ensureTable();

        if ($ip === '') {
            return false;
        }

        try {
            $rows = DB::table('login_attempts')
                ->where('ip', $ip)
                ->whereRaw('`last_fail_time` > ?', [date('Y-m-d H:i:s', time() - self::WINDOW)])
                ->get();
        } catch (\Throwable $e) {
            return false;
        }

        foreach ((array) $rows as $row) {
            if ((int) ($row['fail_count'] ?? 0) >= self::CAPTCHA_AFTER) {
                return true;
            }
        }

        return false;
    }

    /** 该 IP 最近是否被锁（锁定期间连页面都提示一下） */
    public static function ipLockedFor(string $ip): int
    {
        self::ensureTable();

        if ($ip === '') {
            return 0;
        }

        try {
            $rows = DB::table('login_attempts')->where('ip', $ip)->get();
        } catch (\Throwable $e) {
            return 0;
        }

        $max = 0;

        foreach ((array) $rows as $row) {
            $until = (string) ($row['locked_until'] ?? '');

            if ($until === '') {
                continue;
            }

            $left = strtotime($until) - time();

            if ($left > $max) {
                $max = $left;
            }
        }

        return $max > 0 ? $max : 0;
    }

    /** 登录成功，清零 */
    public static function clear(string $account, string $ip): void
    {
        self::ensureTable();

        try {
            DB::table('login_attempts')->where('attempt_key', self::key($account, $ip))->delete();
        } catch (\Throwable $e) {
            // 忽略
        }
    }

    /** 清理 30 天前的记录 */
    public static function gc(): void
    {
        try {
            DB::table('login_attempts')
                ->whereRaw('`update_time` < ?', [date('Y-m-d H:i:s', time() - 2592000)])
                ->delete();
        } catch (\Throwable $e) {
            // 忽略
        }
    }

    /** 锁定提示文案（按剩余分钟取整，最少说 1 分钟） */
    public static function lockMessage(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));

        return '尝试次数过多，请 ' . $minutes . ' 分钟后再试';
    }

    private static function key(string $account, string $ip): string
    {
        return md5(strtolower(trim($account)) . '|' . $ip);
    }
}
