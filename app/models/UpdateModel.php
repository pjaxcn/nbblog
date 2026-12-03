<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\Config;
use Nb\Core\DB;
use Nb\Core\Log;

/**
 * 程序自更新
 *
 * 流程：检查 version.json → 下载 → sha256 校验 → 备份 DB 与代码 → 解压覆盖白名单
 *      → 执行 migrations/*.sql → 清理；任一步失败回滚代码
 */
final class UpdateModel
{
    /** 允许被更新包覆盖的目录/文件（相对项目根） */
    /**
     * 允许被更新包覆盖的目录/文件（相对项目根）
     *
     * 不含 themes/default：主题通过应用商店单独更新，程序升级不覆盖用户装的主题，
     * 避免把用户升级过的默认主题又打回旧版。
     */
    private const OVERWRITE = ['app', 'install', 'version.json'];

    /** 下载与解压的临时目录 */
    private static function tmpDir(): string
    {
        return NB_ROOT . '/storage/tmp';
    }

    private static function backupDir(): string
    {
        return NB_ROOT . '/storage/backups';
    }

    /** 默认更新源：应用商城的程序包接口 */
    private const STORE_API = 'https://store.pjax.cn/api/v1/app/latest';

    /** 更新源地址（.env 可覆盖，用于自建镜像；默认走商城） */
    public static function sourceUrl(): string
    {
        $override = trim((string) Config::get('UPDATE_URL', ''));

        if ($override !== '') {
            return $override;
        }

        // 老版本在设置里填过的地址仍然生效，避免升级后突然失效
        try {
            $legacy = trim((string) setting('update.url', ''));

            if ($legacy !== '') {
                return $legacy;
            }
        } catch (\Throwable) {
            // 忽略
        }

        return self::STORE_API;
    }

    /** 是否使用商城作为更新源 */
    public static function isStoreSource(): bool
    {
        return self::sourceUrl() === self::STORE_API;
    }

