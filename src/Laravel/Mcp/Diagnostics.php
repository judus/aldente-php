<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Maduser\Aldente\Graph\Exceptions as Graph;
use Maduser\Aldente\Laravel\Exceptions as Studio;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class Diagnostics
{
    public static function explain(\Throwable $error, string $tool): AgentException
    {
        $message = $error->getMessage();
        $topic = 'tools.'.$tool;

        return match (true) {
            $error instanceof AgentException => $error,
            $error instanceof Studio\WorkspaceConflict => new AgentException(
                'STALE_WORKSPACE',
                'The workspace changed. Nothing was saved.',
                'Call read_workflow or list_workflows and use the returned revision. Preserve other edits.',
                'workflows.editing',
                RetryPolicy::Refresh,
            ),
            $error instanceof Studio\NodeInUse => new AgentException(
                'NODE_IN_USE',
                $message,
                'Use find_node_usages. Check active runs and published compositions with the host. Keep referenced classes installed.',
                'nodes.lifecycle',
                RetryPolicy::Refresh,
            ),
            $error instanceof Studio\SourceConflict => new AgentException(
                'SOURCE_CONFLICT',
                $message,
                'Use read_node_source and compare the file before updating. For a new class choose an unused name.',
                'nodes.lifecycle',
                RetryPolicy::Refresh,
            ),
            $error instanceof Studio\InvalidSource => new AgentException(
                'INVALID_SOURCE',
                ($error->sourceLine === null ? '' : 'Line '.$error->sourceLine.'. ').$message,
                'Compare get_node_template with your class and run validate_node_source before saving.',
                'nodes.authoring',
                context: ['line' => $error->sourceLine],
            ),
            $error instanceof Studio\RunConflict => new AgentException(
                'RUN_STATE_CHANGED',
                $message,
                'Check inspect_run for the current phase and available controls.',
                'runs.debugging',
                RetryPolicy::Refresh,
            ),
            $error instanceof Graph\IncompatibleSocket => new AgentException(
                'INCOMPATIBLE_SOCKET_TYPES',
                $message,
                'Use describe_node on each endpoint. Connect an output assignable to '.$error->expected.' or add an explicit conversion.',
                'nodes.data-types',
                context: ['from' => $error->from, 'to' => $error->to, 'actual' => $error->actual, 'expected' => $error->expected],
            ),
            $error instanceof Graph\MissingInput => new AgentException(
                'MISSING_INPUT',
                $message,
                'Wire an active source or expose this socket in the workflow interface and supply its value.',
                'workflows.interface',
                context: ['node' => $error->nodeId, 'field' => $error->field],
            ),
            $error instanceof Graph\InvalidControl => new AgentException(
                'INVALID_CONTROL',
                $message,
                'Check describe_node for the field type, dropdown keys, range and step.',
                'nodes.ui',
                context: ['node' => $error->nodeId, 'field' => $error->field],
            ),
            $error instanceof Graph\InvalidGraph => new AgentException(
                'INVALID_GRAPH',
                $message,
                'Inspect node IDs and ports with describe_node. Run validate_workflow before saving or queuing.',
                'workflows.format',
            ),
            $error instanceof Studio\InvalidWorkspace => new AgentException(
                'INVALID_WORKSPACE',
                $message,
                'List workflows and compositions. Check unique names, immutable releases and the workspace size.',
                'workflows.editing',
            ),
            $error instanceof Graph\OutputLimitExceeded => new AgentException(
                'OUTPUT_LIMIT',
                $message,
                'Reduce output size and check for previous side effects.',
                'runs.debugging',
                RetryPolicy::CheckOutcome,
            ),
            $error instanceof Graph\InvalidNodeOutput, $error instanceof Graph\InvalidContextAccess, $error instanceof Graph\InvalidNodeSchema => new AgentException(
                'NODE_CONTRACT',
                $message,
                'Check declared types, context getters and result keys. Validate the source again.',
                'nodes.authoring',
                RetryPolicy::CheckOutcome,
            ),
            $error instanceof ModelNotFoundException, $error instanceof HttpExceptionInterface && $error->getStatusCode() === 404 => new AgentException(
                'NOT_FOUND',
                'This item is unavailable to your account.',
                'List accessible items, then use the exact ID or class name.',
                $topic,
                RetryPolicy::Refresh,
            ),
            $error instanceof AuthorizationException, $error instanceof HttpExceptionInterface && $error->getStatusCode() === 403 => new AgentException(
                'FORBIDDEN',
                'This tool requires additional permission.',
                'Use discover to see permitted tools.',
                'access',
                RetryPolicy::Permission,
            ),
            default => self::internal($error, $tool),
        };
    }

    private static function internal(\Throwable $error, string $tool): AgentException
    {
        $id = (string) Str::uuid();
        report(new \RuntimeException("AlDente MCP $tool [$id]", previous: $error));

        [$code, $advice, $topic] = match (true) {
            $error instanceof Studio\StudioConfigurationException, $error instanceof Graph\InvalidRegistration, $error instanceof Graph\SchemaLoadException => ['HOST_CONFIGURATION', 'Ask the operator to check PHP CLI, configured classes, schema files and the private source directory.', 'backend'],
            $error instanceof Studio\ResultStorageException => ['RESULT_STORAGE', 'Check list_results before retrying and ask the operator to verify local storage and the result index.', 'results'],
            $error instanceof Studio\SourceStorageException => ['SOURCE_STORAGE', 'Check the on-disk revision and ask the operator to verify private directory access and disk capacity.', 'nodes.lifecycle'],
            $error instanceof Studio\WorkspaceStorageException => ['WORKSPACE_STORAGE', 'Ask the operator to verify the persisted workspace record and migrations before editing.', 'workflows.editing'],
            default => ['HOST_ERROR', 'Check existing revisions and run history.', 'troubleshooting']
        };

        return new AgentException(
            $code,
            "The host could not complete $tool. Reference $id.",
            $advice.' Give the reference to the operator to inspect Laravel logs.',
            $topic,
            RetryPolicy::Stop,
            ['reference' => $id],
        );
    }
}
