<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class Query extends OperationTool
{
    protected string $name = 'query';

    protected string $description = 'Inspect the catalog, graph documents, sources, run history or files. Validate graphs without executing them.';

    protected array $operations = [
        Operations\ListNodeTypes::class,
        Operations\DescribeNode::class,
        Operations\GetNodeTemplate::class,
        Operations\ReadNodeSource::class,
        Operations\FindNodeUsages::class,
        Operations\ListWorkflows::class,
        Operations\ReadWorkflow::class,
        Operations\ValidateWorkflow::class,
        Operations\ListCompositions::class,
        Operations\ReadComposition::class,
        Operations\ListRuns::class,
        Operations\InspectRun::class,
        Operations\ListResults::class,
        Operations\ReadResult::class,
    ];
}
