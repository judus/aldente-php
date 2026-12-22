# Files and history

inspect_run shows published outputs and previews retained with the job. Keep intermediate or final values using a storage node such as save_text_v1. Static filenames overwrite earlier files. Use reports/note-<UUID>.txt for a distinct file or reports/note-<DD-MM-YYYY>.txt for a daily file. Choose workflow "sidecar" for a companion .workflow.json. PNG also supports "embedded" if available. Keep metadata private.

Use list_results with an optional run ID. read_result takes a result ID and kind "file" or "workflow" for a sidecar. Decode each base64 chunk and request the returned next byte offset until null. Replaced IDs become unavailable. Never mix chunks from different IDs. Separate runInputs from the sidecar graph and validate with those inputs before reusing it.
