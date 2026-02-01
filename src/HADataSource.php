<?php

declare(strict_types=1);

namespace LiteSQL\HA;

use LiteSQL\HA\Client\HAClient;
use LiteSQL\HA\Client\HAClientOptions;

/**
 * Data source for managing HA database connections.
 */
class HADataSource
{
    private string $url = '';
    private string $password = '';
    private bool $enableSSL = false;
    private int $timeout = 30;
    private int $loginTimeout = 30;
    private ?string $embeddedReplicasDir = null;
    private ?string $replicationUrl = null;
    private ?string $replicationStream = null;
    private ?string $replicationDurable = null;

    public function __construct(?HADataSourceOptions $options = null)
    {
        if ($options !== null) {
            $this->url = $options->url;
            $this->password = $options->password ?? '';
            $this->enableSSL = $options->enableSSL;
            $this->timeout = $options->timeout;
            $this->loginTimeout = $options->loginTimeout;
            $this->embeddedReplicasDir = $options->embeddedReplicasDir;
            $this->replicationUrl = $options->replicationUrl;
            $this->replicationStream = $options->replicationStream;
            $this->replicationDurable = $options->replicationDurable;
        }
    }

    /**
     * Get a connection from the data source.
     */
    public function getConnection(): HAConnection
    {
        // Initialize embedded replicas if configured
        if (
            $this->embeddedReplicasDir !== null &&
            $this->replicationUrl !== null &&
            $this->replicationDurable !== null
        ) {
            $manager = EmbeddedReplicasManager::getInstance();
            $manager->load(new ReplicaOptions(
                directory: $this->embeddedReplicasDir,
                natsUrl: $this->replicationUrl,
                stream: $this->replicationStream ?? 'ha',
                durable: $this->replicationDurable,
            ));
        }

        return new HAConnection(new HAConnectionOptions(
            url: $this->url,
            token: $this->password,
            enableSSL: $this->enableSSL,
            timeout: $this->timeout,
            embeddedReplicasDir: $this->embeddedReplicasDir,
            replicationUrl: $this->replicationUrl,
            replicationStream: $this->replicationStream,
            replicationDurable: $this->replicationDurable,
        ));
    }

    /**
     * Download all replicas from the HA server.
     */
    public function downloadReplicas(string $directory, bool $override = false): void
    {
        $client = new HAClient(new HAClientOptions(
            url: $this->url,
            token: $this->password,
            enableSSL: $this->enableSSL,
            timeout: $this->timeout,
        ));

        try {
            $client->downloadAllReplicas($directory, $override);
        } finally {
            $client->close();
        }
    }

    // Getters and setters

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): self
    {
        $this->url = $url;
        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;
        return $this;
    }

    public function isEnableSSL(): bool
    {
        return $this->enableSSL;
    }

    public function setEnableSSL(bool $enableSSL): self
    {
        $this->enableSSL = $enableSSL;
        return $this;
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }

    public function setTimeout(int $timeout): self
    {
        $this->timeout = $timeout;
        return $this;
    }

    public function getLoginTimeout(): int
    {
        return $this->loginTimeout;
    }

    public function setLoginTimeout(int $loginTimeout): self
    {
        $this->loginTimeout = $loginTimeout;
        return $this;
    }

    public function getEmbeddedReplicasDir(): ?string
    {
        return $this->embeddedReplicasDir;
    }

    public function setEmbeddedReplicasDir(string $dir): self
    {
        $this->embeddedReplicasDir = $dir;
        return $this;
    }

    public function getReplicationUrl(): ?string
    {
        return $this->replicationUrl;
    }

    public function setReplicationUrl(string $url): self
    {
        $this->replicationUrl = $url;
        return $this;
    }

    public function getReplicationStream(): ?string
    {
        return $this->replicationStream;
    }

    public function setReplicationStream(string $stream): self
    {
        $this->replicationStream = $stream;
        return $this;
    }

    public function getReplicationDurable(): ?string
    {
        return $this->replicationDurable;
    }

    public function setReplicationDurable(string $durable): self
    {
        $this->replicationDurable = $durable;
        return $this;
    }
}
