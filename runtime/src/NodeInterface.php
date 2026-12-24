<?php

declare(strict_types=1);

namespace Werft\Graph;

interface NodeInterface
{
    public static function getSchema(): NodeSchema;

    /** @return array<string, string|int|float|bool|object> */
    public function execute(ExecutionContextInterface $context): array;
}
