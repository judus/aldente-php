# Werft Graph for Laravel

Install the Composer packages in an existing Laravel 13 application (PHP 8.3+, web session authentication). The private distribution includes built Studio assets, migrations, configuration, CLI commands and the shared PHP runtime. No additional Node service runs on the host.

## Install from local bundles

Run `composer bundle` in the sibling standalone project to build both packages. Use an absolute path to the resulting artifact directory in the host project.

```sh
composer config repositories.werft artifact /absolute/path/to/standalone/dist
composer require werft/graph-laravel:^0.1
php artisan werft:install
```

Composer's artifact repository needs ext-zip. For production deployment make the same artifacts available to Composer, run the normal migration step and rebuild application caches. The installer publishes config/werft.php without overwriting local changes and migrates only the Werft table. Composer discovery registers the service provider automatically.

Open /werft after signing in. Configure a nonempty route prefix, middleware and allowed node classes in config/werft.php. Default access covers **all authenticated users**. Add your host authorization middleware to restrict use. Every registered node can be executed with user-controlled inputs. Only register trusted operations and enforce domain authorization inside each service. Workspace ownership is scoped to the authenticated model class and identifier. Use globally unique identities for a shared database.

## Define nodes

Run `php artisan make:werft-node Orders/CalculateDiscount` and register the generated class in the nodes list. Edit the source in app/Werft/Nodes. Constructor dependencies are resolved through Laravel. Required parameters of __invoke become input sockets. Optional parameters with defaults become controls. Return a single string, bool or signed 32-bit integer. IDs end in _v1, _v2 and so on. Publish breaking changes under new IDs and retain registered handlers for documents that reference them. Refresh Studio after changing the catalog.

## HTTP boundary

All paths are relative to the configured prefix. The web middleware group handles sessions and request forgery protection. Send Accept and Content-Type application/json for API requests. Write requests use the CSRF token from the Studio page.

- GET /catalog returns the registered node specifications keyed by versioned ID.
- GET /workspace returns a revision and workspace, both null before the first write.
- PUT /workspace stores active, open, files and releases in one atomic replace. Send the previous revision in X-Werft-Revision after creation. HTTP 409 indicates stale state. Reload after exporting pending edits. Published versions are append-only.
- POST /runs takes a format 1 graph and returns terminal values with node IDs and titles. Invalid or incomplete graphs return HTTP 422. Runs are synchronous. A timeout does not imply rollback.

A private workspace stores current saved documents, recoverable drafts, open tabs and composition versions. The workspace payload is bounded at 4 MiB and individual workflows at 256 KiB. Explicit saves replace the prior saved document. No shared editing, revision archive, code upload or worker queue is enabled.

## Development

Keep the graph-php checkout alongside this package. Run `composer install` and `composer check`. The browser build is provided by `npm --prefix ../demo run build:laravel` for local path installations. Run the full workspace checks from standalone.
