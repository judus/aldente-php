# Database queries, AI requests and JSON

Check the live catalog with describe_node. Available services depend on the host. Use the connection or service dropdown value, never a path, API key or model name. Only use profiles and data the owner authorizes. Check run history before retrying writes or paid requests.

- database_query_v1 accepts connection, sql and bindings. Use one SQLite statement such as SELECT :name AS name with bindings set to the JSON string {"name":"Ada"}. Positional ? values take a JSON array. Bind scalars or null. Use separate statements for writes and reads. Each successful write commits immediately. No RETURNING, BLOBs or duplicate column names. Keep rows within 1,000 records and 1 MiB. Outputs are rows (JsonDocument), count and changes.
- json_extract_v1 accepts document and pointer. Wire database rows to document. Use /0/name for the first result's name. The text output can feed output_text_v1. The value output keeps a typed document. Missing paths raise an error.
- json_encode_v1 takes value and pretty. Use its json output to send a document as text. json_decode_v1 takes json and produces document. Use an explicit PHP mapping node for domain objects.
- ai_request_v1 takes service, prompt, optional instructions and maxTokens. It sends data to OpenAI and may incur charges. Use text for the reply and tokens for total usage. Only feed the reply to JSON Decode if you expect JSON. Treat generated content as untrusted input.

Connect onError to Error Details to handle failures. Keep confidential data out of public outputs and check the server-side service configuration if a profile is missing.
