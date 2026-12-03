<?php
declare(strict_types=1);

namespace Nb\Model;

use Nb\Core\Config;
use Nb\Core\DB;
use Nb\Core\Log;

/**
 * 主题：目录即主题，theme.json 声明元信息与设置项
 */
final class ThemeModel
{
    private static ?array $metas = null;
    private static ?array $activeConfig = null;
    private static ?string $activeId = null;

    public static function dir(): string
    {
        return NB_ROOT . '/themes';
    }

    /** 读取某个主题的 theme.json */
    public static function meta(string $id): array
    {
        if (self::$metas === null) {
            self::$metas = [];
        }

        if (isset(self::$metas[$id])) {
            return self::$metas[$id];
        }

        $file = self::dir() . '/' . $id . '/theme.json';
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
            'screenshot'  => '',
            'parent'      => '',
            'options'     => [],
        ];

        return self::$metas[$id] = $meta;
    }

    /** 当前启用主题（目录不存在时回落到任一可用主题） */
    public static function active(): string
    {
        if (self::$activeId !== null) {
            return self::$activeId;
        }

        $configured = (string) Config::get('THEME', 'default');
        $configured = $configured !== '' ? $configured : 'default';

        if (!is_dir(self::dir() . '/' . $configured)) {
            $fallback   = self::firstAvailable('');
            $configured = $fallback !== '' ? $fallback : 'default';
        }

        return self::$activeId = $configured;
    }

    /** 找到第一个可用主题（可排除某个 id） */
    private static function firstAvailable(string $except = ''): string
    {
        $base = self::dir();

        if (!is_dir($base)) {
            return '';
        }

        $dirs = scandir($base) ?: [];
        sort($dirs);

        foreach ($dirs as $dir) {
            if ($dir === '.' || $dir === '..' || $dir === $except) {
                continue;
            }

            if (is_file($base . '/' . $dir . '/theme.json')) {
                return $dir;
            }
        }

        return '';
    }

    /** 主题继承链：子主题 → 父主题 */
    public static function chain(): array
    {
        $active = self::active();
        $chain  = [$active];
        $parent = (string) (self::meta($active)['parent'] ?? '');

        if ($parent !== '' && $parent !== $active && is_dir(self::dir() . '/' . $parent)) {
            $chain[] = $parent;
        }

        return $chain;
    }

    /** 扫描全部主题并同步 nb_themes */
    public static function scan(): array
    {
        $base = self::dir();

        if (!is_dir($base)) {
            return [];
        }

        $dirs = scandir($base) ?: [];
        $themes = [];
        $active = self::active();

        foreach ($dirs as $dir) {
            if ($dir === '.' || $dir === '..' || !is_dir($base . '/' . $dir)) {
                continue;
            }

            if (!is_file($base . '/' . $dir . '/theme.json')) {
                continue;
            }

            $meta = self::meta($dir);

            $meta['active']   = $dir === $active;
            $meta['has_shot'] = $meta['screenshot'] !== ''
                && is_file($base . '/' . $dir . '/' . $meta['screenshot']);
            // 缩略图是静态文件，必须直连；用 url() 会在动态模式下被拼成
            // /index.php/themes/x.png，请求被当成路由处理，结果 404
            $meta['shot_url'] = $meta['has_shot']
                ? static_url('/themes/' . $dir . '/' . $meta['screenshot'])
                : '';
            $meta['options_count'] = is_array($meta['options']) ? count($meta['options']) : 0;

            $themes[] = $meta;

            self::sync($meta, $dir === $active);
        }

        usort($themes, static fn (array $a, array $b): int => ($b['active'] <=> $a['active']) ?: strcmp($a['name'], $b['name']));

        return $themes;
    }

    /** 同步主题记录到数据库 */
    private static function sync(array $meta, bool $active): void
    {
        try {
            $exists = DB::table('themes')->where('theme_id', (string) $meta['id'])->first();

            if ($exists === null) {
                DB::table('themes')->insert([
                    'theme_id'    => (string) $meta['id'],
                    'name'        => (string) $meta['name'],
                    'version'     => (string) $meta['version'],
                    'author'      => (string) $meta['author'],
                    'screenshot'  => (string) $meta['screenshot'],
                    'config'      => '{}',
                    'status'      => $active ? 1 : 0,
                    'create_time' => date('Y-m-d H:i:s'),
                    'update_time' => date('Y-m-d H:i:s'),
                ]);

                return;
            }

            DB::table('themes')->where('theme_id', (string) $meta['id'])->update([
                'name'        => (string) $meta['name'],
                'version'     => (string) $meta['version'],
                'author'      => (string) $meta['author'],
                'screenshot'  => (string) $meta['screenshot'],
                'status'      => $active ? 1 : 0,
                'update_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('同步主题记录失败', ['theme' => $meta['id'], 'message' => $e->getMessage()]);
        }
    }

    /** 主题已保存的配置 */
    public static function config(string $id): array
    {
        try {
            $row = DB::table('themes')->where('theme_id', $id)->first();
        } catch (\Throwable) {
            return [];
        }

        if ($row === null) {
            return [];
        }

        $decoded = json_decode((string) ($row['config'] ?? '{}'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** 当前主题的配置（含默认值） */
    public static function activeOptions(): array
    {
        if (self::$activeConfig !== null) {
            return self::$activeConfig;
        }

        $options = [];

        foreach (self::chain() as $theme) {
            $meta = self::meta($theme);

            foreach ((array) ($meta['options'] ?? []) as $option) {
                if (isset($option['key'])) {
                    $options[(string) $option['key']] = $option['default'] ?? null;
                }
            }
        }

        foreach (self::config(self::active()) as $key => $value) {
            $options[$key] = $value;
        }

        return self::$activeConfig = $options;
    }

    /** 读取单个主题配置项 */
    public static function option(string $key, mixed $default = null): mixed
    {
        $options = self::activeOptions();

        return array_key_exists($key, $options) ? $options[$key] : $default;
    }

    /**
     * 主题提供的页面模板（theme.json 的 page_templates，含父主题）
     *
     * @return array<string, string> 模板键 => 显示名
     */
    public static function pageTemplates(?string $id = null): array
    {
        $id   = $id !== null && $id !== '' ? $id : self::active();
        $list = $id === self::active() ? self::chain() : [$id, (string) (self::meta($id)['parent'] ?? '')];

        $templates = [];

        foreach (array_filter($list) as $theme) {
            foreach ((array) (self::meta($theme)['page_templates'] ?? []) as $key => $label) {
                $templates[(string) $key] = (string) $label;
            }
        }

        return $templates !== [] ? $templates : ['default' => '默认页面'];
    }

    /** 启用主题 */
    public static function enable(string $id): array
    {
        $id = preg_replace('/[^A-Za-z0-9_\-]/', '', $id) ?? '';

        if ($id === '' || !is_file(self::dir() . '/' . $id . '/theme.json')) {
            return ['ok' => false, 'message' => '主题不存在或缺少 theme.json'];
        }

        if (!self::writeEnv($id)) {
            return ['ok' => false, 'message' => '写入 .env 失败，请检查根目录权限'];
        }

        try {
            DB::table('themes')->update(['status' => 0]);
            DB::table('themes')->where('theme_id', $id)->update([
                'status'      => 1,
                'update_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '更新主题状态失败：' . $e->getMessage()];
        }

        Config::set('THEME', $id);
        self::$activeId    = $id;
        self::$activeConfig = null;

        return ['ok' => true, 'message' => '已切换到主题「' . self::meta($id)['name'] . '」'];
    }

    /** 保存主题设置 */
    public static function saveConfig(string $id, array $values): array
    {
        $meta = self::meta($id);
        $allowed = [];

        foreach ((array) ($meta['options'] ?? []) as $option) {
            if (isset($option['key'])) {
                $allowed[(string) $option['key']] = $option;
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
                'UPDATE `' . DB::tableName('themes') . '` SET `config` = ?, `update_time` = ? WHERE `theme_id` = ?',
                [json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $id]
            );
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '保存失败：' . $e->getMessage()];
        }

        self::$activeConfig = null;

        return ['ok' => true, 'message' => '主题设置已保存'];
    }

    /**
     * 删除主题：目录与配置一并彻底删除
     * 若删的是当前启用主题，会先自动切换到其它可用主题（至少保留一个）
     */
    public static function delete(string $id): array
    {
        $id = preg_replace('/[^A-Za-z0-9_\-]/', '', $id) ?? '';

        if ($id === '') {
            return ['ok' => false, 'message' => '参数错误'];
        }

        $dir = self::dir() . '/' . $id;

        if (!is_dir($dir)) {
            return ['ok' => false, 'message' => '主题目录不存在'];
        }

        $wasActive   = $id === self::active();
        $replacement = '';

        if ($wasActive) {
            $replacement = self::firstAvailable($id);

            if ($replacement === '') {
                return ['ok' => false, 'message' => '这是最后一个主题，至少需要保留一个可用的主题'];
            }
        }

        // 先切换主题（避免 .env 短暂指向已删除的目录），再删文件
        $switched = '';

        if ($wasActive) {
            $result = self::enable($replacement);

            if (!$result['ok']) {
                return ['ok' => false, 'message' => '切换主题失败：' . $result['message']];
            }

            $switched = $replacement;
        }

        if (!self::removeDir($dir)) {
            return ['ok' => false, 'message' => '目录删除失败，请检查 themes/ 目录权限'];
        }

        try {
            DB::table('themes')->where('theme_id', $id)->delete();
        } catch (\Throwable) {
            // 记录残留不影响使用，下次扫描会重新同步
        }

        self::$metas        = null;
        self::$activeConfig = null;
        self::$activeId     = null;

        PluginModel::clearCache();

        Log::info('删除主题', ['theme' => $id, 'switched_to' => $switched]);

        return [
            'ok'      => true,
            'message' => '主题「' . $id . '」已彻底删除'
                . ($switched !== '' ? '，已自动切换到「' . $switched . '」' : ''),
        ];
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

    /** 改写 .env 中的 THEME */
    private static function writeEnv(string $theme): bool
    {
        $path = NB_ROOT . '/.env';

        if (!is_file($path)) {
            return false;
        }

        $content = (string) file_get_contents($path);

        if (preg_match('/^THEME=.*$/m', $content) === 1) {
            $content = (string) preg_replace('/^THEME=.*$/m', 'THEME=' . $theme, $content);
        } else {
            $content = rtrim($content, "\n") . "\nTHEME=" . $theme . "\n";
        }

        return @file_put_contents($path, $content) !== false;
    }
}
