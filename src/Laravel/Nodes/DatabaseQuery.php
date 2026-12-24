<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Services\Profiles;
use Maduser\Aldente\Laravel\Services\SqliteQuery;
use Maduser\Aldente\UI;

final readonly class DatabaseQuery implements G\NodeInterface
{
    public function __construct(private SqliteQuery $database) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'database_query', name: 'Database Query', category: 'Data',
            controls: [
                Profiles::Databases->dropdown('connection'),
                new UI\TextInput('sql', "SELECT 'AlDente' AS name", 'SQL', maxLength: UI\TextInput::MAX_LENGTH),
                new UI\TextInput('bindings', '[]', 'Bindings (JSON)', connectable: true, maxLength: UI\TextInput::MAX_LENGTH),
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
