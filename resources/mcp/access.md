# Permissions

Authenticated HTTP MCP is opt-in. aldente.mcp grants discovery, documentation, validation and access to this account's workflows, drafts, releases, traces and files. aldente.mcpWrite adds workspace mutations. aldente.mcpRun controls execution. aldente.mcpSource plus aldente.editSource and a private source directory enable source access. test_node also needs run permission. Deleting workflows or files additionally needs aldente.mcpDelete.

Source access grants the power to deploy PHP code that affects every user. Validation runs PHP before installation. Grant only to trusted developers. Workflow REST keys cannot authenticate this service. Call discover again after the operator changes permissions. Never send credentials in tool arguments.
