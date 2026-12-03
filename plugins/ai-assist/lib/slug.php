<?php
/**
 * 别名清洗：保证落库的一定是纯英文短横线
 *
 * AI 偶尔会返回中文或拼音串，这里统一过滤；实在拿不到可用英文时，
 * 退化成 post-xxxxxxxx（至少 URL 是纯 ASCII，不会变成一长串 %E4%B8%AD...）
 */
declare(strict_types=1);

if (!function_exists('aiCleanSlug')) {
    /**
     * @return array{slug: string, fallback: bool}
     */
    function aiCleanSlug(string $raw, string $title = ''): array
    {
        $slug = strtolower(trim($raw));

        // 只保留 a-z 0-9，其余（中文、拼音符号、下划线等）一律折叠成短横线
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        $slug = preg_replace('/-{2,}/', '-', $slug) ?? '';
        $slug = trim((string) $slug, '-');
        $slug = mb_substr($slug, 0, 80);
        $slug = trim($slug, '-');

        $invalid = $slug === ''
            || strlen($slug) < 3
            || preg_match('/^[0-9\-]+$/', $slug) === 1;

        if (!$invalid) {
            return ['slug' => $slug, 'fallback' => false];
        }

        // 兜底：用标题 + 时间生成稳定可读的英文别名
        $seed = $title !== '' ? $title : (string) microtime(true);
        $hash = substr(md5($seed . '|' . microtime(true) . '|' . random_int(1000, 9999)), 0, 8);

        return ['slug' => 'post-' . $hash, 'fallback' => true];
    }
}
