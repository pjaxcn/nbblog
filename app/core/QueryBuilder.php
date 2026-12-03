<?php
declare(strict_types=1);

namespace Nb\Core;

/**
 * 轻量查询构造器（自动加表前缀、标识符校验、值绑定）
 */
final class QueryBuilder
{
    private string $table;
    private array $columns = ['*'];
    private array $wheres = [];
    private array $bindings = [];
    private array $orders = [];
    private ?int $limit = null;
    private ?int $offset = null;

    public function __construct(string $table)
    {
        $this->table = DB::tableName($table);
    }

    public function select(string ...$columns): self
    {
        $this->columns = $columns ?: ['*'];

        return $this;
    }

    public function where(string $column, mixed $operator = null, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value    = $operator;
            $operator = '=';
        }

        $operator = strtoupper((string) $operator);

        if (!in_array($operator, ['=', '!=', '<>', '>', '<', '>=', '<=', 'LIKE', 'NOT LIKE'], true)) {
            throw new \InvalidArgumentException('不支持的比较符：' . $operator);
        }

        $this->wheres[]   = self::wrap($column) . ' ' . $operator . ' ?';
        $this->bindings[] = $value;

        return $this;
    }

    public function whereIn(string $column, array $values): self
    {
        if ($values === []) {
            $this->wheres[] = '1 = 0';
            return $this;
        }

        $holders = implode(', ', array_fill(0, count($values), '?'));
        $this->wheres[] = self::wrap($column) . ' IN (' . $holders . ')';

        foreach ($values as $value) {
            $this->bindings[] = $value;
        }

        return $this;
    }

    public function whereRaw(string $condition, array $bindings = []): self
    {
        $this->wheres[] = '(' . $condition . ')';

        foreach ($bindings as $binding) {
            $this->bindings[] = $binding;
        }

        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orders[] = self::wrap($column) . ' ' . $direction;

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = max(0, $limit);

        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = max(0, $offset);

        return $this;
    }

    public function get(): array
    {
        $sql = 'SELECT ' . implode(', ', array_map([self::class, 'wrapColumn'], $this->columns))
            . ' FROM ' . self::wrap($this->table)
            . $this->whereSql()
            . ($this->orders ? ' ORDER BY ' . implode(', ', $this->orders) : '')
            . ($this->limit !== null ? ' LIMIT ' . $this->limit : '')
            . ($this->offset !== null ? ' OFFSET ' . $this->offset : '');

        $stmt = DB::pdo()->prepare($sql);
        $stmt->execute($this->bindings);

        return $stmt->fetchAll();
    }

    public function first(): ?array
    {
        $rows = $this->limit(1)->get();

        return $rows[0] ?? null;
    }

    public function value(string $column): mixed
    {
        $row = $this->select($column)->first();

        return $row ? reset($row) : null;
    }

    public function count(): int
    {
        $sql = 'SELECT COUNT(*) AS c FROM ' . self::wrap($this->table) . $this->whereSql();

        $stmt = DB::pdo()->prepare($sql);
        $stmt->execute($this->bindings);

        return (int) $stmt->fetchColumn();
    }

    public function exists(): bool
    {
        return $this->count() > 0;
    }

    public function insert(array $data): int
    {
        $columns = array_keys($data);
        $sql = 'INSERT INTO ' . self::wrap($this->table)
            . ' (' . implode(', ', array_map([self::class, 'wrap'], $columns)) . ')'
            . ' VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';

        $stmt = DB::pdo()->prepare($sql);
        $stmt->execute(array_values($data));

        return (int) DB::pdo()->lastInsertId();
    }

    public function update(array $data): int
    {
        $sets = [];
        foreach (array_keys($data) as $column) {
            $sets[] = self::wrap($column) . ' = ?';
        }

        $sql = 'UPDATE ' . self::wrap($this->table) . ' SET ' . implode(', ', $sets) . $this->whereSql();

        $stmt = DB::pdo()->prepare($sql);
        $stmt->execute([...array_values($data), ...$this->bindings]);

        return $stmt->rowCount();
    }

    public function delete(): int
    {
        $sql = 'DELETE FROM ' . self::wrap($this->table) . $this->whereSql();

        $stmt = DB::pdo()->prepare($sql);
        $stmt->execute($this->bindings);

        return $stmt->rowCount();
    }

    public function toSql(): string
    {
        return 'SELECT ' . implode(', ', $this->columns) . ' FROM ' . $this->table . $this->whereSql();
    }

    private function whereSql(): string
    {
        return $this->wheres ? ' WHERE ' . implode(' AND ', $this->wheres) : '';
    }

    private static function wrapColumn(string $column): string
    {
        return trim($column) === '*' ? '*' : self::wrap($column);
    }

    private static function wrap(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z0-9_.]+$/', $identifier)) {
            throw new \InvalidArgumentException('非法标识符：' . $identifier);
        }

        return '`' . str_replace('.', '`.`', $identifier) . '`';
    }
}
