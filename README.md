# Werft Graph PHP

Framework-independent, synchronous, typed graph runtime. Run `composer install` and `composer check`. The host supplies a Registry of explicitly allowed classes and a resolver for their constructors.

Each invokable PHP class has a Werft\Graph\Node attribute with a stable snake_case type ending in _v1 (or a later positive version), title and category. Required __invoke parameters are sockets. Defaults create editable controls. Each parameter name is its stable ID. A single return value supplies the result socket. Use non-nullable string, bool and signed 32-bit int. Preserve old classes for workflows pinned to older IDs. No source code travels in workflow JSON.

Compiler validates format 1 against workflow.schema.json, resolves composition ports, validates overrides and rejects cycles. A workflow can be incomplete while editing. Runner requires connected inputs before resolving any handler. Unconnected outputs become results and fanout reuses each result. A run is limited to 500 expanded nodes, 256 KiB of workflow JSON and 4 MiB of cumulative string values. Only enable trusted operations appropriate for every user with run access. Handlers must enforce any additional domain permissions. Execution is synchronous and has no implicit retries or transaction.
