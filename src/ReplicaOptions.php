<?php

declare(strict_types=1);

namespace LiteSQL\HA;

/**
 * Options for replica configuration.
 */
class ReplicaOptions
{
    public function __construct(
        public readonly string $directory,
        public readonly string $natsUrl,
        public readonly string $stream,
        public readonly string $durable,
    ) {}
}
