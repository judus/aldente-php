# Public inputs and outputs

Use the same three lists on the workflow interface and composition definitions. Each binding has a public id and target {node,port}. Bind inputs to unconnected sockets, parameters to controls and outputs to output sockets. Keep public names unique across inputs and parameters. Start workflow field names with a letter followed by letters, digits or underscores.

For a parameter use {"id":"message","target":{"node":"words","port":"text"}}. Include inputs and outputs arrays even when empty. Pass {"message":"Hello"} as inputs to run_workflow. Call validate_workflow with a saved id for required fields, defaults and output types. Route onError through error_details_v1 before exposing a message.
