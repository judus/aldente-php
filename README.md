# AlDente PHP

`maduser/aldente-php` supplies the workflow runtime, standard nodes, Laravel integration and MCP server. Use Laravel 13 with PHP 8.3+ and session authentication. The optional editor is built separately from [aldente-app](https://github.com/judus/aldente-app).

See [Agent workflows](examples/README.md) for the optional Laravel AI SDK nodes, composition tools, bounded revision loops and source-only CV Studio.

## Install from Packagist

```sh
composer require maduser/aldente-php
php artisan aldente:install
```

Commit the application lockfile. For the optional editor, install the [matching app version](studio.lock.json) from npm and build the assets in the Laravel project.

```sh
version=$(node -p "require('./vendor/maduser/aldente-php/studio.lock.json').version")
npm install --save-dev --save-exact "@maduser/aldente-app@$version"
php artisan aldente:studio
```

Commit the npm lockfile. The Artisan command verifies the package, version, API and manifest before installing files under `resources/studio/` in your application. Deploy that generated directory alongside the PHP application. No Node service runs in production.

The installer publishes config/aldente.php without overwriting local changes and migrates only the AlDente tables. Composer discovery registers the service provider automatically.

Open /aldente after signing in. Configure a nonempty route prefix, middleware and allowed node classes in config/aldente.php. Default access covers **all authenticated users**. Add your host authorization middleware to restrict use. Every registered node can be executed with user-controlled inputs. Only register trusted operations and enforce domain authorization inside each service. Workspace ownership is scoped to the authenticated model class and identifier. Use globally unique identities for a shared database.

## Define nodes

Run `php artisan aldente:make-node Orders/CalculateDiscount` and edit the class under app/Aldente/Nodes. Register it explicitly in the nodes list in config/aldente.php. Laravel resolves constructor dependencies. Only register classes trusted to run for authorized users.

Implement `NodeInterface` with a pure static `getSchema(): NodeSchema` and `execute(ExecutionContextInterface $context): array`. The schema declares input sockets, controls and outputs. Read validated values with typed getters such as `$context->getString('text')` and return an array keyed by output name. The generated field can be edited locally or wired to a string output. The [graph guide](src/Graph/README.md) covers reusable UI factories, object sockets and terminal previews. The framework validates graph structure and literals before execution and each computed value before the receiving node runs. Keep authorization and business rules in the handler.

Use snake_case IDs and a positive version. Studio keys combine both (for example, repeat_text_v1). Changing the schema may invalidate saved workflows or published compositions. Refresh Studio after changing the catalog outside the editor.

## Data and AI services

The default registry includes `Maduser\Aldente\Graph\Nodes\Json\JsonDecode`, `JsonEncode` and `JsonExtract`. If your host published a node list, register these classes there. Each service node is opt-in. Add `Maduser\Aldente\Laravel\Nodes\DatabaseQuery::class` or `Maduser\Aldente\Laravel\Nodes\AiRequest::class` to `nodes` and supply its profiles in `config/aldente.php`. For example, the two profile entries below belong at the top level.

```php
'databases' => [
    'reports' => ['label' => 'Reports', 'path' => storage_path('reports.sqlite')],
],
'ai_services' => [
    'summary' => [
        'label' => 'Summaries',
        'model' => 'gpt-4.1-mini',
        'key' => env('OPENAI_API_KEY'),
    ],
],
```

Use a lowercase letter followed by up to 63 lowercase letters, digits, hyphens or underscores for each alias. The first profile is the default. Keep aliases stable across deployments. The catalog exports aliases and labels. The host resolves paths, model names and credentials. Protect your configuration cache as you would `.env`.

**Database Query** requires ext-sqlite3. Use a dedicated SQLite file with an absolute path. Profiles are read-only unless `writable` is explicitly true. Writable profiles can create the file and create, drop or modify tables and indexes. Each node runs one statement in its own connection. An accepted write commits independently of downstream execution. SQLite authorization denies operations such as ATTACH, PRAGMA and user transaction control. This feature is for trusted authors. It does not limit the cost of SQL computation.

Use `SELECT :name AS name` with `{"name":"Ada"}` or `SELECT ? AS name` with `["Ada"]`. Connect variable data to `bindings` as JSON. Bind only scalars or null. Results are limited to 1,000 rows and 1 MiB, with unique column names and no BLOBs. Use a separate SELECT for returned rows. The outputs are `rows` (JsonDocument), `count` (rows returned) and `changes` (rows changed).

**AI Request** sends `prompt` and optional `instructions` to the [OpenAI Responses API](https://developers.openai.com/api/reference/resources/responses/methods/create) with `store: false` and an output token limit of 16–8,192. It returns `text` and total `tokens`. Incomplete or missing text triggers a node error. The client makes one attempt and rejects redirects.

Run permission grants access to all enabled profiles, including SQL writes and billable requests. Limit access accordingly. SQL, bindings and prompts can appear in workflows, snapshots, error contexts or inspection. Only pass data approved for the selected provider. Connect `onError` to Error Details for actionable messages and check side effects before retrying.

## HTTP boundary

All paths are relative to the configured prefix. The web middleware group handles sessions and request forgery protection. Send Accept and Content-Type application/json for API requests. Write requests use the CSRF token from the Studio page.

- GET /catalog includes `X-Aldente-Api: 1` and returns the registered node specifications keyed by versioned ID.
- GET /workspace returns a revision and workspace, both null before the first write.
- PUT /workspace stores active, open, files and releases in one atomic replace. Send the previous revision in X-Aldente-Revision after creation. HTTP 409 indicates stale state. Reload after exporting pending edits. Published versions are append-only.
- POST /runs queues a Studio snapshot. Send workflow UUID, name, document and optionally inputs, copies (1–20), next, breakpoints and exceptions. Invalid or incomplete graphs return HTTP 422. GET /runs lists active runs and recent history. Select a run by UUID to inspect or control it.
- During a pause, Studio run details include scalar previews in `inspection` and native PHP type names in `inspectionTypes`, keyed by group and field. For example, `inspectionTypes.outputs.pdf` identifies the PDF class while `inspection.outputs.pdf` describes the byte count. Scoped workflow keys receive neither values nor types.

An editable workflow may reference unavailable node types. Studio preserves their settings, connections and composition bindings. Install the matching implementations in the project and reload Studio. Schema requests and runs return HTTP 422 until every implementation is available.

A private workspace stores current saved documents, recoverable drafts, open tabs and composition versions. The workspace payload is bounded at 4 MiB and individual workflows at 256 KiB. Explicit saves replace the prior saved document. Each queued run has its own immutable graph and input snapshot. Its node implementations are loaded when a worker starts that run. PHP source editing is configured separately.

## Source map

Start at AldenteServiceProvider in src/Laravel/ for container bindings and package registration. Console contains Artisan commands. Http groups controllers and middleware, Source manages editable PHP files, and Workspace validates stored workflows and releases. The package routes live in routes/web.php.

Follow a run from [routes](routes/web.php) through [HTTP controllers](src/Laravel/Http/Controllers), [RunQueue](src/Laravel/Execution/RunQueue.php) and [Worker](src/Laravel/Execution/Worker.php). [Nodes](src/Laravel/Nodes) use Laravel [services](src/Laravel/Services) or write [results](src/Laravel/Results). The framework-independent compiler and runner live in [Graph](src/Graph).

[AldenteServer](src/Laravel/Mcp/AldenteServer.php) lists each MCP tool directly. The [tool directories](src/Laravel/Mcp/Tools) group PHP implementations by task. When upgrading an application with explicit registrations, update PHP imports to the new tool namespaces and compare published node imports with [the default registry](config/aldente.php). Tool names and workflow type IDs are unchanged.

## Development

Use PHP 8.3+, Composer, mbstring, PDO SQLite and SQLite3. Run `composer install` and `composer -d workbench install`, then `composer check`. The checks run Pint, PHPStan at maximum strictness and PHPUnit. See the [local Laravel workbench](workbench/README.md) for account setup, queues and MCP.

With sibling checkouts, run `npm ci` in aldente-app and aldente-ts, then `composer studio` here to install the connected build into the workbench. Run `composer check:all` for package checks, catalog parity and isolated Laravel integration tests.

## Source editing in Studio

Embedded applications have the code editor disabled by default. To opt in, configure `aldente.source_directory` as a dedicated, absolute directory outside public/ and define the Laravel gate `aldente.editSource` for trusted developers. The web process needs read and write access there and a PHP CLI executable for schema inspection. The directory is the source of truth for Studio nodes. Register regular application nodes separately in `aldente.nodes`. A configured directory also supports read-only deployments by omitting the gate and deploying reviewed files.

Treat edit access as permission to deploy PHP code on the server. Node execution is **not sandboxed**. Keep the editor on trusted development systems. Catalog and run access remain governed by the application's AlDente routes. Source changes take effect for all users of this host. Use a fresh request lifecycle for editing and execution, such as PHP-FPM or Artisan serve. Restart long-running PHP workers when deploying changed classes.

The editor manages one UTF-8 file per final class in the Maduser\Aldente\Nodes namespace. Use strict types and implement NodeInterface. Methods and promoted constructor dependencies are allowed. A file can contain up to 64 KiB. The editor checks the declaration and runs getSchema() against the Composer autoloader in a fresh PHP CLI process before replacing the file. Inspection has a five-second timeout and 128 MiB PHP memory limit. This process runs trusted PHP with host permissions. It does not boot Laravel. Keep schema code deterministic and independent of requests, application services and file location. The catalog also loads node classes and calls getSchema() in the host process. Constructors and execute() run only during workflow execution. Editing a file retains its type ID.

GET /sources/{ClassName} returns the source and its revision. PUT accepts source and revision (null to create). Only the editor gate permits these operations. Conflicts return 409, syntax and signature errors return 422. Source files are project-wide. Commit them to your project's version control separately from workflows.

## Error handling

The adapter defines `Maduser\Aldente\Laravel\Exceptions\StudioException` as the common interface for its exceptions. Runtime exceptions belong to `Maduser\Aldente\Graph\Exceptions`.

Studio receives HTTP 422 for invalid workflows, exceeded output limits, `InvalidWorkspace` and `InvalidSource`. Syntax errors include a `line` when available. `SourceConflict` and stale workspace revisions produce HTTP 409.

The worker reports node contract failures to Laravel and marks the run failed. Studio receives a generic error for internal failures. Keep debug output disabled in production. `composer check` runs PHPStan at `max` across the adapter, its entry points and the PHPUnit suites.

## Workers and debugging

Run `php artisan migrate` and supervise `php artisan aldente:worker` alongside the web application. The command launches each execution in a fresh CLI process and never retries a run automatically. The default Laravel authentication guard must be able to reload the user by ID. Nodes run as that user without the original HTTP request. Enforce business permissions in the node or service.

Each worker processes one run at a time, including while paused. Start additional workers for concurrency. Jobs with Queue next take priority, then submissions run in insertion order. Pausing or cancellation is cooperative at node boundaries. Neither can interrupt a blocking call or undo side effects. Before a write, arm a breakpoint on its input producer or choose Pause before execution on the writer.

The worker retains native PHP objects in memory. Restarting the process loses suspended state. The supervisor marks overdue runs failed. The defaults are 900 seconds per pause, 3600 seconds per process including pauses and 24 hours of terminal run history. Configure `pause_seconds`, `run_seconds` and `retention_hours` under `aldente`. Inspection data clears on resume and snapshots clear on termination. The database stores snapshots, inspections and explicit results encrypted with the application key.

`Preview text` displays a private inline value. `Output text` publishes text in the run results. Both pass the original text on.

## For Each in Studio

Add **For Each** from the node picker. Drag **Database Query → Rows** to **Collection**. Place the loop body below For Each. Connect **Send** to **JSON Extract → Document**, enter `/name` and wire **Text** back to **Return** at the bottom of For Each. Connect **Results** to **JSON Encode → Value** and **JSON** to **Output Text**. Queue the workflow to get one ordered JSON array.

Right-click For Each and choose **Collapse loop into composition**. Name the composition, open it to edit the body, save it to the library or choose **Expand loop** to restore inline nodes. External cables remain connected. The same workflow format supports nested loops and compositions inside the body.

Send, Index and Count drive the per-item branches. Each active Return contributes one value to Results. A returned list stays nested. Use **Flatten** to concatenate one level of typed lists. Break and Continue take active branch signals. Route handled failures to Continue to skip the failed item. Leave Return disconnected to run side effects alone. Set a breakpoint in the body to inspect each iteration. Use unique save paths when you want separate files. Reusing an exact path overwrites earlier iterations.

Hosts with an explicit node list can register `ForEachNode`, `Flatten`, `LoopBreak` and `LoopContinue` from `Maduser\Aldente\Graph\Nodes\Collections`. See the PHP runtime guide for collection contracts and execution limits.

## Branches and error handling

**Numbers → Integer** supplies a signed integer constant. Set **Value** (default 0) and connect **Result** to Compare, Select or another integer input.

Use **Flow → Select** to choose between two available values. Connect Compare to **Condition**, the replacement to **If true**, and the original value to **If false**. Both inputs must be active and share a compatible type. A disconnected Condition uses the toggle. Hosts with a published node list can register `Maduser\Aldente\Graph\Nodes\Flow\Select::class`.

For an existing host moving to 0.9, run `php artisan migrate` to add exception settings and execution traces. If you published the config, add the desired Flow and Errors classes from the package's `config/aldente.php` to your node list. Rebuild configuration caches and restart workers.

Studio accepts `exceptions` set to `never` (default), `unhandled` or `all` when queuing a run. Continuing from a break on an unhandled exception fails that run. A connected handler receives the native PHP NodeError. The private trace marks skipped nodes and routed or unhandled exceptions. Progress counts a skipped step once. The worker keeps earlier side effects.

A run that finishes after routing an exception has terminal status `completed_with_errors`. An unhandled exception or Fail Workflow ends the run as `failed`. Workflow keys receive the status and published results. The trace and inspection values are private. Review any Error Details fields before connecting them to Output text or workflow outputs. Log Error forwards the original exception to the host logger.

## Review a PDF before saving

Run `php artisan migrate` with foreign keys enabled. If your host publishes its node list, register `Maduser\Aldente\Laravel\Nodes\PreviewPdf` and `Maduser\Aldente\Laravel\Nodes\SavePdf` and rebuild cached configuration. Rebuild Studio assets and restart the worker when deploying.

Connect the renderer's `Maduser\Aldente\Graph\PdfDocument` output to **Preview PDF** and wire the preview's output to **Save PDF**. Queue manually. With **Wait for review** enabled, the worker pauses after preview. Use **Open PDF preview** in the run queue to review that run’s document even if the node is collapsed. **Continue** passes the reviewed bytes to Save PDF. **Cancel** or the inspection timeout stops downstream execution. Edits apply on the next Queue. A parallel save branch can execute before review. For unattended runs disable the wait or connect directly to Save PDF.

Preview data is encrypted in the database, capped at 16 MiB total per run and removed with run history (24 hours by default), including cancelled runs. Only the owning Studio user can fetch the preview. The private viewer renders one page at a time. Save PDF requires a `.pdf` filename and supports an optional JSON sidecar.

## Saved files and workflow recovery

Run `php artisan migrate` to create the results index. On hosts with published configuration, register the desired save nodes in `aldente.nodes`. **Save Text** accepts a string. **Save PNG** accepts a native `GdImage` and requires PHP GD in both the web and worker processes. Each returns the path relative to Laravel's private local disk. Workers and the web app must share that disk, with file locking, hard links and atomic rename available.

Save nodes write when reached, including on intermediate branches. Files remain available after cancellation, downstream failure or history expiry. Open **Saved files** for the signed-in owner's library or download from the node or run details. Workflow keys grant no access to the library.

- Choose a relative filename including its extension, for example `myfolder/mytext-<DD-MM-YYYY>.txt`. The base is `aldente/results/{owner}/`. Use `YYYY`, `MM`, `DD`, `HH`, `mm`, `ss` inside angle brackets for the worker's current application time, or `<UUID>` for a fresh identifier per save.
- Identical paths overwrite. No suffix or extension is added. The footer and Queue options check the current target before execution. This is advisory. A queued run can cross midnight or another writer can finish first. Only the latest write retains a download link.
- **Workflow** defaults to **Off**. **JSON sidecar** writes `report.aldente.json` alongside `report.txt`. The suffix is reserved. Give files with sidecars distinct stems. Turning recovery off removes the previous sidecar on replacement. **Embed in PNG** writes a PNG tEXt chunk with keyword `aldente.workflow`.
- Recovery includes the queued document and supplied run inputs in plain text. These can contain sensitive information. Keep recovery off for files you share. Use **Open workflow** or import the JSON or original PNG to create a draft. Input overrides appear in Queue options for this session. Compatible node implementations must still be installed.

## Remote API

In a host app define the `aldente.issueKey` gate for trusted workflow owners. In Studio save a workflow, open **Workflow interface**, expose public fields and save again. Create a key and copy it immediately. Creating a replacement invalidates the previous key. The key grants access to the latest saved version of that workflow and the runs submitted under that key. It cannot edit source, read private previews, inspect node values or submit arbitrary graph documents. Use HTTPS and keep keys on the calling server.

The routes below are relative to `/aldente/api` with the default prefix. Send `Authorization: Bearer <key>` and `Accept: application/json`. POST bodies use JSON.

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/workflows` | Discover the authorized workflow ID |
| GET | `/workflows/{id}/schema` | Read public fields, types, defaults and control constraints |
| POST | `/workflows/{id}/runs` | Submit `{"inputs":{"message":"Hello"}}` and receive HTTP 202 with the run ID |
| GET | `/runs/{id}` | Read status, progress, errors and published results |
| GET | `/runs/{id}/outputs` | Read the result list, keyed by each record's `id` |
| GET | `/runs/{id}/events` | Stream `run` status events with `Accept: text/event-stream`. Reconnect after 15 seconds or on resume |
| POST | `/runs/{id}/pause`, `/resume`, `/step`, `/cancel` | Control this execution. An invalid transition returns 409 |

Pass an empty object for a workflow with no external inputs. External input values are JSON scalars. Use native PHP object connections inside the workflow. A completed run may have zero published outputs. Inactive branches omit their results. Poll until `completed`, `completed_with_errors`, `cancelled` or `failed`. A paused run waits for resume, step, cancellation or expiry. Every submission creates a distinct run, even if the previous client request timed out.


## Laravel MCP

AlDente uses Laravel MCP over HTTP. The route is disabled by default. In a host with a bearer guard configure config/aldente.php with the guard and any additional authorization middleware.

~~~php
'mcp_middleware' => ['auth:sanctum', 'throttle:60,1'],
~~~

Define Laravel gates in the host provider. For example, in a Sanctum app with a dedicated useAlDente permission, require the host permission and a scoped personal access token for each capability. Use the same user model as Studio. This example assumes Sanctum is already installed.

~~~php
foreach (\Maduser\Aldente\Laravel\Mcp\Ability::cases() as $ability) {
    Gate::define($ability, static fn (User $user): bool =>
        $user->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken
        && $user->tokenCan($ability->tokenScope())
        && $user->can('useAlDente')
    );
}
~~~

| Gate | Access |
| --- | --- |
| aldente.mcp | Required for all calls. Reads the caller's workspace, inspection data, traces and results. |
| aldente.mcpWrite | Save workflows and publish compositions. |
| aldente.mcpRun | Queue and control runs. Also required for test_node. |
| aldente.mcpSource | Read and deploy PHP. Also requires aldente.editSource and the private source_directory. |
| aldente.mcpDelete | Additional grant for workflow or source deletion. |

**Grant source access only to trusted developers.** PHP validation executes code with host privileges. All users share the installed catalog. Use a fresh PHP request process for source changes. Run the normal AlDente worker and ensure it can resolve the same user. Apply application access restrictions to MCP middleware separately from browser middleware. Keep tokens out of URLs and workflows.

Rebuild cached configuration and routes after changes. Connect a streamable HTTP MCP client to /aldente/mcp under your configured prefix with the host bearer token over HTTPS. Studio workflow keys are scoped to the workflow REST API. Check tools/list and call discover and get_documentation with topic overview. Tool visibility follows the caller's gates.

Studio registers 27 tools directly. Call `discover` for the names and descriptions available to the caller. Request `get_documentation` with `{"topic":"tools.list_workflows"}` to see the schema and example. To list workflows, pass `{"name":"list_workflows","arguments":{"offset":0}}` as the params of `tools/call`. Each tool takes its own arguments.

The [handbook](resources/mcp/overview.md) covers [Studio](resources/mcp/studio.md), [backend](resources/mcp/backend.md), [node development](resources/mcp/nodes.lifecycle.md), [workflow editing](resources/mcp/workflows.editing.md) and [error recovery](resources/mcp/troubleshooting.md). The package tests run documented tools in an isolated Laravel host.

### Register individual tools in a Laravel MCP server

Each class under `Maduser\Aldente\Laravel\Mcp\Tools` extends Laravel's `Tool` through `AldenteTool`. A host can register individual tools on its own authenticated server using the same gates.

~~~php
use Laravel\Mcp\Server;
use Maduser\Aldente\Laravel\Mcp\Tools\Workflows\ListWorkflows;
use Maduser\Aldente\Laravel\Mcp\Tools\Workflows\ReadWorkflow;

final class WorkflowReader extends Server
{
    protected array $tools = [ListWorkflows::class, ReadWorkflow::class];
}
~~~

To add a tool to Studio, extend `AldenteTool`, define `schema()`, `outputSchema()` and the protected `execute()` method, declare additional abilities and set the side-effect hints. Register its class in `AldenteServer::TOOLS` and add a tested example to `resources/mcp/examples.json`. The handbook reads the schemas from the tool.

## Optional Studio execution traces

Enable **Trace execution** before queuing to inspect routing. The Studio submission accepts a boolean `capture`, off by default. The worker publishes at pauses and completion. Configure the worker and web app with the same cache store and encryption key. Process-local array caches cannot share traces. Cache entries are encrypted and expire 15 minutes after publication. Cache failure is reported without replaying a run.

Connected inputs and outputs can contain sensitive data. Strings are clipped after 160 characters. Objects expose only their type. An inspection stops at 512 events or 128 KiB of encoded events, whichever comes first. The queue marks incomplete traces. The owner can access the capture through Studio run details. Scoped workflow keys and MCP do not receive captures. Trace data does not create a saved result or change the retention of explicit output nodes.

## License

[MIT](LICENSE) © 2026 Julien Duseyau
