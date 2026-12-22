<?php

declare(strict_types=1);

namespace Werft\Graph;

interface NodeInterface
{
    public static function getSchema(): NodeSchemaInterface;
}
