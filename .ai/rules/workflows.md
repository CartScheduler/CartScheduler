---
paths:
  - '{package.json,package-lock.json,.npmrc,.github/workflows/**}'
---

# Workflows

## Install npm packages with npm 12, which enforces .npmrc
.npmrc sets allow-scripts=none, min-release-age=3 and allow-git/remote/file=none. npm 10, which ships with Node 22 (.nvmrc), ignores all of them, so every workflow installs npm 12.2.3 before npm ci; keep that step in any new job. Locally use npm 12 too (Sail installs the latest npm). Run it as a global install, not via npx: npx passes the project's .npmrc on as environment variables, which npm 12 rejects as a CLI --allow-scripts (EALLOWSCRIPTS). npm 10's audit fix also crashes on this lock file (null edgesOut in loadPeerSet). esbuild and @parcel/watcher install scripts are blocked by design; the build and tests pass without them.

## Tests run on MariaDB and MySQL, behind one required check
Live sites run MariaDB 11.4, which we recommend for performance; MySQL 8.0 is also supported. test.yml runs Pest on both, so new SQL must work on both. Branch protection on master requires a check called exactly "run-tests / laravel-tests". That is the last job in test.yml, which passes only if every database job passed. Don't rename it, turn it into a matrix or drop its `if: always()`: a renamed check blocks every PR, and a skipped one counts as passed.
