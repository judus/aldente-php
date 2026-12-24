# Correcting errors

Check result.isError. For AlDente failures read structuredContent.error.code, message, correction, topic and retry. Fetch get_documentation for the exact topic. The text response carries the same guidance. The context object can include node and field names, both cable endpoints with expected and actual types, a source line or a log reference.

- correct_input means fix the indicated field and validate again.
- refresh_state means re-read state, reconcile changes and retry only if still appropriate.
- request_permission means ask the operator for the missing grant.
- check_outcome means inspect source, history and results for completed actions first.
- stop means give the reference to the host operator and avoid retry loops.

Transport timeouts leave outcomes uncertain. HTTP authentication or Laravel protocol errors may occur before a tool runs. Check access and tools/list. A failed asynchronous run is reported by inspect_run, even if the inspection itself succeeds.
