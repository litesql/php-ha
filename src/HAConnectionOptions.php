<?php

declare(strict_types=1);

namespace LiteSQL\HA;

/**
 * Options for HAConnection configuration.
 */
class HAConnectionOptions
{
    public function __construct(
        public readonly string $url,
        public readonly ?string $token = null,
        public readonly bool $enableSSL = false,
        public readonly int $timeout = 30,
        public readonly ?string $embeddedReplicasDir = null,
        public readonly ?string $replicationUrl = null,
        public readonly ?string $replicationStream = null,
        public readonly ?string $replicationDurable = null,
    ) {}
}
