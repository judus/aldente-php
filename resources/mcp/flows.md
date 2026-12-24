# Branches and routed exceptions

if_else_v1 routes value through true or false by condition. switch_v1 uses selector and routes with id, label and value, falling through to default. map_v1 translates a matching label to its row value. merge_v1 requires exactly one active input. Inactive downstream branches are skipped. Inspect describe_node for routing defaults. Wire a typed source to resolve generic ports.

Use `integer_v1` for an integer constant. Set `values.value` to a JSON integer (default 0) and wire `result` to an int socket, for example to compare a For Each index against a threshold.

`select_v1` chooses between two already computed values. Connect both `ifTrue` and `ifFalse` with a common type. Drive `condition` with a boolean cable or a toggle (default true). Read `result`. For example, compare the original name with `Sea`, feed the comparison to `condition`, `Sand` to `ifTrue` and the original name to `ifFalse`. An inactive cable skips Select. Use `merge_v1` to rejoin mutually exclusive branches.

Set onError to true on the node instance. Wire its onError port to error_details_v1.error or a handler accepting Maduser\Aldente\Graph\NodeError. A handler receives the execution context, exception, message, code, exception class, node ID, type and timestamp. Ordinary outputs are inactive on routed failure. Keep exception text and inputs private.

Handled failures can complete with completed_with_errors. An unhandled failure stops execution. Tool errors use the separate troubleshooting contract.

For collection iteration, read the loops topic before wiring For Each, Flatten, Continue or Break.
