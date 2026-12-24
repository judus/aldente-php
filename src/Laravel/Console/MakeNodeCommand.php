<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Console;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;

final class MakeNodeCommand extends GeneratorCommand
{
    protected $signature = 'aldente:make-node {name : Class name under Aldente/Nodes}';

    protected $description = 'Create a typed AlDente node in this application';

    protected $type = 'AlDente node';

    protected function getStub(): string
    {
        return __DIR__.'/../../../resources/node.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\Aldente\\Nodes';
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

        $this->components->info('Register '.$this->qualifyClass($name).'::class in the nodes list in config/aldente.php.');

        return null;
    }

    protected function replaceClass($stub, $name): string
    {
        $class = class_basename($name);

        return str_replace('{{ id }}', Str::snake($class), parent::replaceClass($stub, $name));
    }
}
