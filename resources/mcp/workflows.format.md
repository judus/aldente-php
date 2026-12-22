# Graph JSON

Request workflows.schema for the installed JSON Schema. See tools.create_workflow for a runnable document and tools.update_workflow for a composition wired to storage.

A graph has format 1, root {nodes, cables}, definitions [] and optionally interface. Each instance needs a unique local id, installed type or definition ID, position {x,y} and values {} keyed by control name. Omitted controls use defaults. Append instances to root.nodes. Append cables to root.cables with from and to, both {node,port}. Use describe_node for exact ports. Connect one source per input, avoid cycles and match socket types. Remove dependent cables and bindings when removing a node.

validate_workflow accepts document or saved id. Omit inputs to check structure, literals and wiring while permitting unplugged sockets. Pass inputs, even {}, to check execution readiness without queuing. Limits include 256 KiB per document and 500 expanded nodes. See workflows.interface, compositions and flows.
