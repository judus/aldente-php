# Permissions

Authenticated HTTP MCP is opt-in. werft.mcp grants discovery, documentation, validation and access to this account's workflows, drafts, releases, traces and files. werft.mcpWrite adds workspace mutations. werft.mcpRun controls execution. werft.mcpSource plus werft.editSource and a private source directory enable source access. test_node also needs run permission. Deleting workflows or files additionally needs werft.mcpDelete.

Source operations affect every user and grant the power to deploy PHP code. Validation runs PHP before installation. Grant only to trusted developers. Workflow REST keys cannot authenticate this service. Call discover again after the operator changes permissions. Never send credentials in tool arguments.