    /**
     * 拉取远端版本信息
     *
     * 兼容两种返回格式：
     *   A. 商城 API：{"code":0,"data":{version, package, sha256, …}}
     *   B. 老 version.json：{version, package, sha256, …}
     */
    public static function remote(): array
    {
        $url = self::sourceUrl();

        if ($url === '') {
            return ['ok' => false, 'message' => '未配置更新源', 'data' => []];
        }

        $context = stream_context_create([
            'http' => [
                'timeout'       => 12,
                'method'        => 'GET',
                'header'        => "User-Agent: nbblog/" . NB_VERSION . "\r\n",
                'ignore_errors' => true,
            ],
            'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);

        $raw = @file_get_contents($url, false, $context);

        if ($raw === false || trim($raw) === '') {
            return ['ok' => false, 'message' => '无法连接更新源（应用商城），请检查网络或稍后重试', 'data' => []];
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            return ['ok' => false, 'message' => '更新源返回的内容不是合法 JSON', 'data' => []];
        }

        // A. 商城 API
        if (array_key_exists('code', $decoded) && isset($decoded['data']) && is_array($decoded['data'])) {
            if ((int) $decoded['code'] !== 0) {
                return ['ok' => false, 'message' => (string) ($decoded['msg'] ?? '商城返回错误'), 'data' => []];
            }

            return self::normalize($url, $decoded['data']);
        }

        // B. 老 version.json
        return self::normalize($url, $decoded);
    }

    /** 归一化远端数据（补全相对下载地址、统一字段名） */
    private static function normalize(string $sourceUrl, array $data): array
    {
        $version = trim((string) ($data['version'] ?? ''));

        if ($version === '') {
            return ['ok' => false, 'message' => '更新源数据缺少 version', 'data' => []];
        }

        $package = trim((string) ($data['package'] ?? ''));

        // 商城返回的是站内相对路径，补成完整地址
        if ($package !== '' && str_starts_with($package, '/')) {
            $parts  = parse_url($sourceUrl);
            $scheme = (string) ($parts['scheme'] ?? 'https');
            $host   = (string) ($parts['host'] ?? '');

            if ($host !== '') {
                $package = $scheme . '://' . $host . $package;
            }
        }

        return ['ok' => true, 'message' => '', 'data' => [
            'version'     => $version,
            'released'    => (string) ($data['released'] ?? ''),
            'channel'     => (string) (($data['channel'] ?? '') ?: 'stable'),
            'min_version' => (string) ($data['min_version'] ?? ''),
            'php'         => (string) ($data['php'] ?? ''),
            'notes'       => array_values((array) ($data['notes'] ?? [])),
            'package'     => $package,
            'sha256'      => strtolower((string) ($data['sha256'] ?? ($data['hash'] ?? ''))),
            'size'        => (int) ($data['size'] ?? 0),
            'source'      => $sourceUrl,
        ]];
    }

    /** 检查是否有新版本 */
    public static function check(): array
    {
        $remote = self::remote();

        if (!$remote['ok']) {
            return [
                'ok'         => false,
                'message'    => $remote['message'],
                'current'    => NB_VERSION,
                'latest'     => '',
                'has_update' => false,
                'notes'      => [],
            ];
        }

        $data    = $remote['data'];
        $latest  = (string) $data['version'];
        $current = NB_VERSION;
        $compare = version_compare($latest, $current, '>');

        $minVersion = (string) ($data['min_version'] ?? '');
        $blocked    = $minVersion !== '' && version_compare($current, $minVersion, '<');

        return [
            'ok'          => true,
            'message'     => '',
            'current'     => $current,
            'latest'      => $latest,
            'released'    => (string) ($data['released'] ?? ''),
            'has_update'  => $compare,
            'blocked'     => $blocked,
            'notes'       => array_values((array) ($data['notes'] ?? [])),
            'package'     => (string) ($data['package'] ?? ''),
            'sha256'      => (string) ($data['sha256'] ?? ''),
            'source'      => self::sourceUrl(),
            'min_version' => $minVersion,
        ];
    }

    /**
     * 执行升级
     *
     * @return array{ok:bool, message:string, log:array<int,string>}
     */
    public static function apply(bool $backupDb = true, ?callable $onLog = null): array
    {
        $check = self::check();
        $log   = [];

        // 每条日志同时写进 $log（最终返回）并推给回调（SSE 实时显示）
        $push = static function (string $line) use (&$log, $onLog): void {
            $log[] = $line;

            if ($onLog !== null) {
                $onLog($line);
            }
        };

        if (!$check['ok']) {
            return ['ok' => false, 'message' => $check['message'], 'log' => $log];
        }

        if (!$check['has_update']) {
            return ['ok' => false, 'message' => '已是最新版本', 'log' => $log];
        }

        if (!empty($check['blocked'])) {
            return ['ok' => false, 'message' => '当前版本过低，请手动下载覆盖安装', 'log' => $log];
        }

        $package = (string) $check['package'];
        $sha256  = strtolower((string) $check['sha256']);

        if ($package === '' || $sha256 === '') {
            return ['ok' => false, 'message' => 'version.json 缺少 package 或 sha256', 'log' => $log];
        }

        // 1) 预检
        if (!is_writable(NB_ROOT . '/app') || !is_writable(self::tmpDir()) || !is_writable(self::backupDir())) {
            return ['ok' => false, 'message' => '目录不可写：app/ 或 storage/ 需要写权限', 'log' => $log];
        }

        if (!extension_loaded('phar') || !extension_loaded('zlib')) {
            return ['ok' => false, 'message' => '服务器缺少 phar 或 zlib 扩展，无法解压', 'log' => $log];
        }

        $stamp     = date('Ymd-His');
        $tarFile   = self::tmpDir() . '/update-' . $stamp . '.pkg';
        $extractTo = self::tmpDir() . '/update-' . $stamp;

        // 2) 下载
        $push('下载更新包…');
        $context = stream_context_create([
            'http' => ['timeout' => 60, 'header' => "User-Agent: nbblog/" . NB_VERSION . "\r\n"],
        ]);

        $raw = @file_get_contents($package, false, $context);

        if ($raw === false || $raw === '') {
            return ['ok' => false, 'message' => '下载更新包失败', 'log' => $log];
        }

        file_put_contents($tarFile, $raw);
        $push('已下载 ' . MediaModel::sizeText(strlen($raw)));

        // 3) 校验
        $actual = hash_file('sha256', $tarFile);

        if (!hash_equals($sha256, (string) $actual)) {
            @unlink($tarFile);

            return ['ok' => false, 'message' => 'sha256 校验失败，已中止', 'log' => $log];
        }
        $push('sha256 校验通过');

        // 4) 备份数据库（可选）与代码
        $dbBackupId = 0;

        if ($backupDb) {
            $dbBackup = BackupModel::create();

            if (!$dbBackup['ok']) {
                @unlink($tarFile);

                return ['ok' => false, 'message' => '数据库备份失败：' . $dbBackup['message'], 'log' => $log];
            }

            $dbBackupId = (int) $dbBackup['id'];
            $push('数据库已备份（备份 ID ' . $dbBackupId . '）');
        } else {
            $push('已跳过数据库备份（按设置）');
        }

        $codeBackup = self::backupCode($stamp);

        if ($codeBackup === '') {
            @unlink($tarFile);

            return ['ok' => false, 'message' => '代码备份失败，已中止', 'log' => $log];
        }
        $push('代码已备份：' . basename($codeBackup));

        // 5) 解压
        $extracted = self::extractPackage($tarFile, $extractTo);

        if (!$extracted['ok']) {
            self::cleanup($tarFile, $extractTo);

            return ['ok' => false, 'message' => '解压失败：' . $extracted['message'], 'log' => $log];
        }

        $sourceRoot = self::detectRoot($extractTo);

        if (!is_file($sourceRoot . '/app/version.php')) {
            self::cleanup($tarFile, $extractTo);

            return ['ok' => false, 'message' => '更新包结构不正确（缺少 app/version.php）', 'log' => $log];
        }
        $push('解压完成');

        // 6) 覆盖白名单
        $failed = '';

        foreach (self::OVERWRITE as $target) {
            if (!file_exists($sourceRoot . '/' . $target)) {
                continue;
            }

            if (!self::copyRecursive($sourceRoot . '/' . $target, NB_ROOT . '/' . $target)) {
                $failed = $target;
                break;
            }

            $push('已更新 ' . $target);
        }

        if ($failed !== '') {
            self::restoreCode($codeBackup);
            self::cleanup($tarFile, $extractTo);

            return ['ok' => false, 'message' => '覆盖 ' . $failed . ' 失败，代码已回滚', 'log' => $log];
        }

        // 7) 增量 SQL
        $migrations = glob($sourceRoot . '/migrations/*.sql') ?: [];

        if ($migrations !== []) {
            $result = self::runMigrations($migrations, $log);

            if (!$result['ok']) {
                self::restoreCode($codeBackup);
                self::cleanup($tarFile, $extractTo);

                return ['ok' => false, 'message' => '执行增量 SQL 失败，代码已回滚：' . $result['message'], 'log' => $log];
            }
        }

        // 8) 收尾
        self::cleanup($tarFile, $extractTo);
        PluginModel::clearCache();

        // 版本号以更新包里的 app/version.php 为准（opcache 可能仍缓存旧文件，需要先失效）
        $newVersion = (string) $check['latest'];

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(NB_ROOT . '/app/version.php', true);
        }

        $loaded = require NB_ROOT . '/app/version.php';

        if (is_array($loaded) && !empty($loaded['version'])) {
            $newVersion = (string) $loaded['version'];
        }

        try {
            DB::table('updates')->insert([
                'type'        => 'update',
                'title'       => '升级到 v' . $newVersion,
                'version'     => $newVersion,
                'status'      => 'done',
                'message'     => implode("\n", $log),
                'backup_id'   => $dbBackupId,
                'create_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            // 记录失败不影响升级结果
        }

        Log::info('程序升级完成', ['from' => $check['current'], 'to' => $newVersion]);
        $push('升级完成，当前版本 v' . $newVersion);

        return ['ok' => true, 'message' => '已升级到 v' . $newVersion, 'log' => $log];
    }

    /**
     * 运行环境信息（程序更新页展示，只读）
     *
     * @return array<string, array{label:string, value:string, ok?:bool}>
     */
    public static function environment(): array
    {
        $dbVersion = '';

        try {
            $row       = DB::select('SELECT VERSION() AS v');
            $dbVersion = (string) ($row[0]['v'] ?? '');
        } catch (\Throwable) {
            $dbVersion = '';
        }

        $themes = [];

        try {
            foreach (ThemeModel::all() as $theme) {
                $themes[] = (string) (($theme['enabled'] ?? false) ? $theme['name'] . '(启用)' : $theme['name']);
            }
        } catch (\Throwable) {
            $themes = [];
        }

        $plugins = 0;

        try {
            $plugins = count(PluginModel::all());
        } catch (\Throwable) {
            $plugins = 0;
        }

        $server = (string) ($_SERVER['SERVER_SOFTWARE'] ?? '') ?: '—';

        return [
            'version' => ['label' => '程序版本', 'value' => 'v' . NB_VERSION],
            'php'     => ['label' => 'PHP', 'value' => PHP_VERSION],
            'db'      => ['label' => '数据库', 'value' => $dbVersion !== '' ? 'MySQL ' . $dbVersion : '—'],
            'server'  => ['label' => '服务器', 'value' => mb_substr($server, 0, 40)],
            'theme'   => ['label' => '主题', 'value' => $themes !== [] ? implode('、', $themes) : '—'],
            'plugins' => ['label' => '插件', 'value' => $plugins . ' 个'],
            'tmp'     => [
                'label' => '临时目录',
                'value' => is_writable(self::tmpDir()) ? '可写' : '不可写',
                'ok'    => is_writable(self::tmpDir()),
            ],
            'app'     => [
                'label' => '程序目录',
                'value' => is_writable(NB_ROOT . '/app') ? '可写' : '不可写',
                'ok'    => is_writable(NB_ROOT . '/app'),
            ],
        ];
    }

    /** 备份代码（app / install / version.json） */
    private static function backupCode(string $stamp): string
    {
        $file = self::backupDir() . '/code-' . $stamp . '.tar.gz';
        $tmp  = self::tmpDir() . '/code-' . $stamp;

        @mkdir($tmp, 0755, true);

        foreach (self::OVERWRITE as $target) {
            $source = NB_ROOT . '/' . $target;

            if (!file_exists($source)) {
                continue;
            }

            self::copyRecursive($source, $tmp . '/' . $target);
        }

        try {
            $phar = new \PharData($file);
            $phar->buildFromDirectory($tmp);
            unset($phar);
            $ok = is_file($file);
        } catch (\Throwable $e) {
            Log::error('代码备份失败', ['message' => $e->getMessage()]);
            $ok = false;
        }

        self::removeDir($tmp);

        return $ok ? $file : '';
    }

    /** 从代码备份恢复 */
    private static function restoreCode(string $backupFile): void
    {
        if ($backupFile === '' || !is_file($backupFile)) {
            return;
        }

        $tmp = self::tmpDir() . '/restore-' . date('YmdHis');
        @mkdir($tmp, 0755, true);

        try {
            $phar = new \PharData($backupFile);
            $phar->extractTo($tmp, null, true);

            foreach (self::OVERWRITE as $target) {
                if (file_exists($tmp . '/' . $target)) {
                    self::copyRecursive($tmp . '/' . $target, NB_ROOT . '/' . $target);
                }
            }

            Log::warning('升级失败，代码已回滚', ['backup' => basename($backupFile)]);
        } catch (\Throwable $e) {
            Log::error('代码回滚失败', ['message' => $e->getMessage()]);
        }

        self::removeDir($tmp);
    }

    /**
     * 执行增量 SQL（记录到 nb_migrations，按文件名去重）
     *
     * @param array<int, string> $files
     * @return array{ok:bool, message:string}
     */
    public static function runMigrations(array $files, array &$log = []): array
    {
        sort($files);

        foreach ($files as $file) {
            $name = basename($file);

            $done = 0;
            try {
                $done = DB::table('migrations')->where('filename', $name)->count();
            } catch (\Throwable) {
                $done = 0;
            }

            if ($done > 0) {
                continue;
            }

            $sql = (string) file_get_contents($file);

            try {
                foreach (self::splitSql($sql) as $statement) {
                    DB::statement($statement);
                }

                DB::table('migrations')->insert([
                    'filename'    => $name,
                    'batch'       => 1,
                    'create_time' => date('Y-m-d H:i:s'),
                ]);

                $push('执行增量 SQL：' . $name);
            } catch (\Throwable $e) {
                return ['ok' => false, 'message' => $name . '：' . $e->getMessage()];
            }
        }

        return ['ok' => true, 'message' => ''];
    }

    /** 引号/注释感知的 SQL 切分 */
    public static function splitSql(string $sql): array
    {
        $statements = [];
        $buffer     = '';
        $inString   = false;
        $quote      = '';
        $length     = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];

            if ($inString) {
                $buffer .= $char;

                if ($char === '\\') {
                    $buffer .= $sql[$i + 1] ?? '';
                    $i++;
                    continue;
                }

                if ($char === $quote) {
                    if (($sql[$i + 1] ?? '') === $quote) {
                        $buffer .= $quote;
                        $i++;
                        continue;
                    }
                    $inString = false;
                }

                continue;
            }

            if ($char === '-' && ($sql[$i + 1] ?? '') === '-') {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }
                $buffer .= "\n";
                continue;
            }

            if ($char === "'" || $char === '"') {
                $inString = true;
                $quote    = $char;
                $buffer .= $char;
                continue;
            }

            if ($char === ';') {
                if (trim($buffer) !== '') {
                    $statements[] = trim($buffer);
                }
                $buffer = '';
                continue;
            }

            $buffer .= $char;
        }

        if (trim($buffer) !== '') {
            $statements[] = trim($buffer);
        }

        return $statements;
    }

