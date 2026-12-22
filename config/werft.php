<?php

declare(strict_types=1);
use Werft\Graph\Nodes\ChangeCase;
use Werft\Graph\Nodes\ErrorDetails;
use Werft\Graph\Nodes\FailWorkflow;
use Werft\Graph\Nodes\Join;
use Werft\Graph\Nodes\Length;
use Werft\Graph\Nodes\OutputText;
use Werft\Graph\Nodes\PreviewText;
use Werft\Graph\Nodes\RaiseError;
use Werft\Graph\Nodes\Text;
use Werft\Laravel\Nodes\LogError;
use Werft\Laravel\Nodes\SavePng;
use Werft\Laravel\Nodes\SaveText;

return [
    'pause_seconds' => 900,
    'run_seconds' => 3600,
    'retention_hours' => 24,
    'prefix' => 'werft',
    // The web session and an authenticated principal are always required.
    'middleware' => ['auth'],
    // Set a private directory and define werft.editSource only for trusted developers.
    'source_directory' => null,
    'nodes' => [Text::class, Join::class, ChangeCase::class, Length::class, PreviewText::class, OutputText::class, SaveText::class, ErrorDetails::class, RaiseError::class, FailWorkflow::class, LogError::class, ...(extension_loaded('gd') ? [SavePng::class] : [])],
];
