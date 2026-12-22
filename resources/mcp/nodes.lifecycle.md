# Developing a custom PHP node

1. Search list_node_types. Use describe_node to find the versioned ID and editable class name when available. App classes are managed by the host.
2. Query get_node_template with a capitalized class name without namespace or extension. For edits, use read_node_source and retain the revision. Check find_node_usages with the type ID before changing behavior.
3. Edit the complete source following nodes.authoring. Call develop_node with validate_node_source. Pass the current revision for edits, omit for creation. Inspect the returned spec. Validation executes trusted schema code. It cannot guarantee the constructor resolves or behavior works.
4. Use create_node or update_node with the same arguments. These install a real file. Keep the class, ID and version on update. For breaking changes use a new class and version. Fetch the catalog again.
5. Call test_node with the saved type and scalar inputs. Poll inspect_run with the returned run ID. This queues a real invocation with public outputs and may cause side effects. Test object inputs and routing in a wired workflow.
6. Delete only a reviewed unused file with its current revision. Usage search covers your account. Deletion checks other workspaces, releases and active runs without exposing them. External exports and application code cannot be searched.
