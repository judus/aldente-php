<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Maduser\Aldente\Laravel\Execution\Run;
use Maduser\Aldente\Laravel\Execution\Worker;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

final class WorkCommand extends Command
{
    protected $signature = 'aldente:worker {--once : Process at most one queued run in this process}';

    protected $description = 'Execute AlDente runs, isolating each run in a fresh application';

    public function handle(): void
    {
        if ($this->option('once')) {
            (new Worker)->once();

            return;
        }
        $sweep = 0;
        for (; ;) {
            if (time() >= $sweep) {
                Run::query()->where('deadline', '<', now())->update(Run::finish('failed', 'Worker deadline exceeded') + ['revision' => DB::raw('revision+1')]);
                Run::query()->whereNotIn('status', Run::ACTIVE)->where('updated_at', '<', now()->subHours(Config::integer('aldente.retention_hours')))->delete();
                $sweep = time() + 30;
            }
            if (! Worker::pending()) {
                usleep(350000);

                continue;
            }
            $child = new Process([PHP_BINARY, base_path('artisan'), 'aldente:worker', '--once'], base_path(), timeout: Config::integer('aldente.run_seconds'));
            try {
                $child->mustRun(function (string $type, string $chunk): void {
                    $this->output->write($chunk);
                });
            } catch (RuntimeException $error) {
                report($error);
                sleep(1);
            }
        }
    }
}
