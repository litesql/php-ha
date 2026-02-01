<?php

declare(strict_types=1);

namespace LiteSQL\HA\Client;

/**
 * Result of a query execution.
 */
class ExecutionResult
{
    /**
     * @param string[] $columns Column names
     * @param array<int, array<int, mixed>> $rows Row data
     * @param int $rowsAffected Number of rows affected (for INSERT/UPDATE/DELETE)
     */
    public function __construct(
        public readonly array $columns = [],
        public readonly array $rows = [],
        public readonly int $rowsAffected = 0,
    ) {}

    /**
     * Get the number of columns.
     */
    public function columnCount(): int
    {
        return count($this->columns);
    }

    /**
     * Get the number of rows.
     */
    public function rowCount(): int
    {
        return count($this->rows);
    }

    /**
     * Fetch all rows as associative arrays.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchAllAssoc(): array
    {
        $result = [];
        foreach ($this->rows as $row) {
            $assoc = [];
            foreach ($this->columns as $i => $column) {
                $assoc[$column] = $row[$i] ?? null;
            }
            $result[] = $assoc;
        }
        return $result;
    }

    /**
     * Fetch a single row as associative array.
     *
     * @return array<string, mixed>|null
     */
    public function fetchAssoc(): ?array
    {
        if (empty($this->rows)) {
            return null;
        }
        $row = $this->rows[0];
        $assoc = [];
        foreach ($this->columns as $i => $column) {
            $assoc[$column] = $row[$i] ?? null;
        }
        return $assoc;
    }
}
