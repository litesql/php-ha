<?php

declare(strict_types=1);

namespace LiteSQL\HA;

use PDO;
use RuntimeException;

/**
 * Manager for embedded SQLite replicas with NATS synchronization.
 */
class EmbeddedReplicasManager
{
    private static ?self $instance = null;

    /** @var array<string, ReplicaConnection> */
    private array $replicas = [];

    private mixed $natsConnection = null;

    private bool $running = false;

    private function __construct() {}

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Load replicas from a directory and connect to NATS for replication.
     */
    public function load(ReplicaOptions $options): void
    {
        $directory = $options->directory;
        $natsUrl = $options->natsUrl;
        $stream = $options->stream;
        $durable = $options->durable;

        if (!is_dir($directory)) {
            throw new RuntimeException("Invalid directory: {$directory}");
        }

        // Connect to NATS (requires basis-company/nats package)
        // $this->natsConnection = new \Basis\Nats\Client(...);

        $files = scandir($directory);
        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $filePath = $directory . DIRECTORY_SEPARATOR . $file;

            if (!is_file($filePath) || isset($this->replicas[$file])) {
                continue;
            }

            if (!$this->isSqliteFile($filePath)) {
                continue;
            }

            try {
                $dsn = 'sqlite:' . $filePath;
                $pdo = new PDO($dsn);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->exec('PRAGMA journal_mode = WAL');
                $pdo->exec('PRAGMA temp_store = MEMORY');
                $pdo->exec('PRAGMA busy_timeout = 5000');

                $txseq = 0;
                try {
                    $stmt = $pdo->query('SELECT received_seq FROM ha_stats ORDER BY updated_at DESC LIMIT 1');
                    if ($stmt !== false) {
                        $row = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($row) {
                            $txseq = (int) $row['received_seq'];
                        }
                    }
                } catch (\PDOException $e) {
                    // ha_stats table might not exist yet
                }

                $this->replicas[$file] = new ReplicaConnection($dsn, $pdo, $txseq);

            } catch (\Exception $e) {
                error_log("Failed to load replica {$file}: " . $e->getMessage());
            }
        }

        $this->running = true;
    }

    /**
     * Get a replica connection by database name.
     */
    public function getReplica(string $dbName): ?ReplicaConnection
    {
        if (count($this->replicas) === 1 && ($dbName === '' || $dbName === null)) {
            return reset($this->replicas) ?: null;
        }
        return $this->replicas[$dbName] ?? null;
    }

    /**
     * Create a new read-only PDO connection to a replica.
     */
    public function createConnection(string $dbName): ?PDO
    {
        $replica = $this->getReplica($dbName);
        if ($replica === null) {
            return null;
        }

        // Create a new read-only connection
        $dsn = str_replace('sqlite:', 'sqlite:', $replica->dsn);
        $pdo = new PDO($dsn);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA query_only = ON');
        return $pdo;
    }

    /**
     * Check if a replica is up to date with the given txseq.
     */
    public function isReplicaUpdated(string $dbName, int $txseq): bool
    {
        $replica = $this->getReplica($dbName);
        if ($replica === null) {
            return false;
        }
        return $replica->txseq >= $txseq;
    }

    private function isSqliteFile(string $filePath): bool
    {
        if (filesize($filePath) < 100) {
            return false;
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            return false;
        }

        $header = fread($handle, 16);
        fclose($handle);

        return str_starts_with($header, 'SQLite format 3');
    }

    /**
     * Close all replica connections.
     */
    public function close(): void
    {
        $this->running = false;
        $this->replicas = [];
        $this->natsConnection = null;
    }
}
