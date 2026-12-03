<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\DB;
use Nb\Core\Log;

/**
 * 插件：目录即插件，plugin.json 声明元信息与钩子
 */
final class PluginModel
{
    private static ?array $metas = null;
    private static ?array $configCache = [];

    public static function dir(): string
    {
        return NB_ROOT . '/plugins';
    }

    /** 读取某个插件的 plugin.json */
    public static function meta(string $id): array
    {
        if (self::$metas === null) {
            self::$metas = [];
        }

        if (isset(self::$metas[$id])) {
            return self::$metas[$id];
        }

        $file = self::dir() . '/' . $id . '/plugin.json';
        $meta = [];

        if (is_file($file)) {
            $decoded = json_decode((string) file_get_contents($file), true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $meta += [
            'id'          => $id,
            'name'        => $id,
            'version'     => '1.0.0',
            'author'      => '',
            'description' => '',
            'requires'    => [],
            'permissions' => [],
            'hooks'       => [],
            'settings'    => [],
        ];

        return self::$metas[$id] = $meta;
    }

    /** 扫描全部插件（含数据库状态） */
    public static function all(): array
    {
        $base = self::dir();

        if (!is_dir($base)) {
            return [];
        }

        $records = [];
        try {
            foreach (DB::table('plugins')->get() as $row) {
                $records[(string) $row['plugin_id']] = $row;
            }
        } catch (\Throwable) {
            $records = [];
        }

        $plugins = [];
        $dirs    = scandir($base) ?: [];

        foreach ($dirs as $dir) {
            if ($dir === '.' || $dir === '..' || !is_dir($base . '/' . $dir)) {
                continue;
            }

            if (!is_file($base . '/' . $dir . '/plugin.json')) {
                continue;
            }

            $meta   = self::meta($dir);
            $record = $records[$dir] ?? null;

            $meta['enabled']        = $record !== null && (int) $record['status'] === 1;
            $meta['hook_count']     = is_array($meta['hooks']) ? count($meta['hooks']) : 0;
            $meta['settings_count'] = is_array($meta['settings']) ? count($meta['settings']) : 0;
            $meta['config']         = $record !== null ? self::decodeConfig((string) ($record['config'] ?? '{}')) : [];
            $meta['has_entry']      = is_file($base . '/' . $dir . '/hooks.php');

            $plugins[] = $meta;

            self::sync($meta, $meta['enabled']);
        }

        usort($plugins, static fn (array $a, array $b): int => ($b['enabled'] <=> $a['enabled']) ?: strcmp($a['name'], $b['name']));

        return $plugins;
    }

    private static function sync(array $meta, bool $enabled): void
    {
        try {
            $exists = DB::table('plugins')->where('plugin_id', (string) $meta['id'])->first();

            $row = [
                'name'        => (string) $meta['name'],
                'version'     => (string) $meta['version'],
                'author'      => (string) $meta['author'],
                'description' => (string) $meta['description'],
                'requires'    => json_encode($meta['requires'] ?? [], JSON_UNESCAPED_UNICODE),
                'permissions' => json_encode($meta['permissions'] ?? [], JSON_UNESCAPED_UNICODE),
                'hooks'       => json_encode($meta['hooks'] ?? [], JSON_UNESCAPED_UNICODE),
                'update_time' => date('Y-m-d H:i:s'),
            ];

            if ($exists === null) {
                $row['plugin_id']   = (string) $meta['id'];
                $row['config']      = '{}';
                $row['status']      = $enabled ? 1 : 0;
                $row['create_time'] = date('Y-m-d H:i:s');
                DB::table('plugins')->insert($row);

                return;
            }

            DB::table('plugins')->where('plugin_id', (string) $meta['id'])->update($row);
        } catch (\Throwable $e) {
            Log::warning('同步插件记录失败', ['plugin' => $meta['id'], 'message' => $e->getMessage()]);
        }
    }

    /** 已启用插件 ID 列表 */
    public static function enabledIds(): array
    {
        try {
            $rows = DB::table('plugins')->where('status', 1)->select('plugin_id')->get();
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): string => (string) $row['plugin_id'], $rows);
    }

    public static function isEnabled(string $id): bool
    {
        return in_array($id, self::enabledIds(), true);
    }

    /** 启用插件：校验依赖 → 标记状态 → 记录钩子快照 */
    public static function enable(string $id): array
    {
        $id = preg_replace('/[^A-Za-z0-9_\-]/', '', $id) ?? '';

        if ($id === '' || !is_file(self::dir() . '/' . $id . '/plugin.json')) {
            return ['ok' => false, 'message' => '插件不存在或缺少 plugin.json'];
        }

        $meta = self::meta($id);
        $check = self::checkRequires($meta);

        if (!$check['ok']) {
            return $check;
        }

        try {
            self::sync($meta, true);

            DB::table('plugins')->where('plugin_id', $id)->update([
                'status'      => 1,
                'update_time' => date('Y-m-d H:i:s'),
            ]);

            // 钩子快照
            DB::table('hooks')->where('plugin_id', $id)->delete();
            foreach ((array) ($meta['hooks'] ?? []) as $hook) {
                DB::table('hooks')->insert([
                    'plugin_id'   => $id,
                    'name'        => (string) $hook,
                    'priority'    => 10,
                    'status'      => 1,
                    'create_time' => date('Y-m-d H:i:s'),
                ]);
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '启用失败：' . $e->getMessage()];
        }

        self::clearCache();

        return ['ok' => true, 'message' => '插件「' . $meta['name'] . '」已启用'];
    }

    public static function disable(string $id): array
    {
        $id = preg_replace('/[^A-Za-z0-9_\-]/', '', $id) ?? '';

        if ($id === '') {
            return ['ok' => false, 'message' => '参数错误'];
        }

        try {
            DB::table('plugins')->where('plugin_id', $id)->update([
                'status'      => 0,
                'update_time' => date('Y-m-d H:i:s'),
            ]);
            DB::table('hooks')->where('plugin_id', $id)->delete();
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '停用失败：' . $e->getMessage()];
        }

        self::clearCache();

        return ['ok' => true, 'message' => '插件已停用'];
    }

