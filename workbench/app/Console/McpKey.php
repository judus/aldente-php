<?php

declare(strict_types=1);

namespace Maduser\Aldente\Studio\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Studio\User;

final class McpKey extends Command
{
    protected $signature = 'aldente:mcp-key {name : Unique local agent name}
        {--write : Save workflows and publish compositions}
        {--run : Submit jobs and control runs}
        {--source : Deploy trusted PHP code on this machine}
        {--delete : Also permit deletion of writable workflows or nodes}
        {--revoke : Invalidate this key and remove its private file}';

    protected $description = 'Issue or revoke a local MCP bearer token for the Studio owner';

    public function handle(): int
    {
        $name = $this->argument('name');
        if (! is_string($name) || ! preg_match('/^[a-z0-9][a-z0-9_-]{0,47}$/D', $name)) {
            $this->error('Use a short lowercase agent name, for example my-agent.');

            return self::INVALID;
        }
        $owner = User::query()->find(1);
        if (! $owner instanceof User) {
            $this->error('Set up the Studio owner first.');

            return self::FAILURE;
        }
        $label = 'aldente-mcp:'.$name;
        $directory = storage_path('mcp');
        $path = $directory.'/'.$name.'.token';
        $existing = $owner->tokens()->where('name', $label);
        if ($this->option('revoke')) {
            if (! $existing->delete()) {
                $this->error('No such MCP key.');

                return self::FAILURE;
            }
            if (is_file($path) && ! unlink($path)) {
                $this->error('Revoked the token but could not remove the local file.');

                return self::FAILURE;
            }
            $this->info('Revoked '.$name);

            return self::SUCCESS;
        }
        if ($existing->exists() || file_exists($path) || is_link($path)) {
            $this->error('That key already exists. Use a different name or revoke it first.');

            return self::FAILURE;
        }
        if ($this->option('delete') && ! $this->option('write') && ! $this->option('source')) {
            $this->error('Deletion requires --write or --source.');

            return self::INVALID;
        }
        $abilities = [];
        foreach (Ability::cases() as $ability) {
            $requested = match ($ability) {
                Ability::Read => true,
                Ability::Write => $this->option('write'),
                Ability::Run => $this->option('run'),
                Ability::Source => $this->option('source'),
                Ability::Delete => $this->option('delete'),
            };
            if ($requested) {
                $abilities[] = $ability->tokenScope();
            }
        }

        File::ensureDirectoryExists($directory, 0700);
        $mask = umask(0077);
        try {
            $stream = fopen($path, 'xb');
        } finally {
            umask($mask);
        }
        if (! $stream) {
            throw new \RuntimeException('Cannot create the private token file.');
        }
        try {
            DB::transaction(static function () use ($stream, $owner, $label, $abilities): void {
                $secret = $owner->createToken($label, $abilities)->plainTextToken;
                if (fwrite($stream, $secret) !== strlen($secret) || ! fflush($stream)) {
                    throw new \RuntimeException('Cannot save the private token file.');
                }
            });
        } catch (\Throwable $error) {
            unlink($path);
            throw $error;
        } finally {
            fclose($stream);
        }
        $this->info('Saved '.$path.' with '.implode(', ', $abilities));

        return self::SUCCESS;
    }
}
