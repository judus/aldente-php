<?php

declare(strict_types=1);
use Werft\Graph\Nodes\ChangeCase;
use Werft\Graph\Nodes\Coalesce;
use Werft\Graph\Nodes\Collect;
use Werft\Graph\Nodes\Compare;
use Werft\Graph\Nodes\ErrorDetails;
use Werft\Graph\Nodes\FailWorkflow;
use Werft\Graph\Nodes\Flatten;
use Werft\Graph\Nodes\ForEachNode;
use Werft\Graph\Nodes\IfElse;
use Werft\Graph\Nodes\Integer;
use Werft\Graph\Nodes\Join;
use Werft\Graph\Nodes\JsonDecode;
use Werft\Graph\Nodes\JsonEncode;
use Werft\Graph\Nodes\JsonExtract;
use Werft\Graph\Nodes\Length;
use Werft\Graph\Nodes\LoopBreak;
use Werft\Graph\Nodes\LoopContinue;
use Werft\Graph\Nodes\Merge;
use Werft\Graph\Nodes\OutputText;
use Werft\Graph\Nodes\PreviewText;
use Werft\Graph\Nodes\RaiseError;
use Werft\Graph\Nodes\Select;
use Werft\Graph\Nodes\SwitchCase;
use Werft\Graph\Nodes\Text;
use Werft\Graph\Nodes\ValueMap;
use Werft\Laravel\Nodes\LogError;
use Werft\Laravel\Nodes\PreviewPdf;
use Werft\Laravel\Nodes\SavePdf;
use Werft\Laravel\Nodes\SavePng;
use Werft\Laravel\Nodes\SaveText;

return [
    'pause_seconds' => 900,
    'run_seconds' => 3600,
    'retention_hours' => 24,
    'prefix' => 'werft',
    // Supply an authenticated, stateless middleware stack to opt into MCP.
    'mcp_middleware' => [],
    // The web session and an authenticated principal are always required.
    'middleware' => ['auth'],
    // Set a private directory and define werft.editSource only for trusted developers.
    'source_directory' => null,
    // Explicitly register DatabaseQuery and AiRequest below to enable these profiles.
    'databases' => [],
    'ai_services' => [],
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
