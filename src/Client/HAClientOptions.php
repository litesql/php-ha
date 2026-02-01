<?php

declare(strict_types=1);

namespace LiteSQL\HA\Client;

/**
 * Options for HAClient configuration.
 */
class HAClientOptions
{
    public function __construct(
        public readonly string $url,
        public readonly ?string $token = null,
        public readonly bool $enableSSL = false,
        public readonly int $timeout = 30,
    ) {}
}
