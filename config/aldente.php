<?php

declare(strict_types=1);
use Maduser\Aldente\Graph\Nodes\Collections\Collect;
use Maduser\Aldente\Graph\Nodes\Collections\Flatten;
use Maduser\Aldente\Graph\Nodes\Collections\ForEachNode;
use Maduser\Aldente\Graph\Nodes\Collections\LoopBreak;
use Maduser\Aldente\Graph\Nodes\Collections\LoopContinue;
use Maduser\Aldente\Graph\Nodes\Errors\ErrorDetails;
use Maduser\Aldente\Graph\Nodes\Errors\FailWorkflow;
use Maduser\Aldente\Graph\Nodes\Errors\RaiseError;
use Maduser\Aldente\Graph\Nodes\Flow\Coalesce;
use Maduser\Aldente\Graph\Nodes\Flow\Compare;
use Maduser\Aldente\Graph\Nodes\Flow\IfElse;
use Maduser\Aldente\Graph\Nodes\Flow\Merge;
use Maduser\Aldente\Graph\Nodes\Flow\Select;
use Maduser\Aldente\Graph\Nodes\Flow\SwitchCase;
use Maduser\Aldente\Graph\Nodes\Flow\ValueMap;
use Maduser\Aldente\Graph\Nodes\Json\JsonDecode;
use Maduser\Aldente\Graph\Nodes\Json\JsonEncode;
use Maduser\Aldente\Graph\Nodes\Json\JsonExtract;
use Maduser\Aldente\Graph\Nodes\Text\ChangeCase;
use Maduser\Aldente\Graph\Nodes\Text\Join;
use Maduser\Aldente\Graph\Nodes\Text\Length;
use Maduser\Aldente\Graph\Nodes\Text\OutputText;
use Maduser\Aldente\Graph\Nodes\Text\PreviewText;
use Maduser\Aldente\Graph\Nodes\Values\Integer;
use Maduser\Aldente\Graph\Nodes\Values\Text;
use Maduser\Aldente\Laravel\Nodes\LogError;
use Maduser\Aldente\Laravel\Nodes\PreviewPdf;
use Maduser\Aldente\Laravel\Nodes\SavePdf;
use Maduser\Aldente\Laravel\Nodes\SavePng;
use Maduser\Aldente\Laravel\Nodes\SaveText;

return [
    'pause_seconds' => 900,
    'run_seconds' => 3600,
    'retention_hours' => 24,
    'prefix' => 'aldente',
    // Supply an authenticated, stateless middleware stack to opt into MCP.
    'mcp_middleware' => [],
    // The web session and an authenticated principal are always required.
    'middleware' => ['auth'],
    // Set a private directory and define aldente.editSource only for trusted developers.
    'source_directory' => null,
    // Explicitly register DatabaseQuery and AiRequest below to enable these profiles.
    'databases' => [],
    'ai_services' => [],
    'web_hosts' => [],
    'document_root' => null,
    'tool_nodes' => [],
    'nodes' => [
        Text::class,
        Integer::class,
        JsonDecode::class,
        JsonEncode::class,
        JsonExtract::class,
        Join::class,
        ChangeCase::class,
        Length::class,
        PreviewText::class,
        OutputText::class,
        SaveText::class,
        PreviewPdf::class,
        SavePdf::class,
        ErrorDetails::class,
        RaiseError::class,
        FailWorkflow::class,
        LogError::class,
        IfElse::class,
        Select::class,
        Compare::class,
        Merge::class,
        Coalesce::class,
        Collect::class,
        ForEachNode::class,
        Flatten::class,
        LoopBreak::class,
        LoopContinue::class,
        SwitchCase::class,
        ValueMap::class,
        ...(extension_loaded('gd') ? [SavePng::class] : []),
    ],
];