    /** 依赖检查 */
    public static function checkRequires(array $meta): array
    {
        $requires = (array) ($meta['requires'] ?? []);

        if (!empty($requires['app']) && !version_compare(NB_VERSION, ltrim((string) $requires['app'], '>='), '>=')) {
            return ['ok' => false, 'message' => '需要程序版本 ' . $requires['app']];
        }

        if (!empty($requires['php']) && !version_compare(PHP_VERSION, ltrim((string) $requires['php'], '>='), '>=')) {
            return ['ok' => false, 'message' => '需要 PHP ' . $requires['php']];
        }

        foreach ((array) ($requires['plugins'] ?? []) as $dependency) {
            if (!self::isEnabled((string) $dependency)) {
                return ['ok' => false, 'message' => '需要先启用依赖插件：' . $dependency];
            }
        }

        return ['ok' => true, 'message' => ''];
    }

    /** 插件配置 */
    public static function config(string $id): array
    {
        if (array_key_exists($id, self::$configCache)) {
            return self::$configCache[$id];
        }

        try {
            $row = DB::table('plugins')->where('plugin_id', $id)->first();
        } catch (\Throwable) {
            return self::$configCache[$id] = [];
        }

        return self::$configCache[$id] = $row === null ? [] : self::decodeConfig((string) ($row['config'] ?? '{}'));
    }

    /** 读取配置项（含 plugin.json 默认值） */
    public static function option(string $id, string $key, mixed $default = null): mixed
    {
        $meta    = self::meta($id);
        $config  = self::config($id);
        $defaults = [];

        foreach ((array) ($meta['settings'] ?? []) as $setting) {
            if (isset($setting['key'])) {
                $defaults[(string) $setting['key']] = $setting['default'] ?? null;
            }
        }

        if (array_key_exists($key, $config)) {
            return $config[$key];
        }

        return array_key_exists($key, $defaults) ? $defaults[$key] : $default;
    }

    public static function saveConfig(string $id, array $values): array
    {
        $meta    = self::meta($id);
        $allowed = [];

        foreach ((array) ($meta['settings'] ?? []) as $setting) {
            if (isset($setting['key'])) {
                $allowed[(string) $setting['key']] = $setting;
            }
        }

        $config = self::config($id);

        foreach ($values as $key => $value) {
            if (!isset($allowed[$key])) {
                continue;
            }

            $type = (string) ($allowed[$key]['type'] ?? 'text');

            $config[$key] = match ($type) {
                'switch' => in_array((string) $value, ['1', 'true', 'on'], true) ? 1 : 0,
                'number' => (int) $value,
                default  => mb_substr(trim((string) $value), 0, 500),
            };
        }

        try {
            DB::statement(
                'UPDATE `' . DB::tableName('plugins') . '` SET `config` = ?, `update_time` = ? WHERE `plugin_id` = ?',
                [json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $id]
            );
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '保存失败：' . $e->getMessage()];
        }

        self::$configCache[$id] = $config;

        return ['ok' => true, 'message' => '插件配置已保存'];
    }

    /** 加载已启用插件的 hooks.php */
    public static function boot(): void
    {
        foreach (self::enabledIds() as $id) {
            $file = self::dir() . '/' . $id . '/hooks.php';

            if (!is_file($file)) {
                continue;
            }

            try {
                include $file;
            } catch (\Throwable $e) {
                Log::error('插件加载失败', ['plugin' => $id, 'message' => $e->getMessage()]);
            }
        }
    }

    private static function decodeConfig(string $json): array
    {
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** 删除插件（先停用，再删目录与记录） */
    public static function delete(string $id): array
    {
        $id = preg_replace('/[^A-Za-z0-9_\-]/', '', $id) ?? '';

        if ($id === '') {
            return ['ok' => false, 'message' => '参数错误'];
        }

        if (self::isEnabled($id)) {
            return ['ok' => false, 'message' => '请先停用插件再删除'];
        }

        $dir = self::dir() . '/' . $id;

        if (!is_dir($dir)) {
            return ['ok' => false, 'message' => '插件目录不存在'];
        }

        if (!self::removeDir($dir)) {
            return ['ok' => false, 'message' => '目录删除失败，请检查 plugins/ 目录权限'];
        }

        try {
            DB::table('hooks')->where('plugin_id', $id)->delete();
            DB::table('plugins')->where('plugin_id', $id)->delete();
        } catch (\Throwable) {
            // 忽略
        }

        self::$metas = null;
        unset(self::$configCache[$id]);

        self::clearCache();

        Log::info('删除插件', ['plugin' => $id]);

        return ['ok' => true, 'message' => '插件「' . $id . '」已删除'];
    }

    /** 递归删除目录 */
    private static function removeDir(string $dir): bool
    {
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . '/' . $item;

            if (is_dir($path)) {
                if (!self::removeDir($path)) {
                    return false;
                }
            } elseif (!@unlink($path)) {
                return false;
            }
        }

        return @rmdir($dir);
    }

    /** 清空页面缓存 */
    public static function clearCache(): void
    {
        $dir = NB_ROOT . '/storage/cache';

        if (!is_dir($dir)) {
            return;
        }

        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
