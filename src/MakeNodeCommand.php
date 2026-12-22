<?php

declare(strict_types=1);

namespace Werft\Laravel;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;

final class MakeNodeCommand extends GeneratorCommand
{
    protected $signature = 'make:werft-node {name : Class name under Werft/Nodes}';

    protected $description = 'Create an invokable Werft node in this application';

    protected $type = 'Werft node';

    protected function getStub(): string
    {
        return __DIR__.'/../resources/node.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\Werft\\Nodes';
    }

    public function handle(): ?bool
    {
        $name = $this->getNameInput();
        if (! preg_match('~^[A-Za-z][A-Za-z0-9]*(/[A-Za-z][A-Za-z0-9]*)*$~D', $name) || strlen(Str::snake(class_basename($name))) > 56) {
            $this->components->error('Use a class name, optionally prefixed by folders separated by /.');

            $this->fail();
        }
        if (parent::handle() === false) {
            $this->fail();
        }

        $this->components->info('Register '.$this->qualifyClass($name).'::class in the nodes list in config/werft.php.');

        return null;
    }

    protected function replaceClass($stub, $name): string
    {
        $class = class_basename($name);

        return str_replace(['{{ id }}', '{{ title }}'], [Str::snake($class).'_v1', Str::headline($class)], parent::replaceClass($stub, $name));
    }
}
