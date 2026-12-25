<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Console;

use Illuminate\Console\Command;

final class InstallCommand extends Command
{
    protected $signature = 'aldente:install {--force : Run AlDente migrations in production}';

    protected $description = 'Publish AlDente configuration and migrate only AlDente tables';

    public function handle(): int
    {
        $status = $this->call('vendor:publish', ['--tag' => 'aldente-config']);
        if ($status !== self::SUCCESS) {
            return $status;
        }

        return $this->call('migrate', ['--path' => [__DIR__.'/../../../database/migrations'], '--realpath' => true, '--force' => $this->option('force')]);
    }
}
