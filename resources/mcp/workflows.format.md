# Graph JSON

Request workflows.schema for the installed JSON Schema. See tools.create_workflow for a runnable document and tools.update_workflow for a composition wired to storage.

A graph has format 1, root {nodes, cables}, definitions [] and optionally interface. Each instance needs a unique local id, installed type or definition ID, position {x,y} and values {} keyed by control name. Omitted controls use defaults. Append instances to root.nodes. Append cables to root.cables with from and to, both {node,port}. Use describe_node for exact ports. Connect one source per input, avoid cycles and match socket types. Remove dependent cables and bindings when removing a node.

Preserve the optional layout fields when editing. Set collapsed to true to show just the header and sockets. Omit it for the full node. Node size is an object with width and optional height, each from 1 to 8192. Omit size for automatic layout. Cable waypoints are an ordered array of 1 to 64 {x,y} graph positions. Omit waypoints to route directly. Translate internal waypoints when moving a group. Layout has no effect on execution.

validate_workflow accepts document or saved id. Omit inputs to check structure, literals and wiring while permitting unplugged sockets. Pass inputs, even {}, to check execution readiness without queuing. Limits include 256 KiB per document and 500 expanded nodes. See workflows.interface, compositions and flows.
