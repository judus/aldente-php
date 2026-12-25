# AlDente PHP

Ship one Composer package with Laravel as its supported host. Keep Graph and UI
independent of Laravel. Keep workbench data, credentials, local nodes and generated
Studio assets out of Git and releases.

Install root and workbench dependencies. Run `composer check`. For integration
changes install the matching App with `composer studio` and run the App's
`npm run check:php`. CI installs the published assets pinned in `studio.lock.json`.

## Changes and releases

Branch from current `origin/main`, commit focused changes and open a PR into `main`.
Wait for the Release workflow's `check` job. Use GitHub SSH for workflow changes.
Merge or publish only with authorization. Ordinary merges run checks only.

When a release is requested, run **Actions → Release** on `main`. Select patch, minor
or major. Preview is on by default. Turn it off to open a version PR. Approve the
check run if prompted. Review the diff and wait for a green check. Merging that
PR publishes the version. Keep `main` clear until publication is verified.

Never move a tag or overwrite a published version. For a partial release, inspect
the registry and tag, then rerun the failed job on the same commit. Verify the
GitHub release and registry before updating consumers.

Packagist indexes the Git tag. Keep the root Composer version implicit. The
release PR updates the workbench path version, constraint and lockfile. Verify
Packagist resolves the tagged commit. Check the GitHub hook if indexing stalls.

**Update AlDente dependencies** checks every six hours and can be run manually
on `main`. Manual runs default to preview. Review generated PRs, approve the
check run if prompted and wait for CI. Never auto-merge. Keep the shared
`judus/aldente-app` automation pinned to a reviewed commit.

Editor updates change `studio.lock.json`. Review API changes explicitly.
Coordinate catalog changes with `aldente-ts` and run its `npm run check:php`.
