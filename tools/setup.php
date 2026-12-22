<?php

declare(strict_types=1);
// Create local state once. Never rotate a key on an existing installation.
$root = dirname(__DIR__);
if (! file_exists($root.'/.env')) {
    $env = str_replace("APP_KEY=\n", 'APP_KEY=base64:'.base64_encode(random_bytes(32))."\n", file_get_contents($root.'/.env.example'));
    if (file_put_contents($root.'/.env', $env) === false || ! chmod($root.'/.env', 0600)) {
        throw new RuntimeException('Unable to create .env');
    }
}
$db = $root.'/database/database.sqlite';
if (! file_exists($db) && ! touch($db)) {
    throw new RuntimeException('Unable to create the Studio database');
}
