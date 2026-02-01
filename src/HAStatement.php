<?php

declare(strict_types=1);

namespace LiteSQL\HA;

use LiteSQL\HA\Client\ExecutionResult;
use PDO;
use PDOStatement;

/**
 * PDO-like statement for HA database.
 */
class HAStatement
{
    /** @var array<string|int, mixed> */
    private array $parameters = [];
    private ?ExecutionResult $result = null;
    private int $fetchMode = PDO::FETCH_BOTH;
    private int $cursor = 0;

    public function __construct(
        private readonly HAConnection $connection,
        private readonly string $sql,
    ) {}

    /**
     * Bind a value to a parameter.
     */
    public function bindValue(string|int $parameter, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$parameter] = $value;
        return true;
    }

    /**
     * Bind a variable to a parameter.
     */
    public function bindParam(string|int $parameter, mixed &$variable, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[$parameter] = &$variable;
        return true;
    }

    /**
     * Execute the prepared statement.
     *
     * @param array<string|int, mixed>|null $params
     */
    public function execute(?array $params = null): bool
    {
        $parameters = $params ?? $this->parameters;
        $this->result = $this->connection->executeRaw($this->sql, $parameters);
        $this->cursor = 0;
        return true;
    }

    /**
     * Fetch the next row from the result set.
     *
     * @return array<string|int, mixed>|false
     */
    public function fetch(int $mode = PDO::FETCH_DEFAULT): array|false
    {
        if ($this->result === null || $this->cursor >= count($this->result->rows)) {
            return false;
        }

        $row = $this->result->rows[$this->cursor];
        $this->cursor++;

        $fetchMode = $mode === PDO::FETCH_DEFAULT ? $this->fetchMode : $mode;

        return match ($fetchMode) {
            PDO::FETCH_ASSOC => $this->toAssoc($row),
            PDO::FETCH_NUM => $row,
            PDO::FETCH_BOTH => $this->toBoth($row),
            default => $row,
        };
    }

    /**
     * Fetch all rows from the result set.
     *
     * @return array<int, array<string|int, mixed>>
     */
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT): array
    {
        if ($this->result === null) {
            return [];
        }

        $fetchMode = $mode === PDO::FETCH_DEFAULT ? $this->fetchMode : $mode;
        $rows = [];

        foreach ($this->result->rows as $row) {
            $rows[] = match ($fetchMode) {
                PDO::FETCH_ASSOC => $this->toAssoc($row),
                PDO::FETCH_NUM => $row,
                PDO::FETCH_BOTH => $this->toBoth($row),
                default => $row,
            };
        }

        return $rows;
    }

    /**
     * Fetch a single column from the next row.
     */
    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->fetch(PDO::FETCH_NUM);
        if ($row === false) {
            return false;
        }
        return $row[$column] ?? false;
    }

    /**
     * Get the number of rows affected by the last statement.
     */
    public function rowCount(): int
    {
        return $this->result?->rowsAffected ?? 0;
    }

    /**
     * Get the number of columns in the result set.
     */
    public function columnCount(): int
    {
        return $this->result?->columnCount() ?? 0;
    }

    /**
     * Set the fetch mode.
     */
    public function setFetchMode(int $mode): bool
    {
        $this->fetchMode = $mode;
        return true;
    }

    /**
     * Close the statement.
     */
    public function closeCursor(): bool
    {
        $this->result = null;
        $this->cursor = 0;
        return true;
    }

    /**
     * @param array<int, mixed> $row
     * @return array<string, mixed>
     */
    private function toAssoc(array $row): array
    {
        $assoc = [];
        $columns = $this->result?->columns ?? [];
        foreach ($columns as $i => $column) {
            $assoc[$column] = $row[$i] ?? null;
        }
        return $assoc;
    }

    /**
     * @param array<int, mixed> $row
     * @return array<string|int, mixed>
     */
    private function toBoth(array $row): array
    {
        $both = $row;
        $columns = $this->result?->columns ?? [];
        foreach ($columns as $i => $column) {
            $both[$column] = $row[$i] ?? null;
        }
        return $both;
    }
}