    /**
     * 解压更新包：系统 tar → PharData → 纯 PHP 解析，逐级回退
     *
     * @return array{ok:bool, message:string}
     */
    private static function extractPackage(string $file, string $dest): array
    {
        if (!is_dir($dest) && !@mkdir($dest, 0755, true) && !is_dir($dest)) {
            return ['ok' => false, 'message' => '无法创建解压目录'];
        }

        // 下载文件名不带扩展名（商城地址形如 /download/14/2.0.1），按文件头判断格式
        $head  = (string) @file_get_contents($file, false, null, 0, 4);
        $lower = strtolower($file);
        $isZip = str_starts_with($head, "PK\x03\x04");
        $isGz  = str_starts_with($head, "\x1f\x8b");

        $isTar = !$isZip && (
            $isGz
            || str_ends_with($lower, '.tar.gz')
            || str_ends_with($lower, '.tgz')
            || str_ends_with($lower, '.tar')
        );

        if ($isTar) {
            // 1) 系统 tar（最稳，支持任意打包方式的 ./ 前缀）
            if (function_exists('exec')) {
                $output = [];
                $code   = 0;
                @exec(
                    'tar -xf ' . escapeshellarg($file) . ' -C ' . escapeshellarg($dest) . ' 2>&1',
                    $output,
                    $code
                );

                if ($code === 0 && self::dirHasFiles($dest)) {
                    return ['ok' => true, 'message' => ''];
                }
            }

            // 2) 纯 PHP 解析（不支持 pax 扩展头时仍可处理常规 tar）
            $fallback = self::extractTarFallback($file, $dest);

            if ($fallback['ok']) {
                return $fallback;
            }

            return ['ok' => false, 'message' => $fallback['message']];
        }

        // zip 包
        if (class_exists('\ZipArchive')) {
            $zip = new \ZipArchive();

            if ($zip->open($file) === true) {
                $zip->extractTo($dest);
                $zip->close();

                return ['ok' => true, 'message' => ''];
            }
        }

        return ['ok' => false, 'message' => '不支持的压缩格式（支持 tar.gz / zip）'];
    }

