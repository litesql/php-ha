<?php

declare(strict_types=1);

namespace LiteSQL\HA;

use PDO;

/**
 * A connection to a local replica.
 */
class ReplicaConnection
{
    public function __construct(
        public readonly string $dsn,
        public readonly PDO $pdo,
        public int $txseq = 0,
    ) {}
}
