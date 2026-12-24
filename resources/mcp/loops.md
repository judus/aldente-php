# For Each and typed collections

Check the catalog for the five loop types. Use ordinary blocks and cables. Studio automatically inserts a trio when adding For Each. Workflow JSON must include each block explicitly.

For a SQLite query returning a name column, use these connections. Each line gives source type and port followed by target type and port. In JSON, use the instance IDs for endpoint node fields.

```text
database_query_v1.rows → loop_send_v1.collection
loop_send_v1.item → json_extract_v1.document
json_extract_v1.text → loop_yield_v1.value
loop_yield_v1.batch → loop_return_v1.batch
loop_return_v1.results → json_encode_v1.value
json_encode_v1.json → output_text_v1.text
```

Set the JSON Extract pointer to `/name`. Use a read-only query and check the query profile before running. A JSON document must contain an array. Each item is a JsonDocument. A typed collection supplies native values instead. Collect and Yield produce typed lists. PHP producers declare `new CollectionOutput('people', Person::class)` and return a ValueList. A CollectionInput can accept an implemented interface.

Every Send opens a scope. Its item, index (zero-based), count and empty outputs drive per-item branches. Return closes the innermost scope and emits results and count once. Each Send needs one Return. For side effects alone, connect empty to batch. Independent sources run once. Connect a selected branch to loop_continue_v1.trigger to skip the current item or loop_break_v1.trigger to end the innermost loop. Even false is an active signal. Control paths run first. Route node onError through a handler or Continue inside the same loop. Unhandled failures terminate the run.

To compose a loop, put the entire body and both boundaries inside an ordinary definition. Expose Send.collection and Return.results or Return.count. Never publish an item directly as a workflow result. Bind and validate before queuing. The shared limits are 10,000 iterations reserved by input length and 100,000 accumulated entries. Use smaller batches if needed. Debug inspection includes iteration progress per Send address.
