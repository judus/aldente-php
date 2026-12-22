<?php

declare(strict_types=1);

namespace Werft\Laravel\Console;

use Illuminate\Console\Command;

final class InstallCommand extends Command
{
    protected $signature = 'werft:install {--force : Run Werft migrations in production}';

    protected $description = 'Publish Werft configuration and migrate only Werft tables';

    public function handle(): int
    {
        if (! is_file(__DIR__.'/../../resources/studio/.vite/manifest.json')) {
            $this->components->error('Werft Studio assets are missing. Install the bundled package or build the Studio assets.');

            return self::FAILURE;
        }
        $status = $this->call('vendor:publish', ['--tag' => 'werft-config']);
        if ($status !== self::SUCCESS) {
            return $status;
        }

        return $this->call('migrate', ['--path' => [__DIR__.'/../../database/migrations'], '--realpath' => true, '--force' => $this->option('force')]);
    }
}
