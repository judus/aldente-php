# Werft Graph for Laravel

Install the Composer packages in an existing Laravel 13 application (PHP 8.3+, web session authentication). The private distribution includes built Studio assets, migrations, configuration, CLI commands and the shared PHP runtime. No additional Node service runs on the host.

## Install from local bundles

Run `composer bundle` in the sibling standalone project to build both packages. Use an absolute path to the resulting artifact directory in the host project.

```sh
composer config repositories.werft artifact /absolute/path/to/standalone/dist
composer require werft/graph-laravel:^0.6
php artisan werft:install
```

Composer's artifact repository needs ext-zip. For production deployment make the same artifacts available to Composer, run the normal migration step and rebuild application caches. The installer publishes config/werft.php without overwriting local changes and migrates only the Werft table. Composer discovery registers the service provider automatically.

Open /werft after signing in. Configure a nonempty route prefix, middleware and allowed node classes in config/werft.php. Default access covers **all authenticated users**. Add your host authorization middleware to restrict use. Every registered node can be executed with user-controlled inputs. Only register trusted operations and enforce domain authorization inside each service. Workspace ownership is scoped to the authenticated model class and identifier. Use globally unique identities for a shared database.

## Define nodes

Run `php artisan make:werft-node Orders/CalculateDiscount` and edit the class under app/Werft/Nodes. Register it explicitly in the nodes list in config/werft.php. Laravel resolves constructor dependencies. Only register classes trusted to run for authorized users.

Implement `NodeInterface` with a pure static `getSchema(): NodeSchema` and `execute(ExecutionContextInterface $context): array`. The schema declares input sockets, controls and outputs. Read validated values with typed getters such as `$context->getString('text')` and return an array keyed by output name. The generated field can be edited locally or wired to a string output. The graph-php README covers reusable UI factories, object sockets and terminal previews. The framework validates graph structure and literals before execution and each computed value before the receiving node runs. Keep authorization and business rules in the handler.

Use snake_case IDs and a positive version. Studio keys combine both (for example, repeat_text_v1). Changing the schema may invalidate saved workflows or published compositions. Refresh Studio after changing the catalog outside the editor.

## HTTP boundary

All paths are relative to the configured prefix. The web middleware group handles sessions and request forgery protection. Send Accept and Content-Type application/json for API requests. Write requests use the CSRF token from the Studio page.

- GET /catalog returns the registered node specifications keyed by versioned ID.
- GET /workspace returns a revision and workspace, both null before the first write.
- PUT /workspace stores active, open, files and releases in one atomic replace. Send the previous revision in X-Werft-Revision after creation. HTTP 409 indicates stale state. Reload after exporting pending edits. Published versions are append-only.
- POST /runs takes a format 1 graph and returns one record per unwired output with expanded node/output path, title and scalar value or preview. Invalid or incomplete graphs return HTTP 422. Runs are synchronous. A timeout does not imply rollback.

A private workspace stores current saved documents, recoverable drafts, open tabs and composition versions. The workspace payload is bounded at 4 MiB and individual workflows at 256 KiB. Explicit saves replace the prior saved document. Workflow storage has no shared editing, revision archive or worker queue. PHP source editing is configured separately.

## Source map

Start at WerftServiceProvider in src/ for container bindings and package registration. Console contains Artisan commands. Http groups controllers and middleware, Source manages editable PHP files, and Workspace validates stored workflows and releases. The package routes live in routes/web.php.

## Development

Keep the graph-php checkout alongside this package. Run `composer install` and `composer check`. The browser build is provided by `npm --prefix ../demo run build:laravel` for local path installations. Run the full workspace checks from standalone.

## Source editing in Studio

Embedded applications have the code editor disabled by default. To opt in, configure `werft.source_directory` as a dedicated, absolute directory outside public/ and define the Laravel gate `werft.editSource` for trusted developers. The web process needs read and write access there and a PHP CLI executable for schema inspection. The directory is the source of truth for Studio nodes. Register regular application nodes separately in `werft.nodes`. A configured directory also supports read-only deployments by omitting the gate and deploying reviewed files.

Treat edit access as permission to deploy PHP code on the server. Node execution is **not sandboxed**. Keep the editor on trusted development systems. Catalog and run access remain governed by the application's Werft routes. Source changes take effect for all users of this host. Use a fresh request lifecycle for editing and execution, such as PHP-FPM or Artisan serve. Restart long-running PHP workers when deploying changed classes.

The editor manages one UTF-8 file per final class in the Werft\Nodes namespace. Use strict types and implement NodeInterface. Methods and promoted constructor dependencies are allowed. A file can contain up to 64 KiB. The editor checks the declaration and runs getSchema() against the Composer autoloader in a fresh PHP CLI process before replacing the file. Inspection has a five-second timeout and 128 MiB PHP memory limit. This process runs trusted PHP with host permissions. It does not boot Laravel. Keep schema code deterministic and independent of requests, application services and file location. The catalog also loads node classes and calls getSchema() in the host process. Constructors and execute() run only during workflow execution. Editing a file retains its type ID.

GET /sources/{ClassName} returns the source and its revision. PUT accepts source and revision (null to create). Only the editor gate permits these operations. Conflicts return 409, syntax and signature errors return 422. Source files are project-wide. Commit them to your project's version control separately from workflows.

## Error handling

The adapter defines `Werft\Laravel\Exceptions\StudioException` as the common interface for its exceptions. Runtime exceptions belong to `Werft\Graph\Exceptions`.

Studio receives HTTP 422 for invalid workflows, exceeded output limits, `InvalidWorkspace` and `InvalidSource`. Syntax errors include a `line` when available. `SourceConflict` and stale workspace revisions produce HTTP 409.

Node contract violations such as `InvalidNodeOutput`, host configuration errors, storage failures and corrupt stored workspaces reach Laravel's exception handler. Keep debug output disabled in production. `composer check` runs PHPStan at `max` across the adapter, its entry points and the PHPUnit suites.
