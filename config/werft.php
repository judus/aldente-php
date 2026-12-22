<?php

declare(strict_types=1);
use Werft\Graph\ChangeCase;
use Werft\Graph\Join;
use Werft\Graph\Length;
use Werft\Graph\Text;

return [
    'prefix' => 'werft',
    // The web session and an authenticated principal are always required.
    'middleware' => ['auth'],
    // Set a private directory and define werft.editSource only for trusted developers.
    'source_directory' => null,
    'nodes' => [Text::class, Join::class, ChangeCase::class, Length::class],
];
