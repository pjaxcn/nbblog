<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 精简 Markdown 解析器（零依赖）
 *
 * 支持：标题（可带 {#自定义id}）、粗体/斜体/删除线、行内代码、代码块、
 *      引用、有序/无序列表、表格、分割线、链接、图片、段落。
 * 输出默认转义 HTML，链接协议白名单，避免 XSS。
 */
final class Markdown
{
    /** @var array<int, array{level:int, id:string, text:string}> */
    private array $toc = [];

    public function parse(string $markdown): string
    {
        $this->toc = [];
        $text = str_replace(["\r\n", "\r"], "\n", $markdown);

        return $this->blocks(explode("\n", trim($text)));
    }

    /** @return array<int, array{level:int, id:string, text:string}> */
    public function toc(): array
    {
        return $this->toc;
    }

    /**
     * @param array<int, string> $lines
     */
    private function blocks(array $lines): string
    {
        $html  = [];
        $i     = 0;
        $total = count($lines);

        while ($i < $total) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // ------------------------------------------------------ 代码块
            if (preg_match('/^```+\s*([A-Za-z0-9#+._-]*)\s*$/', $line, $m)) {
                $lang = $m[1];
                $code = [];
                $i++;

                while ($i < $total && !preg_match('/^```+\s*$/', $lines[$i])) {
                    $code[] = $lines[$i];
                    $i++;
                }
                $i++;

                $html[] = '<pre class="code-block"><code'
                    . ($lang !== '' ? ' class="language-' . e($lang) . '"' : '')
                    . '>' . e(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            // ------------------------------------------------------ 分割线
            if (preg_match('/^\s*(-{3,}|\*{3,}|_{3,})\s*$/', $line)) {
                $html[] = '<hr>';
                $i++;
                continue;
            }

            // ------------------------------------------------------ 标题
            if (preg_match('/^(#{1,6})\s+(.+?)\s*$/', $line, $m)) {
                $level = strlen($m[1]);
                $raw   = $m[2];
                $id    = '';

                if (preg_match('/^(.*?)\s*\{#([\w\-]+)\}$/', $raw, $mm)) {
                    $raw = $mm[1];
                    $id  = $mm[2];
                }

                $id = $id !== '' ? $id : (Str::slug($raw) ?: 'h-' . (count($this->toc) + 1));

                if ($level >= 2 && $level <= 3) {
                    $this->toc[] = ['level' => $level, 'id' => $id, 'text' => trim(strip_tags($raw))];
                }

                $html[] = sprintf('<h%d id="%s">%s</h%d>', $level, e($id), self::inline($raw), $level);
                $i++;
                continue;
            }

            // ------------------------------------------------------ 表格
            if (str_contains($line, '|')
                && isset($lines[$i + 1])
                && preg_match('/^\s*\|?[\s:\-|]+\|[\s:\-|]*$/', $lines[$i + 1])
            ) {
                [$table, $i] = $this->table($lines, $i);
                $html[]      = $table;
                continue;
            }

            // ------------------------------------------------------ 引用
            if (preg_match('/^>\s?(.*)$/', $line)) {
                $quote = [];

                while ($i < $total && preg_match('/^>\s?(.*)$/', $lines[$i], $m)) {
                    $quote[] = $m[1];
                    $i++;
                }

                $html[] = '<blockquote>' . $this->blocks($quote) . '</blockquote>';
                continue;
            }

            // ------------------------------------------------------ 无序列表
            if (preg_match('/^[-*+]\s+(.+)$/', $line)) {
                $items = [];

                while ($i < $total && preg_match('/^[-*+]\s+(.+)$/', $lines[$i], $m)) {
                    $items[] = self::inline($m[1]);
                    $i++;
                }

                $html[] = '<ul>' . implode('', array_map(static fn (string $t): string => '<li>' . $t . '</li>', $items)) . '</ul>';
                continue;
            }

            // ------------------------------------------------------ 有序列表
            if (preg_match('/^\d+[.)]\s+(.+)$/', $line)) {
                $items = [];

                while ($i < $total && preg_match('/^\d+[.)]\s+(.+)$/', $lines[$i], $m)) {
                    $items[] = self::inline($m[1]);
                    $i++;
                }

                $html[] = '<ol>' . implode('', array_map(static fn (string $t): string => '<li>' . $t . '</li>', $items)) . '</ol>';
                continue;
            }

            // ------------------------------------------------------ 段落
            $paragraph = [];

            while ($i < $total
                && trim($lines[$i]) !== ''
                && !preg_match('/^(#{1,6}\s|```|>|[-*+]\s|\d+[.)]\s)/', $lines[$i])
            ) {
                $paragraph[] = trim($lines[$i]);
                $i++;
            }

            if ($paragraph === []) {
                $i++;
                continue;
            }

            $html[] = '<p>' . self::inline(implode(' ', $paragraph)) . '</p>';
        }

        return implode("\n", $html);
    }

    /**
     * @param array<int, string> $lines
     * @return array{0:string, 1:int}
     */
    private function table(array $lines, int $start): array
    {
        $split = static function (string $row): array {
            $row = trim(trim($row), '|');

            return array_map(static fn (string $cell): string => trim($cell), explode('|', $row));
        };

        $header = $split($lines[$start]);
        $index  = $start + 2;
        $rows   = [];

        while (isset($lines[$index]) && trim($lines[$index]) !== '' && str_contains($lines[$index], '|')) {
            $rows[] = $split($lines[$index]);
            $index++;
        }

        $html = '<div class="table-wrap"><table><thead><tr>';
        foreach ($header as $cell) {
            $html .= '<th>' . self::inline($cell) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td>' . self::inline($cell) . '</td>';
            }
            $html .= '</tr>';
        }

        return [$html . '</tbody></table></div>', $index];
    }

    /** 行内元素解析（先转义，再插入标签） */
    public static function inline(string $text): string
    {
        $codes = [];

        $text = preg_replace_callback('/`([^`\n]+)`/', static function (array $m) use (&$codes): string {
            $key          = "\x01" . count($codes) . "\x01";
            $codes[$key]  = '<code>' . e($m[1]) . '</code>';

            return $key;
        }, $text) ?? $text;

        $text = e($text);

        // 图片
        $text = preg_replace_callback(
            '/!\[([^\]]*)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/',
            static fn (array $m): string => '<img src="' . self::safeUrl($m[2]) . '" alt="' . e($m[1]) . '" loading="lazy">',
            $text
        ) ?? $text;

        // 链接
        $text = preg_replace_callback(
            '/\[([^\]]+)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/',
            static function (array $m): string {
                $url      = self::safeUrl($m[2]);
                $external = preg_match('#^https?://#i', $url) === 1;

                return '<a href="' . $url . '"'
                    . ($external ? ' target="_blank" rel="noopener nofollow"' : '')
                    . '>' . $m[1] . '</a>';
            },
            $text
        ) ?? $text;

        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/__([^_]+)__/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/~~([^~]+)~~/', '<del>$1</del>', $text) ?? $text;
        $text = preg_replace('/(?<![\*\w])\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $text) ?? $text;

        return $codes === [] ? $text : strtr($text, $codes);
    }

    private static function safeUrl(string $url): string
    {
        $decoded = html_entity_decode($url, ENT_QUOTES, 'UTF-8');

        if (preg_match('#^\s*(javascript|data|vbscript):#i', $decoded)) {
            return '#';
        }

        return $url;
    }
}
