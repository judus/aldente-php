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
            $tool = app($class);
            if ($tool->eligibleForRegistration()) {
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
        $tools = [];
        foreach ($this->tools() as $tool) {
            if (mb_stripos($tool->name().' '.$tool->description(), $filter) !== false) {
                $tools[$tool->name()] = $tool->description();
            }
        }
        $topics = array_values(array_filter(array_keys($this->topics()), fn ($topic) => mb_stripos($topic, $filter) !== false));

        return [
            'tools' => (object) $tools,
            'topics' => $topics,
            'reference' => 'get_documentation(topic="tools.<name>")',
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
            $name = $tool->name();
            if ($topic !== 'tools.'.$name) {
                continue;
            }

            $examples = json_decode(File::get(self::ROOT.'examples.json'), false, 64, JSON_THROW_ON_ERROR);
            if (! $examples instanceof \stdClass || ! ($examples->$name ?? null) instanceof \stdClass) {
                throw new \LogicException("Missing MCP tool example for $name.");
            }

            return $tool->toArray() + [
                'example' => ['name' => $name, 'arguments' => $examples->$name],
                'note' => 'Use the example as tools/call params. Substitute live IDs, revisions and source. Read troubleshooting for the error envelope.',
            ];
        }
        throw new AgentException(
            'UNKNOWN_TOPIC',
            'No matching documentation is available.',
            'Call discover and choose an exact topic or tools.<name> from the permitted list.',
            'overview',
        );
    }
}
