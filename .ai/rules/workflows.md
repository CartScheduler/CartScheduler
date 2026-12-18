---
paths:
  - '{package.json,package-lock.json,.npmrc,.github/workflows/**}'
---

# Workflows

## Install npm packages with npm 12, which enforces .npmrc
.npmrc sets allow-scripts=none, min-release-age=3 and allow-git/remote/file=none. npm 10, which ships with Node 22 (.nvmrc), ignores all of them, so every workflow installs npm 12.2.3 before npm ci; keep that step in any new job. Locally use npm 12 too (Sail installs the latest npm). Run it as a global install, not via npx: npx passes the project's .npmrc on as environment variables, which npm 12 rejects as a CLI --allow-scripts (EALLOWSCRIPTS). npm 10's audit fix also crashes on this lock file (null edgesOut in loadPeerSet). esbuild and @parcel/watcher install scripts are blocked by design; the build and tests pass without them.
