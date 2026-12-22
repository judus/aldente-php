<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;

final class Handbook
{
    private const ROOT = __DIR__.'/../../resources/mcp/';

    /** @return \Generator<int,WerftTool> */
    private function tools(): \Generator
    {
        foreach (WerftServer::TOOLS as $class) {
            $tool = new $class;
            if ($tool->shouldRegister()) {
                yield $tool;
            }
        }
    }

    /** @return array<string,string> */
    private function topics(): array
    {
        $topics = ['workflows.schema' => InstalledVersions::getInstallPath('werft/graph-php').'/workflow.schema.json'];
        foreach (File::files(self::ROOT) as $file) {
            if ($file->getExtension() !== 'md') {
                continue;
            }
            $topics[$file->getBasename('.md')] = $file->getPathname();
        }

        return $topics;
    }

    /** @return array<string,mixed> */
    public function index(string $filter): array
    {
        $operations = [];
        foreach ($this->tools() as $tool) {
            if (! $tool instanceof OperationTool) {
                continue;
            }
            foreach ($tool->available() as $name => $op) {
                if (mb_stripos($name.' '.$op->description().' '.$tool->name(), $filter) !== false) {
                    $operations[$tool->name()][$name] = $op->description();
                }
            }
        }
        $topics = array_values(array_filter(array_keys($this->topics()), fn ($topic) => mb_stripos($topic, $filter) !== false));

        return [
            'operations' => (object) $operations,
            'topics' => $topics,
            'reference' => 'get_documentation(topic="tools.<operation>")',
        ];
    }

    /** @return array<string,mixed> */
    public function read(string $topic): array
    {
        $file = $this->topics()[$topic] ?? null;
        if ($file && $topic === 'workflows.schema') {
            return ['topic' => $topic, 'schema' => json_decode(File::get($file), false, 64, JSON_THROW_ON_ERROR)];
        }
        if ($file) {
            return ['topic' => $topic, 'text' => File::get($file)];
        }
        foreach ($this->tools() as $tool) {
            if ($topic === 'tools.'.$tool->name()) {
                return [
                    'tool' => $tool->toArray(),
                    'usage' => 'Use discover to list operations. Ask for tools.<operation> for the inner arguments.',
                ];
            }
            if (! $tool instanceof OperationTool) {
                continue;
            }
            foreach ($tool->available() as $name => $op) {
                if ($topic !== 'tools.'.$name) {
                    continue;
                }
                $examples = json_decode(File::get(self::ROOT.'examples.json'), false, 64, JSON_THROW_ON_ERROR);
                if (! $examples instanceof \stdClass || ! isset($examples->$name)) {
                    throw new \LogicException('Missing Werft operation example.');
                }

                return [
                    'tool' => $tool->name(),
                    'operation' => $name,
                    'description' => $op->description(),
                    'inputSchema' => $op->inputSchema(),
                    'outputSchema' => $op->outputSchema(),
                    'example' => ['operation' => $name, 'arguments' => $examples->$name],
                    'note' => 'Substitute live IDs, revisions and source. Read troubleshooting for the error envelope.',
                ];
            }
        }
        throw new AgentException(
            'UNKNOWN_TOPIC',
            'No matching documentation is available.',
            'Call discover and choose an exact topic or tools.<operation> from the permitted list.',
            'overview',
        );
    }
}
