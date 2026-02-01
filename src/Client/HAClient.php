<?php

declare(strict_types=1);

namespace LiteSQL\HA\Client;

use Grpc\ChannelCredentials;
use InvalidArgumentException;
use RuntimeException;

/**
 * gRPC client for communicating with the SQLite HA server.
 */
class HAClient
{
    private string $replicationId;
    private int $timeout;
    private string $token;
    private bool $enableSSL;
    private int $txseq = 0;
    private mixed $channel;
    private string $host;
    private int $port;

    public function __construct(HAClientOptions $options)
    {
        $url = str_replace('litesql://', 'http://', $options->url);
        $parsed = parse_url($url);

        $this->replicationId = ltrim($parsed['path'] ?? '', '/');
        $this->timeout = $options->timeout;
        $this->token = $options->token ?? '';
        $this->enableSSL = $options->enableSSL;
        $this->host = $parsed['host'] ?? 'localhost';
        $this->port = $parsed['port'] ?? 8080;

        $this->initChannel();
    }

    private function initChannel(): void
    {
        $address = sprintf('%s:%d', $this->host, $this->port);

        $opts = [];
        if (!$this->enableSSL) {
            $opts['credentials'] = ChannelCredentials::createInsecure();
        } else {
            $opts['credentials'] = ChannelCredentials::createSsl();
        }

        $this->channel = new \Grpc\Channel($address, $opts);
    }

    private function getMetadata(): array
    {
        $metadata = [];
        if ($this->token !== '') {
            $metadata['authorization'] = ['Bearer ' . $this->token];
        }
        return $metadata;
    }

    /**
     * Execute a SELECT query and return results.
     *
     * @param string $sql The SQL query to execute
     * @param array<string|int, mixed> $parameters Optional parameters
     * @return ExecutionResult
     */
    public function executeQuery(string $sql, array $parameters = []): ExecutionResult
    {
        $response = $this->send($sql, $parameters, QueryType::EXEC_QUERY);

        if ($response['error'] !== '') {
            throw new RuntimeException($response['error']);
        }

        return new ExecutionResult(
            $response['columns'] ?? [],
            $response['rows'] ?? []
        );
    }

    /**
     * Execute an INSERT/UPDATE/DELETE statement.
     *
     * @param string $sql The SQL statement to execute
     * @param array<string|int, mixed> $parameters Optional parameters
     * @return int Number of rows affected
     */
    public function executeUpdate(string $sql, array $parameters = []): int
    {
        $response = $this->send($sql, $parameters, QueryType::EXEC_UPDATE);

        if ($response['error'] !== '') {
            throw new RuntimeException($response['error']);
        }

        return $response['rows_affected'];
    }

    /**
     * Execute any SQL statement.
     *
     * @param string $sql The SQL statement to execute
     * @param array<string|int, mixed> $parameters Optional parameters
     * @return ExecutionResult
     */
    public function execute(string $sql, array $parameters = []): ExecutionResult
    {
        $response = $this->send($sql, $parameters, QueryType::UNSPECIFIED);

        if ($response['error'] !== '') {
            throw new RuntimeException($response['error']);
        }

        return new ExecutionResult(
            $response['columns'] ?? [],
            $response['rows'] ?? [],
            $response['rows_affected']
        );
    }

    private function send(string $sql, array $parameters, int $queryType): array
    {
        $params = [];
        $ordinal = 1;
        foreach ($parameters as $key => $value) {
            $params[] = [
                'name' => is_string($key) ? $key : null,
                'ordinal' => is_int($key) ? $key : $ordinal,
                'value' => Converter::toAny($value),
            ];
            $ordinal++;
        }

        $request = [
            'replication_id' => $this->replicationId,
            'sql' => $sql,
            'type' => $queryType,
            'params' => $params,
        ];

        // Simplified gRPC call - in production, use generated stubs
        $response = $this->makeGrpcCall('/sql.v1.DatabaseService/Query', $request);

        if (isset($response['txseq']) && $response['txseq'] > 0) {
            $this->txseq = $response['txseq'];
        }

        // Parse result set
        $columns = [];
        $rows = [];
        if (isset($response['result_set'])) {
            $columns = $response['result_set']['columns'] ?? [];
            foreach ($response['result_set']['rows'] ?? [] as $row) {
                $rowData = [];
                foreach ($row['values'] ?? [] as $value) {
                    $rowData[] = Converter::fromAny($value);
                }
                $rows[] = $rowData;
            }
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'rows_affected' => $response['rows_affected'] ?? 0,
            'txseq' => $response['txseq'] ?? 0,
            'error' => $response['error'] ?? '',
        ];
    }

    /**
     * Download a replica database file.
     */
    public function downloadReplica(string $directory, string $replicationId, bool $override = false): void
    {
        $filePath = $directory . DIRECTORY_SEPARATOR . $replicationId;
        if (!$override && file_exists($filePath)) {
            return;
        }

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $request = ['replication_id' => $replicationId];
        $chunks = $this->makeStreamingGrpcCall('/sql.v1.DatabaseService/Download', $request);

        $handle = fopen($filePath, 'wb');
        foreach ($chunks as $chunk) {
            fwrite($handle, $chunk['data']);
        }
        fclose($handle);
    }

    /**
     * Download all replica database files.
     */
    public function downloadAllReplicas(string $directory, bool $override = false): void
    {
        $ids = $this->getReplicationIds();
        foreach ($ids as $id) {
            $this->downloadReplica($directory, $id, $override);
        }
    }

    /**
     * Get all available replication IDs.
     *
     * @return string[]
     */
    public function getReplicationIds(): array
    {
        $response = $this->makeGrpcCall('/sql.v1.DatabaseService/ReplicationIDs', []);
        return $response['replication_id'] ?? [];
    }

    public function getReplicationId(): string
    {
        return $this->replicationId;
    }

    public function setReplicationId(string $replicationId): void
    {
        $this->replicationId = $replicationId;
    }

    public function getTxseq(): int
    {
        return $this->txseq;
    }

    public function close(): void
    {
        if ($this->channel !== null) {
            $this->channel->close();
        }
    }

    /**
     * Make a gRPC call (simplified implementation).
     * In production, use generated gRPC stubs.
     */
    private function makeGrpcCall(string $method, array $request): array
    {
        // This is a placeholder for the actual gRPC implementation
        // In production, you would use generated gRPC stubs from protoc
        throw new RuntimeException(
            'gRPC stubs not generated. Run: ' .
            'protoc --php_out=./src/Generated --grpc_out=./src/Generated ' .
            '--plugin=protoc-gen-grpc=$(which grpc_php_plugin) ./proto/sql.proto'
        );
    }

    /**
     * Make a streaming gRPC call (simplified implementation).
     */
    private function makeStreamingGrpcCall(string $method, array $request): iterable
    {
        throw new RuntimeException('gRPC stubs not generated.');
    }
}
