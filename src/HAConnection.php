<?php

declare(strict_types=1);

namespace LiteSQL\HA;

use LiteSQL\HA\Client\ExecutionResult;
use LiteSQL\HA\Client\HAClient;
use LiteSQL\HA\Client\HAClientOptions;
use PDO;
use RuntimeException;

/**
 * PDO-like connection to the HA database.
 */
class HAConnection
{
    private HAClient $client;
    private ?PDO $embeddedReplica = null;
    private ?EmbeddedReplicasManager $replicasManager = null;
    private bool $closed = false;
    private bool $autoCommit = true;
    private bool $readOnly = false;
    private int $fetchMode = PDO::FETCH_BOTH;

    public function __construct(HAConnectionOptions $options)
    {
        $clientOptions = new HAClientOptions(
            url: $options->url,
            token: $options->token,
            enableSSL: $options->enableSSL,
            timeout: $options->timeout,
        );

        $this->client = new HAClient($clientOptions);

        if ($options->embeddedReplicasDir !== null && $options->replicationUrl !== null) {
            $this->replicasManager = EmbeddedReplicasManager::getInstance();
            $this->embeddedReplica = $this->replicasManager->createConnection(
                $this->client->getReplicationId()
            );
        }
    }

    /**
     * Prepare a statement for execution.
     */
    public function prepare(string $sql): HAStatement
    {
        return new HAStatement($this, $sql);
    }

    /**
     * Execute a query and return a statement.
     */
    public function query(string $sql): HAStatement
    {
        $stmt = new HAStatement($this, $sql);
        $stmt->execute();
        return $stmt;
    }

    /**
     * Execute a statement and return the number of affected rows.
     */
    public function exec(string $sql): int
    {
        $result = $this->executeRaw($sql, []);
        return $result->rowsAffected;
    }

    /**
     * Execute raw SQL with parameters.
     *
     * @param array<string|int, mixed> $parameters
     * @internal Used by HAStatement
     */
    public function executeRaw(string $sql, array $parameters): ExecutionResult
    {
        // Use embedded replica for read queries if available and up-to-date
        if (
            $this->embeddedReplica !== null &&
            $this->replicasManager !== null &&
            $this->isSelectQuery($sql) &&
            $this->replicasManager->isReplicaUpdated(
                $this->client->getReplicationId(),
                $this->client->getTxseq()
            )
        ) {
            return $this->executeOnReplica($sql, $parameters);
        }

        return $this->client->execute($sql, $parameters);
    }

    private function executeOnReplica(string $sql, array $parameters): ExecutionResult
    {
        if ($this->embeddedReplica === null) {
            throw new RuntimeException('No embedded replica available');
        }

        $stmt = $this->embeddedReplica->prepare($sql);
        $stmt->execute($parameters);

        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        $columnCount = $stmt->columnCount();
        $columns = [];

        for ($i = 0; $i < $columnCount; $i++) {
            $meta = $stmt->getColumnMeta($i);
            $columns[] = $meta['name'] ?? "column_{$i}";
        }

        return new ExecutionResult($columns, $rows);
    }

    private function isSelectQuery(string $sql): bool
    {
        $trimmed = strtoupper(trim($sql));
        return str_starts_with($trimmed, 'SELECT') ||
               str_starts_with($trimmed, 'PRAGMA') ||
               str_starts_with($trimmed, 'EXPLAIN') ||
               str_starts_with($trimmed, 'WITH');
    }

    /**
     * Begin a transaction.
     */
    public function beginTransaction(): bool
    {
        $this->client->executeUpdate('BEGIN');
        $this->autoCommit = false;
        return true;
    }

    /**
     * Commit the current transaction.
     */
    public function commit(): bool
    {
        $this->client->executeUpdate('COMMIT');
        $this->autoCommit = true;
        return true;
    }

    /**
     * Rollback the current transaction.
     */
    public function rollBack(): bool
    {
        $this->client->executeUpdate('ROLLBACK');
        $this->autoCommit = true;
        return true;
    }

    /**
     * Check if inside a transaction.
     */
    public function inTransaction(): bool
    {
        return !$this->autoCommit;
    }

    /**
     * Get the last inserted ID.
     */
    public function lastInsertId(?string $name = null): string
    {
        $result = $this->client->executeQuery('SELECT last_insert_rowid()');
        if (!empty($result->rows)) {
            return (string) $result->rows[0][0];
        }
        return '0';
    }

    /**
     * Set an attribute.
     */
    public function setAttribute(int $attribute, mixed $value): bool
    {
        if ($attribute === PDO::ATTR_DEFAULT_FETCH_MODE) {
            $this->fetchMode = (int) $value;
            return true;
        }
        return false;
    }

    /**
     * Get an attribute.
     */
    public function getAttribute(int $attribute): mixed
    {
        return match ($attribute) {
            PDO::ATTR_DEFAULT_FETCH_MODE => $this->fetchMode,
            PDO::ATTR_DRIVER_NAME => 'litesql-ha',
            default => null,
        };
    }

    /**
     * Quote a string for use in a query.
     */
    public function quote(string $string, int $type = PDO::PARAM_STR): string
    {
        return "'" . str_replace("'", "''", $string) . "'";
    }

    /**
     * Get the current catalog (database name).
     */
    public function getCatalog(): string
    {
        return $this->client->getReplicationId();
    }

    /**
     * Set the current catalog (database name).
     */
    public function setCatalog(string $catalog): void
    {
        if ($catalog === '') {
            throw new RuntimeException('Catalog cannot be empty');
        }

        $this->client->setReplicationId($catalog);

        if ($this->replicasManager !== null) {
            $this->embeddedReplica = $this->replicasManager->createConnection($catalog);
        }
    }

    /**
     * Get the underlying HAClient.
     */
    public function getClient(): HAClient
    {
        return $this->client;
    }

    /**
     * Check if the connection is closed.
     */
    public function isClosed(): bool
    {
        return $this->closed;
    }

    /**
     * Close the connection.
     */
    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->client->close();
        $this->embeddedReplica = null;
        $this->closed = true;
    }
}
