<?php

declare(strict_types=1);
use Werft\Graph\Nodes\Collections\Collect;
use Werft\Graph\Nodes\Collections\Flatten;
use Werft\Graph\Nodes\Collections\ForEachNode;
use Werft\Graph\Nodes\Collections\LoopBreak;
use Werft\Graph\Nodes\Collections\LoopContinue;
use Werft\Graph\Nodes\Errors\ErrorDetails;
use Werft\Graph\Nodes\Errors\FailWorkflow;
use Werft\Graph\Nodes\Errors\RaiseError;
use Werft\Graph\Nodes\Flow\Coalesce;
use Werft\Graph\Nodes\Flow\Compare;
use Werft\Graph\Nodes\Flow\IfElse;
use Werft\Graph\Nodes\Flow\Merge;
use Werft\Graph\Nodes\Flow\Select;
use Werft\Graph\Nodes\Flow\SwitchCase;
use Werft\Graph\Nodes\Flow\ValueMap;
use Werft\Graph\Nodes\Json\JsonDecode;
use Werft\Graph\Nodes\Json\JsonEncode;
use Werft\Graph\Nodes\Json\JsonExtract;
use Werft\Graph\Nodes\Text\ChangeCase;
use Werft\Graph\Nodes\Text\Join;
use Werft\Graph\Nodes\Text\Length;
use Werft\Graph\Nodes\Text\OutputText;
use Werft\Graph\Nodes\Text\PreviewText;
use Werft\Graph\Nodes\Values\Integer;
use Werft\Graph\Nodes\Values\Text;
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
