<?php

declare(strict_types=1);
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Maduser\Aldente\Studio\Exceptions\SetupException;

define('LARAVEL_START', microtime(true));
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
if (! $app instanceof Application) {
    throw new SetupException('Invalid Laravel bootstrap');
}
$app->handleRequest(Request::capture());
