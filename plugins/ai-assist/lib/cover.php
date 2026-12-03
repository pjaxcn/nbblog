<?php
/**
 * 封面生成：1200×630 渐变图 + 大标题 + 站点名
 *
 * 纯本地 GD 实现，不依赖任何外部服务。字体用文泉驿微米黑（随插件自带）。
 */
declare(strict_types=1);

if (!function_exists('aiMakeCover')) {
    /**
     * @return string 成功返回 /uploads/... 相对地址，失败返回空串
     */
    function aiMakeCover(string $title, string $style = 'auto'): string
    {
        if (!extension_loaded('gd')) {
            return '';
        }

        $font = dirname(__DIR__) . '/assets/fonts/wqy-microhei.ttc';

        if (!is_file($font)) {
            return '';
        }

        $w = 1200;
        $h = 630;

        $im = imagecreatetruecolor($w, $h);

        if ($im === false) {
            return '';
        }

        [$from, $to] = aiCoverPalette($style, $title);

        // 垂直渐变
        for ($y = 0; $y < $h; $y++) {
            $t   = $y / ($h - 1);
            $col = imagecolorallocate(
                $im,
                (int) round($from[0] + ($to[0] - $from[0]) * $t),
                (int) round($from[1] + ($to[1] - $from[1]) * $t),
                (int) round($from[2] + ($to[2] - $from[2]) * $t)
            );
            imageline($im, 0, $y, $w, $y, $col);
        }

        // 装饰圆
        $soft = imagecolorallocatealpha($im, 255, 255, 255, 112);
        imagefilledellipse($im, 1030, 80, 470, 470, $soft);
        imagefilledellipse($im, 130, 610, 330, 330, $soft);
        imagefilledellipse($im, 900, 520, 180, 180, imagecolorallocatealpha($im, 255, 255, 255, 96));

        // 标题
        $white = imagecolorallocate($im, 255, 255, 255);
        $size  = 62;
        $lines = aiWrapLines($title, $size, $font, $w - 200, 3);

        $lineHeight = 96;
        $startY     = (int) (($h / 2) + ($size * 0.35) - (count($lines) - 1) * $lineHeight / 2);

        foreach ($lines as $i => $line) {
            imagettftext($im, $size, 0, 100, $startY + $i * $lineHeight, $white, $font, $line);
        }

        // 底部：站点名 + 日期
        $site = function_exists('setting') ? (string) setting('site.name', 'nbblog') : 'nbblog';
        $dim  = imagecolorallocatealpha($im, 255, 255, 255, 40);

        imagettftext($im, 26, 0, 100, $h - 72, $dim, $font, $site . '  ·  ' . date('Y.m.d'));

        // 落盘
        $relative = '/uploads/ai-covers/' . date('Y/m') . '/' . date('d') . '-' . bin2hex(random_bytes(6)) . '.jpg';
        $absolute = NB_ROOT . $relative;

        if (!is_dir(dirname($absolute))) {
            @mkdir(dirname($absolute), 0755, true);
        }

        $ok = imagejpeg($im, $absolute, 88);
        imagedestroy($im);

        if (!$ok || !is_file($absolute)) {
            return '';
        }

        @chmod($absolute, 0644);

        return $relative;
    }
}

if (!function_exists('aiCoverPalette')) {
    /** 配色：auto 时按标题内容取稳定的一组 */
    function aiCoverPalette(string $style, string $title): array
    {
        $presets = [
            'blue'   => [[37, 99, 235], [79, 70, 229]],
            'green'  => [[22, 163, 74], [13, 148, 136]],
            'purple' => [[124, 58, 237], [219, 39, 119]],
            'orange' => [[234, 88, 12], [225, 29, 72]],
            'dark'   => [[17, 24, 39], [55, 65, 81]],
        ];

        if (isset($presets[$style])) {
            return $presets[$style];
        }

        $keys = array_keys($presets);
        $sum  = 0;

        foreach (mb_str_split($title) as $ch) {
            $sum += (int) (mb_ord($ch) % 97);
        }

        return $presets[$keys[$sum % count($keys)]];
    }
}

if (!function_exists('aiWrapLines')) {
    /** 按像素宽度折行，超过 maxLines 时最后一行加省略号 */
    function aiWrapLines(string $text, int $size, string $font, int $maxWidth, int $maxLines): array
    {
        $text  = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $chars = mb_str_split($text);
        $lines = [];
        $line  = '';

        foreach ($chars as $ch) {
            $try  = $line . $ch;
            $box  = imagettfbbox($size, 0, $font, $try);
            $wide = $box === false ? 0 : abs($box[2] - $box[0]);

            if ($wide > $maxWidth && $line !== '') {
                $lines[] = $line;
                $line    = $ch;

                if (count($lines) >= $maxLines) {
                    break;
                }

                continue;
            }

            $line = $try;
        }

        if ($line !== '' && count($lines) < $maxLines) {
            $lines[] = $line;
        }

        if ($lines === []) {
            $lines[] = mb_substr($text, 0, 12);
        }

        if (count($lines) === $maxLines && mb_strlen(implode('', $lines)) < mb_strlen($text)) {
            $last = $lines[$maxLines - 1];

            while (mb_strlen($last) > 1) {
                $last = mb_substr($last, 0, mb_strlen($last) - 1);
                $box  = imagettfbbox($size, 0, $font, $last . '…');

                if ($box !== false && abs($box[2] - $box[0]) <= $maxWidth) {
                    break;
                }
            }

            $lines[$maxLines - 1] = $last . '…';
        }

        return $lines;
    }
}