    /** 纯 PHP 解 tar / tar.gz（无外部依赖兜底） */
    private static function extractTarFallback(string $file, string $dest): array
    {
        $raw = @file_get_contents($file);

        if ($raw === false || $raw === '') {
            return ['ok' => false, 'message' => '无法读取压缩包'];
        }

        $lower = strtolower($file);

        if (str_starts_with($raw, "\x1f\x8b") || str_ends_with($lower, '.gz') || str_ends_with($lower, '.tgz')) {
            $data = @gzdecode($raw);

            if ($data === false) {
                return ['ok' => false, 'message' => 'gz 解压失败'];
            }
        } else {
            $data = $raw;
        }

        $length = strlen($data);
        $offset = 0;
        $count  = 0;

        while ($offset + 512 <= $length) {
            $header = substr($data, $offset, 512);

            if (trim($header, "\0") === '') {
                break;
            }

            $name   = rtrim(substr($header, 0, 100), "\0");
            $size   = (int) octdec(trim(substr($header, 124, 12), "\0 "));
            $type   = substr($header, 156, 1);
            $prefix = rtrim(substr($header, 345, 155), "\0");
            $full   = $prefix !== '' ? $prefix . '/' . $name : $name;

            $offset += 512;

            // 扩展头（pax / 长文件名）跳过内容
            if (in_array($type, ['x', 'g', 'L', 'K'], true)) {
                $offset += (int) (ceil($size / 512) * 512);
                continue;
            }

            $content = $size > 0 ? substr($data, $offset, $size) : '';
            $offset += (int) (ceil($size / 512) * 512);

            $full = (string) preg_replace('#^\./#', '', $full);

            if ($full === '' || str_contains($full, '..')) {
                continue;
            }

            $target = $dest . '/' . $full;

            if ($type === '5') {
                @mkdir($target, 0755, true);
                continue;
            }

            $dir = dirname($target);

            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return ['ok' => false, 'message' => '无法创建目录：' . $dir];
            }

            if (@file_put_contents($target, $content) === false) {
                return ['ok' => false, 'message' => '写入失败：' . $full];
            }

            $count++;
        }

