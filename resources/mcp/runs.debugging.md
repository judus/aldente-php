# Queue and inspection

Use list_workflows and validate_workflow by id. Call run_workflow with id, revision and optional scalar inputs, copies (1 to 20), priority (normal or next), breakpoints and exceptions. Submission returns run IDs. Repeating it creates new jobs.

Use {"words":"after"} for breakpoints or choose before. Nested paths use a slash. Exceptions accepts never, unhandled or all. Use list_runs for status and inspect_run for outputs, breakpoints, pauses and trace. Use control_run with action breakpoints and both node and phase (before, after or off) to change one breakpoint. Other actions take only id and action.

Pause a running job and wait for paused before inspecting, stepping or resuming. Cancel stops queued jobs or requests cancellation at a node boundary. Blocking nodes delay both actions. A paused job occupies a live worker. Inspect trace and files after failed or completed_with_errors. Continuing an unhandled error ends the run. Never repeat effects blindly.
