# litesql/ha

A high-performance PHP PDO driver for [SQLite HA](https://github.com/litesql/ha) with built-in replication and failover support.

## Overview

`litesql/ha` is a PHP client that brings enterprise-grade high availability to SQLite databases. It provides a PDO-like interface while offering automatic failover, embedded replicas for read optimization, and replication support through NATS messaging.

## Features

- **High Availability**: Automatic failover and connection recovery for uninterrupted database access
- **Embedded Replicas**: Download and query read-only replicas locally for improved read performance
- **Replication Support**: Real-time synchronization using NATS messaging
- **PDO-like Interface**: Familiar API for PHP developers
- **PHP 8.1+**: Takes advantage of modern PHP features
- **Lightweight**: Minimal overhead with efficient resource usage

## Requirements

- PHP 8.1 or higher
- PDO extension
- PDO SQLite extension
- gRPC PHP extension

## Installation

```bash
composer require litesql/ha
```

## Quick Start

### 1. Start the HA Server

[Download the HA server](https://litesql.github.io/ha/downloads/) compatible with your operating system.

```sh
ha mydatabase.sqlite
```

### 2. Create a DataSource

```php
<?php

use LiteSQL\HA\HADataSource;
use LiteSQL\HA\HADataSourceOptions;

$dataSource = new HADataSource(new HADataSourceOptions(
    url: 'litesql://localhost:8080'
));

$conn = $dataSource->getConnection();
```

### 3. Execute Queries

```php
// Query with prepared statement (recommended)
$stmt = $conn->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([1]);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Simple query
$stmt = $conn->query('SELECT * FROM users');
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $row['name'] . "\n";
}

// Execute statement
$rowsAffected = $conn->exec("UPDATE users SET active = 1 WHERE id = 5");

$conn->close();
```

## Advanced Configuration

### Using Embedded Replicas for Read Optimization

Embedded replicas allow you to download and query read-only copies of your database locally, improving read performance. All write operations are automatically routed to the HA server.

```php
use LiteSQL\HA\HADataSource;
use LiteSQL\HA\HADataSourceOptions;
use LiteSQL\HA\Client\HAClient;
use LiteSQL\HA\Client\HAClientOptions;

$replicaDir = '/path/to/replicas';

// Download replicas from the HA server
$client = new HAClient(new HAClientOptions(
    url: 'http://localhost:8080',
    token: 'your-secret-key',
));
$client->downloadAllReplicas($replicaDir, override: true);
$client->close();

// Configure the DataSource to use embedded replicas
$dataSource = new HADataSource(new HADataSourceOptions(
    url: 'litesql://localhost:8080',
    embeddedReplicasDir: $replicaDir,
    replicationUrl: 'nats://localhost:4222',
    replicationDurable: 'unique_replica_name',
));

$conn = $dataSource->getConnection();

// Read queries automatically use local replicas when up-to-date
$stmt = $conn->query('SELECT * FROM users');
```

**Benefits:**
- Faster read queries by querying local replicas
- Reduced network latency
- Automatic synchronization via NATS
- Write operations still go through the central HA server for consistency

### Connection Options

```php
$dataSource = new HADataSource(new HADataSourceOptions(
    url: 'litesql://localhost:8080',       // HA server URL
    password: 'secret-token',               // Authentication token
    enableSSL: true,                        // Enable SSL/TLS
    timeout: 30,                            // Query timeout in seconds
    loginTimeout: 30,                       // Connection timeout in seconds
    embeddedReplicasDir: '/replicas',       // Local replicas directory
    replicationUrl: 'nats://localhost:4222', // NATS server URL
    replicationStream: 'ha',                // NATS stream name
    replicationDurable: 'my-app',           // Durable consumer name
));
```

### Transactions

```php
$conn = $dataSource->getConnection();

$conn->beginTransaction();
try {
    $stmt = $conn->prepare('INSERT INTO users (name) VALUES (?)');
    $stmt->execute(['Alice']);
    $stmt->execute(['Bob']);
    
    $conn->commit();
} catch (Exception $e) {
    $conn->rollBack();
    throw $e;
}

$conn->close();
```

### Prepared Statements

```php
// Named parameters (using array keys)
$stmt = $conn->prepare('SELECT * FROM users WHERE name = :name AND age > :age');
$stmt->execute(['name' => 'Alice', 'age' => 25]);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Positional parameters
$stmt = $conn->prepare('INSERT INTO users (name, email) VALUES (?, ?)');
$stmt->execute(['Bob', 'bob@example.com']);
echo "Last insert ID: " . $conn->lastInsertId();
```

### Fluent Configuration

```php
$dataSource = new HADataSource();
$dataSource
    ->setUrl('litesql://localhost:8080')
    ->setPassword('secret-token')
    ->setEnableSSL(true)
    ->setTimeout(30)
    ->setEmbeddedReplicasDir('/replicas')
    ->setReplicationUrl('nats://localhost:4222')
    ->setReplicationDurable('my-app');

$conn = $dataSource->getConnection();
```

## API Reference

### HADataSource

| Method | Description |
|--------|-------------|
| `getConnection()` | Get a new connection |
| `downloadReplicas($dir, $override)` | Download all replicas to a directory |
| `setUrl($url)` | Set the server URL |
| `setPassword($password)` | Set authentication token |
| `setEnableSSL($enable)` | Enable/disable SSL |
| `setTimeout($seconds)` | Set query timeout |
| `setEmbeddedReplicasDir($dir)` | Set replicas directory |
| `setReplicationUrl($url)` | Set NATS server URL |
| `setReplicationDurable($name)` | Set durable consumer name |

### HAConnection

| Method | Description |
|--------|-------------|
| `prepare($sql)` | Prepare a statement |
| `query($sql)` | Execute a query |
| `exec($sql)` | Execute a statement |
| `beginTransaction()` | Start a transaction |
| `commit()` | Commit the transaction |
| `rollBack()` | Rollback the transaction |
| `inTransaction()` | Check if in transaction |
| `lastInsertId()` | Get last inserted ID |
| `quote($string)` | Quote a string |
| `setCatalog($catalog)` | Switch database |
| `close()` | Close the connection |

### HAStatement

| Method | Description |
|--------|-------------|
| `bindValue($param, $value)` | Bind a value |
| `bindParam($param, &$var)` | Bind a variable |
| `execute($params)` | Execute the statement |
| `fetch($mode)` | Fetch the next row |
| `fetchAll($mode)` | Fetch all rows |
| `fetchColumn($col)` | Fetch a single column |
| `rowCount()` | Get affected row count |
| `columnCount()` | Get column count |
| `setFetchMode($mode)` | Set fetch mode |
| `closeCursor()` | Close the cursor |

## Development

### Setup

```bash
# Clone the repository
git clone https://github.com/litesql/php-ha.git
cd php-ha

# Install dependencies
composer install

# Run tests
composer test

# Run static analysis
composer analyse

# Fix code style
composer cs-fix
```

### Generate gRPC Stubs

```bash
# Install grpc_php_plugin
pecl install grpc

# Generate stubs
protoc --php_out=./src/Generated \
       --grpc_out=./src/Generated \
       --plugin=protoc-gen-grpc=$(which grpc_php_plugin) \
       ./proto/sql.proto
```

## Troubleshooting

### Connection Issues

If you're unable to connect to the HA server:
- Verify the HA server is running on the specified host and port
- Check network connectivity and firewall rules
- Ensure the URL format is correct: `litesql://hostname:port`

### Replica Synchronization

If replicas are not syncing:
- Verify the NATS server is running at the configured `replicationUrl`
- Check that the `replicationDurable` name is unique across your application instances
- Ensure the HA server has appropriate permissions to write to the replica directory

### gRPC Extension

Make sure the gRPC PHP extension is installed:
```bash
pecl install grpc
echo "extension=grpc.so" >> php.ini
```

## License

This project is licensed under the Apache v2 License - see the [LICENSE](LICENSE) file for details.