        return $count > 0
            ? ['ok' => true, 'message' => '']
            : ['ok' => false, 'message' => '压缩包内没有可解压的文件'];
    }

    private static function dirHasFiles(string $dir): bool
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                return true;
            }
        }

        return false;
    }

    /** 找到解压后真正的项目根（兼容包内多一层目录） */
    private static function detectRoot(string $dir): string
    {
        if (is_file($dir . '/app/version.php')) {
            return $dir;
        }

        foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
            if (is_file($sub . '/app/version.php')) {
                return $sub;
            }
        }

        return $dir;
    }

    private static function copyRecursive(string $source, string $target): bool
    {
        if (is_file($source)) {
            $dir = dirname($target);

            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return false;
            }

            return @copy($source, $target);
        }

        if (!is_dir($source)) {
            return true;
        }

        if (!is_dir($target) && !@mkdir($target, 0755, true) && !is_dir($target)) {
            return false;
        }

        foreach (scandir($source) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            if (!self::copyRecursive($source . '/' . $item, $target . '/' . $item)) {
                return false;
            }
        }

        return true;
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            if (is_dir($path)) {
                self::removeDir($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }

    private static function cleanup(string $tarFile, string $extractTo): void
    {
        if (is_file($tarFile)) {
            @unlink($tarFile);
        }

        self::removeDir($extractTo);
    }
}
