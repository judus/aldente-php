<?php

declare(strict_types=1);
use Maduser\Aldente\Studio\Exceptions\SetupException;

// Create local state once. Never rotate a key on an existing installation.
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
if (! file_exists($root.'/.env')) {
    $template = file_get_contents($root.'/.env.example');
    if ($template === false) {
        throw new SetupException('Unable to read the environment template');
    }
    $env = str_replace("APP_KEY=\n", 'APP_KEY=base64:'.base64_encode(random_bytes(32))."\n", $template);
    if (file_put_contents($root.'/.env', $env) === false || ! chmod($root.'/.env', 0600)) {
        throw new SetupException('Unable to create .env');
    }
}
$db = $root.'/database/database.sqlite';
if (! file_exists($db) && ! touch($db)) {
    throw new SetupException('Unable to create the Studio database');
}
