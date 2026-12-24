# Werft Studio

Standalone is a Laravel 13 application that loads the same werft/graph-laravel package you can add to an existing application. It supplies first-owner setup, sign-in, an account page and SQLite storage. It uses no additional execution service.

## Source map

[StudioServiceProvider](app/StudioServiceProvider.php) connects the host to the Laravel package. [Web routes](routes/web.php) lead to [account setup and sign-in](app/Http/Controllers/AccountController.php). [LocalAccess](app/Http/LocalAccess.php) checks loopback access. [McpKey](app/Console/McpKey.php) manages agent credentials. The [User](app/User.php) model keeps its existing identity for stored tokens. The package owns the graph API and the worker.

## Run from source

Keep graph-php, graph-laravel, standalone, library, graph-model, backend and demo in sibling directories. The build uses PHP 8.3+, Composer, mbstring, PDO SQLite, ext-sqlite3, Node 24 and npm. Chrome is used in the browser checks.

```sh
composer setup
php artisan serve --host=127.0.0.1 --port=8020
```

Open http://127.0.0.1:8020/ locally to create the first account. The account page links to Studio and provides sign-out. Studio is mounted at /werft. First account setup is loopback-only. Finish it on the machine before exposing the installation. Use a properly configured HTTPS web server with public/ as the document root for remote deployments. The Artisan development server is intended for local use.

Setup installs locked dependencies, builds the browser package and initializes the app. Existing .env and SQLite files are preserved. Review database settings before repeating setup on an existing deployment. Keep .env private and back up database/database.sqlite with a SQLite-aware backup tool.

## Use Studio

Open the node library or press Ctrl / Cmd K. Add Text and release its output cable on empty space to find compatible nodes. Connect Output text or expose an output in Workflow interface to publish results. Click Queue to run a snapshot. The inspector edits fields. Workflows, drafts and composition versions belong to the signed-in account. The browser poster demo remains independent.

Use `php artisan vendor:publish --tag=werft-config` and `php artisan make:werft-node MyOperation` to extend the registry in this host. See the package README for the authoring contract. Register classes in config/werft.php, rebuild any configuration cache and reload Studio.

## Query data and request AI text

Studio reads named connections from `config/studio.php`. Each workflow selects an alias in a dropdown. Only the label and alias are published in the node catalog. Use a stable alias when rotating credentials. Changes apply after rebuilding any Laravel configuration cache and reloading Studio.

- **Database Query** uses a separate persistent Scratch database in `storage/werft-query.sqlite`, created on first use. It allows writes. Keep Studio's account database private. Add a named profile with a label and an absolute path to an existing SQLite file for read-only access. Grant write access explicitly with `'writable' => true`.
- **AI Request** uses OpenAI. Set `OPENAI_API_KEY` in the server environment or private `.env` and optionally change `WERFT_OPENAI_MODEL` from `gpt-4.1-mini`. Add profiles for other OpenAI models or keys under `ai_services`. The default service requires a key only when executed. Requests send the prompt and instructions to OpenAI and may incur charges.

Only grant run access to people trusted with the configured data, writes and AI spending. Scratch is shared across this installation. Keep credentials out of controls, SQL and outputs. Workflows, snapshots, debugging and results can include those values.

Try **Database Query → JSON Extract → Output text**. Leave the default SQL, wire `rows` to `document`, set the pointer to `/0/name` and wire `text` to Output text. Queue it to see `Werft`. To summarize selected rows, connect `rows` to **JSON Encode** and connect `json` to the AI **Prompt**. Set **Instructions** to `Summarize these rows in one sentence`. Review what will leave the server before queueing.

## Verify and package

`composer check` runs formatting, static analysis, PHP runtime and Laravel package tests, graph editor and demo checks, and the standalone browser integration test. The host formatter excludes `nodes/`, the writable directory for installation-specific PHP nodes. Check those files separately with their own project rules. The browser test uses an isolated SQLite database and a generated account on port 8021. It also tests cached config and routes. Keep ports 3411, 3412 and 8011 free for the existing editor and demo checks.

`composer bundle` creates both Composer archives in dist/ for private installation into another Laravel 13 application. It requires PHP ZipArchive. Run it in a clean checkout. No packages are uploaded. See graph-laravel/README.md for installation and API details.

## PHP node editor

For the first account using the local Artisan development server, open **Node library → New PHP node** or press Ctrl / Cmd K and choose **New PHP node**. Name the class, choose Text value, Text transform or Controls and open CodeMirror. Use **Save source** (Ctrl / Cmd S) and **Add to workflow**. Edit the file again using its library code button or right-click the node and choose **Edit PHP source**. The package's stock nodes and registered application classes are outside the editable directory.

The Controls starter shows a connectable text field, a reusable group with a dropdown, a slider and a knob, and two typed outputs. Declare ports and controls in `getSchema(): NodeSchema`. Read their values through the typed getters on `$context` and return a plain array keyed by output name from `execute(ExecutionContextInterface $context): array`. The graph-php README explains object sockets, execution context and previews. Schema inspection runs PHP during save and catalog discovery. Keep it side-effect free.

Files are stored under `standalone/nodes/`. Set WERFT_NODE_DIRECTORY to an absolute private directory to change it. A saved node is available across this installation. Source changes are independent of workflow undo and affect every run using that type ID. The editor checks for external changes before saving. Reload Studio to pick up changes made in an IDE.

