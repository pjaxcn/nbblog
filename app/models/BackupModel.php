<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\Config;
use Nb\Core\DB;

/**
 * 数据备份（导出为 SQL 文件，存 storage/backups）
 */
final class BackupModel
{
    private const DIR = '/storage/backups';

    public static function paginate(int $page = 1, int $perPage = 20): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $total = DB::table('backups')->whereRaw('`type` IN (?, ?)', ['db', 'full'])->count();

        $items = $total === 0 ? [] : DB::table('backups')
            ->whereRaw('`type` IN (?, ?)', ['db', 'full'])
            ->orderBy('id', 'DESC')
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->get();

        foreach ($items as &$item) {
            $item['size_text']  = MediaModel::sizeText((int) $item['size']);
            $item['exists']     = is_file(self::absolutePath((string) $item['filename']));
            $item['type_label'] = self::typeLabel((string) $item['filename']);
        }
        unset($item);

        return [
            'items' => $items,
            'pager' => [
                'total'    => $total,
                'page'     => $page,
                'per_page' => $perPage,
                'pages'    => (int) ceil($total / $perPage),
            ],
        ];
    }

    /**
     * 创建备份
     *
     * @return array{ok:bool, message:string, id:int}
     */
    public static function create(): array
    {
        $dir = NB_ROOT . self::DIR;

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => '无法创建备份目录', 'id' => 0];
        }

        try {
            $pdo    = DB::pdo();
            $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);

            if ($tables === []) {
                return ['ok' => false, 'message' => '数据库中没有表', 'id' => 0];
            }

            $sql  = "-- nbblog 数据库备份\n";
            $sql .= '-- 数据库：' . Config::get('DB_NAME', '') . "\n";
            $sql .= '-- 时间：' . date('Y-m-d H:i:s') . "\n\n";
            $sql .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

            foreach ($tables as $table) {
                $create = $pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(\PDO::FETCH_ASSOC);
                $ddl    = (string) ($create['Create Table'] ?? '');

                $sql .= 'DROP TABLE IF EXISTS `' . $table . "`;\n" . $ddl . ";\n\n";

                $rows = $pdo->query('SELECT * FROM `' . $table . '`')->fetchAll(\PDO::FETCH_ASSOC);

                if ($rows === []) {
                    continue;
                }

                $columns = array_keys($rows[0]);
                $columnSql = '`' . implode('`,`', $columns) . '`';

                foreach (array_chunk($rows, 50) as $chunk) {
                    $values = [];

                    foreach ($chunk as $row) {
                        $cells = [];
                        foreach ($columns as $column) {
                            $value   = $row[$column] ?? null;
                            $cells[] = $value === null ? 'NULL' : $pdo->quote((string) $value);
                        }
                        $values[] = '(' . implode(',', $cells) . ')';
                    }

                    $sql .= 'INSERT INTO `' . $table . '` (' . $columnSql . ") VALUES\n"
                        . implode(",\n", $values) . ";\n\n";
                }
            }

            $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

            $filename = 'db-' . date('Ymd-His') . '.sql';
            $path     = $dir . '/' . $filename;

            if (@file_put_contents($path, $sql) === false) {
                return ['ok' => false, 'message' => '写入备份文件失败，请检查 storage 目录权限', 'id' => 0];
            }

            @chmod($path, 0644);

            $id = DB::table('backups')->insert([
                'filename'    => $filename,
                'size'        => strlen($sql),
                'type'        => 'db',
                'create_time' => date('Y-m-d H:i:s'),
            ]);

            return ['ok' => true, 'message' => '备份完成：' . $filename, 'id' => $id];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '备份失败：' . $e->getMessage(), 'id' => 0];
        }
    }

    public static function find(int $id): ?array
    {
        return $id <= 0 ? null : DB::table('backups')->where('id', $id)->first();
    }

    public static function delete(int $id): bool
    {
        $backup = self::find($id);

        if ($backup === null) {
            return false;
        }

        $path = self::absolutePath((string) $backup['filename']);

        if (is_file($path)) {
            @unlink($path);
        }

        DB::table('backups')->where('id', $id)->delete();

        return true;
    }

    /**
     * 完整备份：数据库 + uploads 打包成 zip
     *
     * @return array{ok:bool, message:string, id:int}
     */
    public static function createFull(): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['ok' => false, 'message' => '当前 PHP 未启用 zip 扩展，无法打包完整备份', 'id' => 0];
        }

        $dir = NB_ROOT . self::DIR;

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => '无法创建备份目录', 'id' => 0];
        }

        // 先导出数据库
        $db = self::create();

        if (!$db['ok']) {
            return $db;
        }

        $row = DB::table('backups')->where('id', $db['id'])->first();
        $sqlPath = $row === null ? '' : self::absolutePath((string) $row['filename']);

        if ($sqlPath === '' || !is_file($sqlPath)) {
            return ['ok' => false, 'message' => '数据库导出失败', 'id' => 0];
        }

        $filename = 'full-' . date('Ymd-His') . '.zip';
        $path     = $dir . '/' . $filename;

        $zip = new \ZipArchive();

        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'message' => '无法创建 zip 文件，请检查 storage 目录权限', 'id' => 0];
        }

        $zip->addFile($sqlPath, 'database.sql');

        $uploads = NB_ROOT . '/uploads';
        $files   = 0;

        if (is_dir($uploads)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($uploads, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }

                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($uploads) + 1));
                $zip->addFile($file->getPathname(), 'uploads/' . $relative);
                $files++;
            }
        }

        $zip->close();

        // 临时数据库文件已进 zip，删掉避免重复占空间
        @unlink($sqlPath);
        DB::table('backups')->where('id', $db['id'])->delete();

        $id = DB::table('backups')->insert([
            'filename'    => $filename,
            'size'        => (int) filesize($path),
            'type'        => 'full',
            'create_time' => date('Y-m-d H:i:s'),
        ]);

        return [
            'ok'      => true,
            'message' => '完整备份完成：' . $filename . '（含 ' . $files . ' 个上传文件）',
            'id'      => $id,
        ];
    }

    /**
     * 按文件类型恢复：.sql 走数据库恢复，.zip 走数据库 + uploads 恢复
     *
     * @return array{ok:bool, message:string}
     */
    public static function restoreAny(string $path, bool $withUploads = true): array
    {
        if (str_ends_with(strtolower($path), '.zip')) {
            return self::restoreZip($path, $withUploads);
        }

        return self::restore($path);
    }

    /** 恢复 zip 备份（database.sql + uploads/） */
    private static function restoreZip(string $path, bool $withUploads): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['ok' => false, 'message' => '当前 PHP 未启用 zip 扩展，无法解压完整备份'];
        }

        $tmp = NB_ROOT . '/storage/tmp/restore-' . date('YmdHis') . '-' . random_int(100, 999);

        if (!is_dir($tmp) && !@mkdir($tmp, 0755, true) && !is_dir($tmp)) {
            return ['ok' => false, 'message' => '无法创建临时目录'];
        }

        $zip = new \ZipArchive();

        if ($zip->open($path) !== true) {
            self::removeTree($tmp);

            return ['ok' => false, 'message' => '无法读取 zip 备份文件'];
        }

        $extracted = $zip->extractTo($tmp);
        $zip->close();

        if ($extracted !== true) {
            self::removeTree($tmp);

            return ['ok' => false, 'message' => '解压失败，磁盘空间可能不足'];
        }

        $sqlFile = $tmp . '/database.sql';

        if (!is_file($sqlFile)) {
            foreach (glob($tmp . '/*.sql') ?: [] as $candidate) {
                $sqlFile = $candidate;
                break;
            }
        }

        if (!is_file($sqlFile)) {
            self::removeTree($tmp);

            return ['ok' => false, 'message' => 'zip 里没有找到 database.sql'];
        }

        $result = self::restore($sqlFile);

        if (!$result['ok']) {
            self::removeTree($tmp);

            return $result;
        }

        $files = 0;
        $from  = $tmp . '/uploads';

        if ($withUploads && is_dir($from)) {
            $files = self::copyTree($from, NB_ROOT . '/uploads');
            $result['message'] .= '，并恢复 ' . $files . ' 个上传文件';
        }

        self::removeTree($tmp);

        return $result;
    }

    /** 递归复制目录，返回复制的文件数 */
    private static function copyTree(string $from, string $to): int
    {
        $count = 0;

        if (!is_dir($to) && !@mkdir($to, 0755, true) && !is_dir($to)) {
            return 0;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($from) + 1));
            $target   = $to . '/' . $relative;

            if ($file->isDir()) {
                if (!is_dir($target)) {
                    @mkdir($target, 0755, true);
                }

                continue;
            }

            $targetDir = dirname($target);

            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }

            if (@copy($file->getPathname(), $target)) {
                @chmod($target, 0644);
                $count++;
            }
        }

        return $count;
    }

    /** 递归删除目录 */
    private static function removeTree(string $dir): void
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
                self::removeTree($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }

    /** 备份类型标签 */
    public static function typeLabel(string $filename): string
    {
        if (str_starts_with($filename, 'code-')) {
            return '代码';
        }

        if (str_ends_with(strtolower($filename), '.zip')) {
            return '完整备份';
        }

        return '数据库';
    }

    /**
     * 从备份文件恢复数据库
     *
     * @return array{ok:bool, message:string}
     */
    public static function restore(string $path): array
    {
        if (!is_file($path)) {
            return ['ok' => false, 'message' => '备份文件不存在'];
        }

        $sql = (string) @file_get_contents($path);

        if (trim($sql) === '') {
            return ['ok' => false, 'message' => '备份文件为空'];
        }

        $statements = self::splitSql($sql);

        if ($statements === []) {
            return ['ok' => false, 'message' => '备份文件里没有可执行的 SQL'];
        }

        $pdo = DB::pdo();

        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

            foreach ($statements as $statement) {
                $pdo->exec($statement);
            }

            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

            return ['ok' => true, 'message' => '已执行 ' . count($statements) . ' 条 SQL，数据恢复完成'];
        } catch (\Throwable $e) {
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (\Throwable) {
                // 忽略
            }

            return ['ok' => false, 'message' => '恢复失败：' . $e->getMessage()];
        }
    }

    /**
     * 导入外部 SQL 文件：先自动备份当前库，再恢复
     *
     * @return array{ok:bool, message:string}
     */
    public static function importFile(array $file, bool $withUploads = true): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => '请选择要导入的备份文件'];
        }

        $name = (string) ($file['name'] ?? '');
        $ext  = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        if (!in_array($ext, ['sql', 'zip'], true)) {
            return ['ok' => false, 'message' => '只支持导入 .sql 或 .zip 备份文件'];
        }

        $dir = NB_ROOT . self::DIR;

        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => '无法创建备份目录'];
        }

        $target = $dir . '/import-' . date('Ymd-His') . '.' . $ext;

        if (!@move_uploaded_file((string) $file['tmp_name'], $target)) {
            return ['ok' => false, 'message' => '文件保存失败，请检查 storage 目录权限'];
        }

        @chmod($target, 0644);

        // 恢复前自动备份一次，便于反悔
        $safety = self::create();

        $result = self::restoreAny($target, $withUploads);

        if ($result['ok']) {
            $result['message'] .= $safety['ok'] ? '（导入前已自动备份：' . $safety['message'] . '）' : '';
        }

        return $result;
    }

    /** 把 SQL 文本切成可执行语句（跳过注释行，忽略引号内的分号） */
    private static function splitSql(string $sql): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $sql) ?: [];
        $kept  = [];

        foreach ($lines as $line) {
            $trimmed = ltrim($line);

            if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '#')) {
                continue;
            }

            $kept[] = $line;
        }

        $sql     = implode("\n", $kept);
        $length  = strlen($sql);
        $buffer  = '';
        $quote   = '';
        $output  = [];

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $prev = $i > 0 ? $sql[$i - 1] : '';

            if ($quote !== '') {
                $buffer .= $char;

                if ($char === $quote && $prev !== '\\') {
                    $quote = '';
                }

                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote   = $char;
                $buffer .= $char;
                continue;
            }

            if ($char === ';') {
                $statement = trim($buffer);

                if ($statement !== '') {
                    $output[] = $statement;
                }

                $buffer = '';
                continue;
            }

            $buffer .= $char;
        }

        $last = trim($buffer);

        if ($last !== '') {
            $output[] = $last;
        }

        return $output;
    }

    public static function absolutePath(string $filename): string
    {
        return NB_ROOT . self::DIR . '/' . basename($filename);
    }
}
