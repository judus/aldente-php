# AlDente PHP

Follow the general coding guide. Commit local milestones on main. Do not publish.
Ship one Composer package with Laravel as its supported host. Keep Graph and UI independent of Laravel. The workbench is an installation of the package. Its user data, credentials and nodes never belong in Git or releases.
Run composer check after installing root and workbench dependencies. Use composer studio to install a matching build, then run the frontend's npm run check:php for integration changes. Install generated Studio assets in the host application and keep them out of Git.
