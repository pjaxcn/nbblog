<?php
declare(strict_types=1);

namespace Nb\Model;

/**
 * 主题 / 插件压缩包安装
 */
final class PackageModel
{
    /** 安装主题包（.zip，内含 theme.json） */
    public static function installTheme(array $file, bool $overwrite = false): array
    {
        return self::install($file, 'theme', $overwrite);
    }

    /** 安装插件包（.zip，内含 plugin.json） */
    public static function installPlugin(array $file, bool $overwrite = false): array
    {
        return self::install($file, 'plugin', $overwrite);
    }

    private static function install(array $file, string $type, bool $overwrite = false): array
    {
        $label = $type === 'theme' ? '主题' : '插件';

        if (!class_exists(\ZipArchive::class)) {
            return ['ok' => false, 'message' => 'PHP 未启用 zip 扩展，无法解压安装包'];
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => '请选择要上传的 .zip 安装包'];
        }

        $name = (string) ($file['name'] ?? '');

        if (strtolower((string) pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') {
            return ['ok' => false, 'message' => '只支持 .zip 格式的安装包'];
        }

        if ((int) ($file['size'] ?? 0) > 40 * 1024 * 1024) {
            return ['ok' => false, 'message' => '安装包不能超过 40MB'];
        }

        $tmpRoot = NB_ROOT . '/storage/tmp/install-' . date('YmdHis') . '-' . random_int(1000, 9999);

        if (!is_dir($tmpRoot) && !@mkdir($tmpRoot, 0755, true) && !is_dir($tmpRoot)) {
            return ['ok' => false, 'message' => '无法创建临时目录，请检查 storage 权限'];
        }

        $zip = new \ZipArchive();

        if ($zip->open((string) $file['tmp_name']) !== true) {
            self::removeTree($tmpRoot);

            return ['ok' => false, 'message' => '无法读取压缩包，文件可能已损坏'];
        }

        // 防目录穿越
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);

            if ($entry === '') {
                continue;
            }

            $normalized = str_replace('\\', '/', $entry);

            if (str_contains($normalized, '..') || str_starts_with($normalized, '/')) {
                $zip->close();
                self::removeTree($tmpRoot);

                return ['ok' => false, 'message' => '压缩包内含有非法路径，已拒绝安装'];
            }
        }

        $extracted = $zip->extractTo($tmpRoot);
        $zip->close();

        if ($extracted !== true) {
            self::removeTree($tmpRoot);

            return ['ok' => false, 'message' => '解压失败，请检查磁盘空间'];
        }

        $manifestName = $type === 'theme' ? 'theme.json' : 'plugin.json';
        $manifestPath = self::findManifest($tmpRoot, $manifestName, 0);

        if ($manifestPath === null) {
            self::removeTree($tmpRoot);

            return ['ok' => false, 'message' => '压缩包里没有找到 ' . $manifestName . '，不是有效的' . $label . '包'];
        }

        $raw  = (string) @file_get_contents($manifestPath);
        $meta = json_decode($raw, true);

        if (!is_array($meta)) {
            self::removeTree($tmpRoot);

            return ['ok' => false, 'message' => $manifestName . ' 格式不正确（不是合法 JSON）'];
        }

        $sourceDir = dirname($manifestPath);
        $id        = trim((string) ($meta['id'] ?? basename($sourceDir)));

        if (!preg_match('/^[A-Za-z0-9_-]{1,50}$/', $id)) {
            self::removeTree($tmpRoot);

            return ['ok' => false, 'message' => '安装包 id「' . $id . '」不合法，只能用字母、数字、下划线和短横线'];
        }

        $baseDir = $type === 'theme' ? ThemeModel::dir() : PluginModel::dir();
        $target  = $baseDir . '/' . $id;

        $backupDir = '';

        if (is_dir($target)) {
            if (!$overwrite) {
                self::removeTree($tmpRoot);

                return ['ok' => false, 'message' => '已存在同 id 的' . $label . '「' . $id . '」，请先在列表里删除旧版本'];
            }

            // 覆盖安装：先把旧目录挪到旁边，装失败时还原，
            // 避免"新的解压了一半、旧的已删"这种两不像的状态
            $backupDir = $target . '.bak-' . date('YmdHis') . '-' . random_int(100, 999);

            if (!@rename($target, $backupDir)) {
                self::removeTree($tmpRoot);

                return ['ok' => false, 'message' => '无法备份旧版本（目录被占用或权限不足），请先手动删除再安装'];
            }
        }

        if (!is_dir($baseDir) && !@mkdir($baseDir, 0755, true) && !is_dir($baseDir)) {
            self::removeTree($tmpRoot);

            return ['ok' => false, 'message' => '无法创建 ' . basename($baseDir) . ' 目录'];
        }

        if (!@rename($sourceDir, $target)) {
            // 跨分区时退化为复制
            if (!self::copyTree($sourceDir, $target)) {
                if (is_dir($target)) {
                    self::removeTree($target);
                }

                // 装失败就把旧目录还原回去
                if ($backupDir !== '') {
                    @rename($backupDir, $target);
                    $backupDir = '';
                }

                self::removeTree($tmpRoot);

                return ['ok' => false, 'message' => '安装失败：无法写入目标目录，请检查权限'];
            }
        }

        // 装成功了才真正丢掉旧版本
        if ($backupDir !== '') {
            self::removeTree($backupDir);
        }

        self::removeTree($tmpRoot);

        // 触发扫描同步到数据库
        if ($type === 'theme') {
            ThemeModel::scan();
        } else {
            PluginModel::all();
        }

        $title    = trim((string) ($meta['name'] ?? $id));
        $replaced = $overwrite && $backupDir !== '';

        return [
            'ok'        => true,
            'id'        => $id,
            'overwrite' => $replaced,
            'message'   => $replaced
                ? $label . '「' . $title . '」已更新到 v' . trim((string) ($meta['version'] ?? '新版本'))
                : $label . '「' . $title . '」已安装，可在列表里启用',
        ];
    }

    /** 在解压目录里找清单文件（最多两层） */
    private static function findManifest(string $dir, string $name, int $depth): ?string
    {
        $direct = $dir . '/' . $name;

        if (is_file($direct)) {
            return $direct;
        }

        if ($depth >= 2) {
            return null;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            if (!is_dir($path)) {
                continue;
            }

            $found = self::findManifest($path, $name, $depth + 1);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function copyTree(string $from, string $to): bool
    {
        if (!is_dir($to) && !@mkdir($to, 0755, true) && !is_dir($to)) {
            return false;
        }

        $ok = true;

        foreach (scandir($from) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $src = $from . '/' . $item;
            $dst = $to . '/' . $item;

            if (is_dir($src)) {
                $ok = self::copyTree($src, $dst) && $ok;
            } else {
                $ok = @copy($src, $dst) && $ok;
            }
        }

        return $ok;
    }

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
}
