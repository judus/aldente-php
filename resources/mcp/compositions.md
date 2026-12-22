# Reusable definitions

A local definition has id, name, graph {nodes,cables}, inputs, parameters and outputs. Place it by setting an instance type to the definition ID. Bind public ports to nodes in graph. See tools.update_workflow for an example.

Publish a saved local definition with publish_composition. Keep entry and family. Pass family again to append the next version under the same name. Releases include reachable dependencies. Published versions are immutable and existing instances stay pinned to their entry.

Use list_compositions and read_composition. Merge bundle definitions into a workflow once per ID, checking existing copies match. Use entry as the instance type. To detach, copy reachable definitions with fresh IDs, remove publication from the copies and rewrite nested type references and the selected instance. Preserve internal node and port IDs. Validate before saving.
