<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class Query extends ToolGroup
{
    protected string $name = 'query';

    protected string $description = 'Inspect the catalog, graph documents, sources, run history or files. Validate graphs without executing them.';

    protected array $tools = [
        Tools\ListNodeTypes::class,
        Tools\DescribeNode::class,
        Tools\GetNodeTemplate::class,
        Tools\ReadNodeSource::class,
        Tools\FindNodeUsages::class,
        Tools\ListWorkflows::class,
        Tools\ReadWorkflow::class,
        Tools\ValidateWorkflow::class,
        Tools\ListCompositions::class,
        Tools\ReadComposition::class,
        Tools\ListRuns::class,
        Tools\InspectRun::class,
        Tools\ListResults::class,
        Tools\ReadResult::class,
    ];
}
