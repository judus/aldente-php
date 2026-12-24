# Import the December SQLite workbench

This one-time conversion is for the original local workbench with default paths, completed runs and file or sidecar results. Use a trusted source. Embedded PNG data needs separate conversion. The importer rejects existing target state.

Install PHP dependencies with `composer install` and `composer -d workbench install`. Leave the target uninitialized. Stop writes on the source and check there are no active runs. Run from the PHP repository root.

```sh
python3 tools/migrations/import_werft.py /absolute/path/to/standalone --check
python3 tools/migrations/import_werft.py /absolute/path/to/standalone
composer studio
```

The script stages a fresh schema and copies account data, workspaces, run history, tokens, application key, local database, node files and registered results. It remaps ownership, user namespaces, token abilities and file references. The source remains intact. Local PHP imports change to Maduser namespaces. User text, external scripts and business logic stay unchanged. Review custom integrations independently. Browser preferences and the isolated poster example’s IndexedDB stay in the old browser namespace.

Point local services and MCP clients at the new installation. Use the AlDente URL and token file shown in the [workbench guide](../../workbench/README.md).
