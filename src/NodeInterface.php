<?php

declare(strict_types=1);

namespace Werft\Graph;

/**
 * Provide public execute() returning NodeResultInterface with the native parameters
 * declared by getSchema(). Operation checks the per-node signature at registration.
 */
interface NodeInterface
{
    public static function getSchema(): NodeSchemaInterface;
}
