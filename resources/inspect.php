<?php

declare(strict_types=1);
use Werft\Graph\Catalog\Operation;

// Run trusted schema code in a fresh class table, without constructing the node.
require $argv[1];
try {
    require $argv[2];
    $op = Operation::describe($argv[3]);
    echo json_encode(['type' => $op->schema->type, 'spec' => $op->schema->spec()], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage());
    exit(1);
}
