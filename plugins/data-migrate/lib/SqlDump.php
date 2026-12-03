<?php
/**
 * 轻量 SQL dump 解析器
 *
 * 只关心 INSERT INTO ... VALUES (...),(...) 语句，把它还原成
 * ['表名' => [ ['列名' => 值, ...], ... ]]
 */

declare(strict_types=1);

namespace NbPlugin\DataMigrate;

final class SqlDump
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $tables = [];

    /** @var array<string, list<string>> 表名 => 列顺序（来自 CREATE TABLE） */
    private array $columns = [];

    private int $rows = 0;

    /** 解析整个 SQL 文本 */
    public static function parse(string $sql): self
    {
        $dump = new self();
        $dump->scan($sql);

        return $dump;
    }

    /** 某张表的所有行（表名不含前缀也能匹配） */
    public function table(string ...$names): array
    {
        foreach ($names as $name) {
            if (isset($this->tables[$name])) {
                return $this->tables[$name];
            }
        }

        // 前缀匹配：emlog_blog / wp_posts / zbp_post
        foreach ($this->tables as $key => $rows) {
            foreach ($names as $name) {
                if ($key === $name || substr($key, -strlen($name) - 1) === '_' . $name) {
                    return $rows;
                }
            }
        }

        return [];
    }

    public function rowCount(): int
    {
        return $this->rows;
    }

    public function tableNames(): array
    {
        return array_keys($this->tables);
    }

    // ------------------------------------------------------------ 内部

    private function scan(string $sql): void
    {
        // 先扫一遍建表语句，拿到列顺序（mysqldump 的 INSERT 通常不带列名）
        $this->scanCreates($sql);

        $len = strlen($sql);
        $pos = 0;

        while ($pos < $len) {
            $pos = $this->nextInsert($sql, $pos, $len);

            if ($pos < 0) {
                break;
            }

            $pos = $this->readInsert($sql, $pos, $len);
        }
    }

    /** 解析 CREATE TABLE 的列顺序 */
    private function scanCreates(string $sql): void
    {
        $len = strlen($sql);
        $pos = 0;

        while (($found = stripos($sql, 'CREATE TABLE', $pos)) !== false) {
            $cursor = $found + 12;
            $cursor = $this->skipSpace($sql, $cursor, $len);

            // IF NOT EXISTS
            if (stripos(substr($sql, $cursor, 13), 'IF NOT EXISTS') === 0) {
                $cursor = $this->skipSpace($sql, $cursor + 13, $len);
            }

            // 表名
            $name = '';

            if ($cursor < $len && $sql[$cursor] === '`') {
                $end = strpos($sql, '`', $cursor + 1);

                if ($end === false) {
                    break;
                }

                $name   = substr($sql, $cursor + 1, $end - $cursor - 1);
                $cursor = $end + 1;
            } else {
                $start = $cursor;

                while ($cursor < $len && preg_match('/[A-Za-z0-9_.$]/', $sql[$cursor])) {
                    $cursor++;
                }

                $name = substr($sql, $start, $cursor - $start);
            }

            $cursor = $this->skipSpace($sql, $cursor, $len);

            if ($cursor >= $len || $sql[$cursor] !== '(') {
                $pos = $found + 12;
                continue;
            }

            $end = $this->matchParen($sql, $cursor);

            if ($end === false) {
                break;
            }

            $inside = substr($sql, $cursor + 1, $end - $cursor - 1);
            $table  = $this->bareTableName($name);

            if ($table !== '') {
                $this->columns[$table] = $this->parseColumnNames($inside);
            }

            $pos = $end + 1;
        }
    }

    /** @return list<string> */
    private function parseColumnNames(string $inside): array
    {
        $parts = [];
        $depth = 0;
        $buf   = '';
        $len   = strlen($inside);

        for ($i = 0; $i < $len; $i++) {
            $char = $inside[$i];

            if ($char === "'" || $char === '"') {
                [$text, $next] = $this->readQuoted($inside, $i, $len, $char);
                $buf  .= $inside[$i] . $text . $inside[$i];
                $i     = $next - 1;
                continue;
            }

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
            }

            if ($char === ',' && $depth === 0) {
                $parts[] = trim($buf);
                $buf     = '';
                continue;
            }

            $buf .= $char;
        }

        if (trim($buf) !== '') {
            $parts[] = trim($buf);
        }

        $skip   = ['PRIMARY', 'UNIQUE', 'KEY', 'INDEX', 'CONSTRAINT', 'FULLTEXT', 'SPATIAL', 'FOREIGN', 'CHECK'];
        $names  = [];

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (preg_match('/^`([^`]+)`/', $part, $m)) {
                $names[] = $m[1];
                continue;
            }

            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)/', $part, $m)) {
                if (!in_array(strtoupper($m[1]), $skip, true)) {
                    $names[] = $m[1];
                }
            }
        }

        return $names;
    }

    /** 找到下一个 INSERT INTO，返回表名之后的位置 */
    private function nextInsert(string $sql, int $pos, int $len): int
    {
        $needle = 'INSERT INTO';
        $found  = stripos($sql, $needle, $pos);

        while ($found !== false) {
            // 前面必须是语句边界，避免匹配到字符串里的内容
            $before = $found > 0 ? $sql[$found - 1] : ';';

            if ($before === ';' || $before === "\n" || $before === "\r" || $before === ' ' || $found === 0) {
                return $found + strlen($needle);
            }

            $found = stripos($sql, $needle, $found + 1);
        }

        return -1;
    }

    /** 解析表名 + 列名 + VALUES，返回语句结束位置 */
    private function readInsert(string $sql, int $pos, int $len): int
    {
        // 跳过空白
        while ($pos < $len && ctype_space($sql[$pos])) {
            $pos++;
        }

        // 表名：`name` 或 name（可含库名前缀 db.name）
        $table = '';
        $name  = '';

        if ($pos < $len && $sql[$pos] === '`') {
            $end = strpos($sql, '`', $pos + 1);

            if ($end === false) {
                return $len;
            }

            $name = substr($sql, $pos + 1, $end - $pos - 1);
            $pos  = $end + 1;
        } else {
            $i = $pos;

            while ($i < $len && preg_match('/[A-Za-z0-9_.$]/', $sql[$i])) {
                $i++;
            }

            $name = substr($sql, $pos, $i - $pos);
            $pos  = $i;
        }

        $table = $this->bareTableName($name);

        if ($table === '') {
            return $pos;
        }

        // 可选列名（没有就用 CREATE TABLE 里的列顺序）
        $columns = $this->columns[$table] ?? [];
        $cursor  = $this->skipSpace($sql, $pos, $len);

        if ($cursor < $len && $sql[$cursor] === '(') {
            $end = $this->matchParen($sql, $cursor);

            if ($end === false) {
                return $len;
            }

            $inside  = substr($sql, $cursor + 1, $end - $cursor - 1);
            $columns = array_map(
                static fn (string $item): string => trim(trim($item), '`" '),
                explode(',', $inside)
            );
            $pos = $end + 1;
        }

        // VALUES / VALUE
        $cursor = $this->skipSpace($sql, $pos, $len);

        if (stripos(substr($sql, $cursor, 6), 'VALUES') === 0) {
            $cursor += 6;
        } elseif (stripos(substr($sql, $cursor, 5), 'VALUE') === 0) {
            $cursor += 5;
        } else {
            return $cursor;
        }

        // 逐组解析 (...)
        while (true) {
            $cursor = $this->skipSpace($sql, $cursor, $len);

            if ($cursor >= $len || $sql[$cursor] !== '(') {
                break;
            }

            [$values, $cursor] = $this->readTuple($sql, $cursor, $len);

            if ($values === null) {
                break;
            }

            $row = [];

            if ($columns !== []) {
                foreach ($columns as $index => $column) {
                    $row[$column] = $values[$index] ?? null;
                }
            } else {
                $row = $values;
            }

            $this->tables[$table][] = $row;
            $this->rows++;

            // 跳过 , 或 ;
            $cursor = $this->skipSpace($sql, $cursor, $len);

            if ($cursor < $len && $sql[$cursor] === ',') {
                $cursor++;
                continue;
            }

            if ($cursor < $len && $sql[$cursor] === ';') {
                $cursor++;
            }

            break;
        }

        return $cursor;
    }

    /** 解析一组值，返回 [数组|null, 结束位置] */
    private function readTuple(string $sql, int $pos, int $len): array
    {
        $pos++;   // 跳过 (
        $values = [];

        while ($pos < $len) {
            $pos = $this->skipSpace($sql, $pos, $len);

            if ($pos >= $len) {
                return [null, $pos];
            }

            $char = $sql[$pos];

            if ($char === ')') {
                return [$values, $pos + 1];
            }

            if ($char === ',') {
                $pos++;
                continue;
            }

            if ($char === "'" || $char === '"') {
                [$text, $pos] = $this->readQuoted($sql, $pos, $len, $char);
                $values[] = $text;
                continue;
            }

            // 数字 / NULL / 表达式
            $start = $pos;
            $depth = 0;

            while ($pos < $len) {
                $ch = $sql[$pos];

                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    if ($depth === 0) {
                        break;
                    }

                    $depth--;
                } elseif ($ch === ',' && $depth === 0) {
                    break;
                } elseif ($ch === "'" || $ch === '"') {
                    [, $pos] = $this->readQuoted($sql, $pos, $len, $ch);
                    continue;
                }

                $pos++;
            }

            $raw = trim(substr($sql, $start, $pos - $start));

            if (strcasecmp($raw, 'NULL') === 0) {
                $values[] = null;
            } elseif (is_numeric($raw)) {
                $values[] = str_contains($raw, '.') ? (float) $raw : (int) $raw;
            } else {
                $values[] = $raw;
            }
        }

        return [null, $pos];
    }

    /** 读引号字符串，处理 '' 与 \' 转义 */
    private function readQuoted(string $sql, int $pos, int $len, string $quote): array
    {
        $pos++;
        $out = '';

        while ($pos < $len) {
            $char = $sql[$pos];

            if ($char === '\\' && $pos + 1 < $len) {
                $next = $sql[$pos + 1];
                $map  = ['n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0", 'Z' => "\x1a"];

                $out .= $map[$next] ?? $next;
                $pos += 2;
                continue;
            }

            if ($char === $quote) {
                // '' 视为转义的单引号
                if ($pos + 1 < $len && $sql[$pos + 1] === $quote) {
                    $out .= $quote;
                    $pos += 2;
                    continue;
                }

                return [$out, $pos + 1];
            }

            $out .= $char;
            $pos++;
        }

        return [$out, $pos];
    }

    private function skipSpace(string $sql, int $pos, int $len): int
    {
        while ($pos < $len && ctype_space($sql[$pos])) {
            $pos++;
        }

        return $pos;
    }

    private function matchParen(string $sql, int $pos): int|false
    {
        $len   = strlen($sql);
        $depth = 0;
        $i     = $pos;

        while ($i < $len) {
            $char = $sql[$i];

            if ($char === "'" || $char === '"') {
                [, $i] = $this->readQuoted($sql, $i, $len, $char);
                continue;
            }

            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;

                if ($depth === 0) {
                    return $i;
                }
            }

            $i++;
        }

        return false;
    }

    private function bareTableName(string $name): string
    {
        $name = trim($name, '`" ');

        // db.table → table
        if (str_contains($name, '.')) {
            $parts = explode('.', $name);
            $name  = (string) end($parts);
        }

        return preg_replace('/[^A-Za-z0-9_]/', '', $name) ?: '';
    }
}