Only trusted code belongs here. Nodes execute with the application's permissions. First-owner source editing is enabled on the loopback PHP development server only. Do not expose that server through a reverse proxy.

## Queue and remote callers

Start `php artisan werft:work` in a second terminal. Start more workers to let other runs advance while one is paused. The Queue arrow opens input overrides, copy count, priority and breakpoint options. Use the node pause icon to inspect the result after execution, or right-click for a stop before execution. Run queue lists live jobs and history across workflows.

The first owner can issue and revoke a bearer key under Workflow interface for each saved workflow. Expose controls, open sockets and outputs there, then save. For example, a public input named `message` is sent as `{"inputs":{"message":"Hello"}}` to the copied endpoint. See graph-laravel/README.md for routes, retention and worker settings.

## Branches and errors

Try **Text → If / Else**. Connect True to **Change case** and its result to input A of **Merge**. Connect False directly to B. Wire Merge to **Preview Text**. Toggle Condition or drive it with **Compare** and queue again. Studio dims skipped nodes. To keep a file write conditional, place **Save Text** on the selected path.

- **Switch** forwards the value to the first exact string match or Default. **Map** looks up a string key and returns a string or the configured fallback. Use **Edit cases** or **Edit mapping**. Renaming a case keeps its cables.
- **Merge** accepts exactly one active input. **Coalesce** picks the first active value in socket order. **Collect** outputs a PHP ValueList and a count. Edit the input rows to add, rename or reorder sockets. Connect every socket. With no active input, all three skip. Use **Join text** when you need both strings.
- Right-click **Raise Error**, choose **Show onError**, and connect that socket to **Error Details**. Wire Message to **Preview Text**. Select **Break · All**, then queue and resume. The run finishes with `completed_with_errors`. Unplug the handler and queue again to see an unhandled failure. The exception selector applies to new runs.
- **Log Error** writes the exception to the Laravel logger and forwards it. Connect **Fail Workflow** when a handled error should still stop the run. Treat exception messages and inputs as private.

## Keeping results

Add **Save Text** anywhere a string is available. With PHP GD, **Save PNG** accepts a GdImage. Pick a filename such as `reports/today.txt` or `reports/<YYYY-MM-DD>-<UUID>.txt`. Reusing a path replaces the file. The footer warns before you queue. Download from **Saved files**, the node or run history.

Workflow recovery defaults to **Off**. Choose **JSON sidecar** or, for PNG, **Embed in PNG** to include the graph and run inputs. Treat recovery files as private. Open a recovered draft from **Saved files** or import a downloaded workflow JSON or PNG.


## Local MCP access

The Studio host enables Streamable HTTP at http://127.0.0.1:8020/werft/mcp. Only loopback requests with an owner-issued Laravel Sanctum bearer token are accepted. Browser sessions and workflow REST keys are separate. For an existing installation install the Composer dependencies and run the pending migrations first.

Issue a separate key per client after creating the Studio owner. For example, `php artisan werft:mcp-key local-agent --write --run` creates `storage/mcp/local-agent.token` with mode 0600. The file contains the bearer token. Keep it private. The database stores the token digest and grants. To invalidate the key and remove its local file run `php artisan werft:mcp-key local-agent --revoke`. Keys remain valid until revoked. Reissue after revoking to change access.

| Flag | Grants |
| --- | --- |
| No flags | Read the owner's workspace, history, paused values and saved files. Validate graphs. |
| `--write` | Create and replace workflows, publish compositions. |
| `--run` | Start and control runs with the owner's privileges. Storage nodes can overwrite files. |
| `--source` | Read, validate, install and replace PHP nodes. Requires the local Studio source editor. Testing also requires `--run`. |
| `--delete` | Delete workflows with `--write` and unused PHP nodes with `--source`. |

Grant `--source` only to trusted developers. Validation itself can run PHP on this computer. Denying dedicated delete operations does not sandbox arbitrary PHP.

The host filters tools by the key's permissions at request time. Call `discover` to list them. For the schema and a working example, call `get_documentation` with `{"topic":"tools.list_workflows"}`. Then call `list_workflows` directly with `{"offset":0}`.

### ChatGPT desktop and Codex

In **Settings → MCP servers → Add server**, name the server `werft`, select **Streamable HTTP** and enter `http://127.0.0.1:8020/werft/mcp`. If you use a static header, set `Authorization` to `Bearer <token>` using the contents of the private file. This copies the secret into client configuration. A bearer token environment variable field expects the variable name only.

To keep the key in its private file, you can instead add the following to `~/.codex/config.toml`. Substitute the absolute path printed by the key command. This example uses `jq` on Linux and the `local-agent` key issued above.

```toml
[mcp_servers.werft]
url = "http://127.0.0.1:8020/werft/mcp"
http_headers_helper = "/usr/bin/jq -Rse '{Authorization: (\"Bearer \" + .)}' /absolute/path/to/standalone/storage/mcp/local-agent.token"
```

Use one configuration method per server. Save, select **Restart** in MCP settings and check `/mcp` in the composer. The example key allows workflow editing and execution. A full-access key exposes all 27 tools when source editing is available. See [OpenAI's MCP guide](https://developers.openai.com/codex/mcp/) for the shared desktop and CLI settings.
