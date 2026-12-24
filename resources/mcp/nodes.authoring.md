# PHP authoring

Start from get_node_template. See tools.create_node for a complete file. Use UTF-8, at most 64 KiB, declare(strict_types=1), namespace Maduser\Aldente\Nodes and one final class implementing Maduser\Aldente\Graph\NodeInterface. Use imports, methods and promoted constructor dependencies. Keep top-level code, properties and other declarations out of the file.

Declare public static function getSchema(): NodeSchema. Return NodeSchema::create with a lowercase snake_case id, optional name, category, version and ordered lists of inputs, controls and outputs. Omit the version suffix in id. Version 1 yields <id>_v1. Keep the schema deterministic, independent of Laravel boot and free of side effects.

Declare public function execute(ExecutionContextInterface $context): array. Read validated fields by name. Enforce business rules here. Return every ordinary output exactly once with the declared type. For example, declare [new Output('text', 'string'), new Output('size', 'int')] and return ['text' => $text, 'size' => mb_strlen($text)]. Use [] for a sink. onError is reserved. See nodes.ui, nodes.data-types and flows.
