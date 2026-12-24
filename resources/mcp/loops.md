# For Each and typed collections

Use a single `for_each_v1` block. Send, Index, Count and Return sit along the bottom edge. Return is the input. Place the loop body below the block and the Results consumer to its right. Connect it to a processed value from this iteration. The loop automatically collects one entry for each active return.

For a SQLite query returning a name column, use these connections. In workflow JSON, substitute the block IDs for the types below. Both references to the Send and Return sockets belong to the same block.

```text
database_query_v1.rows → for_each_v1.collection
for_each_v1.send → json_extract_v1.document
json_extract_v1.text → for_each_v1.return
for_each_v1.results → json_encode_v1.value
json_encode_v1.json → output_text_v1.text
```

Set the JSON Extract pointer to `/name`. Use a read-only query and check the query profile before running. A JSON document must contain an array. Each item is a JsonDocument. A typed collection supplies native values. Collect and For Each produce typed lists. PHP producers declare `new CollectionOutput('people', Person::class)` and return a ValueList. A CollectionInput can accept an implemented interface.

`send`, `index` (zero-based) and `count` drive the body. `results` and `resultCount` are available once after iteration. Keep Return disconnected for side effects alone. Connect Send directly to Return to keep each item. A return of type R produces a fresh list<R>. Returning list<R> preserves nesting. Wire list<list<R>> to `flatten_v1.collection` for one level of concatenation into `results` of type list<R> and `count`.

Independent sources run once. Connect a selected branch to `loop_continue_v1.trigger` to skip the current item or `loop_break_v1.trigger` to end the innermost loop. Even false is an active signal. Control paths run first. Route onError through a handler or Continue inside the same loop. Unhandled failures terminate the run.

To compose a loop, put For Each and its entire body inside an ordinary definition. Expose collection, results and resultCount. Keep per-item values internal. Validate before queuing. The shared limits are 10,000 iterations reserved by input length and 100,000 accumulated entries. Flatten accepts up to 100,000 output entries. Debug inspection includes iteration progress per For Each address.
