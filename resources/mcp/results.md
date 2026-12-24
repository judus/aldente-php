# Files and history

inspect_run shows published outputs and previews retained with the job. Keep intermediate or final values using a storage node such as save_text_v1. Static filenames overwrite earlier files. Use reports/note-<UUID>.txt for a distinct file or reports/note-<DD-MM-YYYY>.txt for a daily file. Choose workflow "sidecar" for a companion .aldente.json. PNG also supports "embedded" if available. Keep metadata private.

Use list_results with an optional run ID. read_result takes a result ID and kind "file" or "workflow" for a sidecar. Decode each base64 chunk and request the returned next byte offset until null. Replaced IDs become unavailable. Never mix chunks from different IDs. Separate runInputs from the sidecar graph and validate with those inputs before reusing it.

For PDF review, wire a Maduser\Aldente\Graph\PdfDocument output to preview_pdf_v1.document and preview_pdf_v1.pdf to save_pdf_v1.pdf. The preview pauses by default for the owner to review pages in Studio. Wait for approval before resuming. Set pause to false for an explicitly unattended workflow. The run retains an encrypted temporary preview, with a 16 MiB total limit per run. MCP inspection excludes PDF bytes. Save PDF accepts a relative .pdf filename and workflow "off" or "sidecar".
