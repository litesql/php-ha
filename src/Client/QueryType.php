<?php

declare(strict_types=1);

namespace LiteSQL\HA\Client;

/**
 * Query type enumeration.
 */
class QueryType
{
    public const UNSPECIFIED = 0;
    public const EXEC_QUERY = 1;
    public const EXEC_UPDATE = 2;
}
