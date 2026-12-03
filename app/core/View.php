<?php
declare(strict_types=1);

namespace Nb\Core;

use Nb\Model\ThemeModel;

/**
 * 原生 PHP 模板渲染：主题目录 themes/{theme}/，支持 layout 与片段
 */
final class View
{
    private static array $sections = [];
    private static ?string $currentSection = null;

    public static function theme(): string
    {
        return ThemeModel::active();
    }

    /**
     * 渲染模板
     *
     * 前台：themes/{theme}/index.php 等，模板名不带前缀（随主题切换）
     * 后台：app/views/admin/xxx.php，模板名以 admin/ 开头（固定，不随主题）
     * 例如：render('index')、render('admin/dashboard', [], 'admin/layout')
     */
    public static function render(string $template, array $data = [], ?string $layout = 'layout'): Response
    {
        $html = self::capture($template, $data);

        if ($layout !== null && $layout !== '') {
            $html = self::capture($layout, $data + ['content' => $html]);
        }

        return Response::html($html);
    }

    /** 渲染并返回 HTML 字符串（供控制器拼装或片段嵌套） */
    public static function capture(string $template, array $data = []): string
    {
        $file = self::path($template);

        if ($file === null) {
            throw new HttpException(500, '模板不存在：' . $template);
        }

        $vars = $data + self::shared();

        ob_start();
        try {
            extract($vars, EXTR_SKIP);
            include $file;
        } finally {
            $output = ob_get_clean();
        }

        return (string) $output;
    }

    /**
     * 渲染片段：优先当前主题 partials，其次后台后台公共 partials
     * （pager 等通用片段前后台共用）
     */
    public static function partial(string $name, array $data = []): string
    {
        $name = trim($name, '/');

        if (str_contains($name, '/')) {
            return self::capture($name, $data);
        }

        foreach (['partials/' . $name, 'admin/partials/' . $name] as $candidate) {
            if (self::path($candidate) !== null) {
                return self::capture($candidate, $data);
            }
        }

        throw new HttpException(500, '片段不存在：' . $name);
    }

    /**
     * 模板文件路径
     * admin/ 开头 → app/views/admin/（固定）
     * 其余 → themes/{theme}/（随主题切换，支持子主题继承）
     */
    public static function path(string $template): ?string
    {
        $template = trim($template, '/');

        if (str_starts_with($template, 'admin/')) {
            $file = NB_ROOT . '/app/views/' . $template . '.php';

            return is_file($file) ? $file : null;
        }

        foreach (ThemeModel::chain() as $theme) {
            $file = NB_ROOT . '/themes/' . $theme . '/' . $template . '.php';

            if (is_file($file)) {
                return $file;
            }
        }

        return null;
    }

    /** 共享变量：$site / $user / $theme / $version / $theme_options */
    private static function shared(): array
    {
        return [
            'site'          => setting(),
            'user'          => Auth::user(),
            'theme'         => self::theme(),
            'theme_options' => ThemeModel::activeOptions(),
            'version'       => NB_VERSION,
        ];
    }

    // ------------------------------------------------------------ section 支持
    public static function start(string $name): void
    {
        self::$currentSection = $name;
        ob_start();
    }

    public static function stop(): void
    {
        if (self::$currentSection === null) {
            return;
        }

        self::$sections[self::$currentSection] = (string) ob_get_clean();
        self::$currentSection = null;
    }

    public static function section(string $name, string $default = ''): string
    {
        return self::$sections[$name] ?? $default;
    }
}
