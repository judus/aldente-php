<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Werft\Graph as G;
use Werft\Laravel\Services\Profiles;
use Werft\Laravel\Services\SqliteQuery;

final readonly class DatabaseQuery implements G\NodeInterface
{
    public function __construct(private SqliteQuery $database) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'database_query', name: 'Database Query', category: 'Data',
            controls: [
                Profiles::Databases->dropdown('connection'),
                new G\UI\TextInput('sql', "SELECT 'Werft' AS name", 'SQL', maxLength: G\UI\TextInput::MAX_LENGTH),
                new G\UI\TextInput('bindings', '[]', 'Bindings (JSON)', connectable: true, maxLength: G\UI\TextInput::MAX_LENGTH),
            ],
            outputs: [G\JsonDocument::output('rows'), new G\Output('count', 'int', 'Row count'), new G\Output('changes', 'int', 'Rows changed')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return $this->database->execute(
            $context->getString('connection'),
            $context->getString('sql'),
            $context->getString('bindings'),
        );
    }
}
