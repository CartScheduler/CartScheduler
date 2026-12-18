---
paths:
  - '{app/**,routes/**,config/**,database/**,resources/views/**,bootstrap/**,ray.php,composer.json}'
---

# Debugging

## Ray and other debug calls never reach production
spatie/laravel-ray is a dev dependency, and production installs use composer install --no-dev, so a ray() call left in the code fails there. tests/Unit/DebugCallsTest.php fails on ray(), rd(), dd(), dump() or var_dump() in app classes and in routes, config, database, views and bootstrap; .githooks/pre-commit runs the same check (pattern in .githooks/debug-call-pattern.txt) and Composer sets core.hooksPath to .githooks on development installs if no hooks path is set. ray.php takes precedence over the package's own default, so it must only enable Ray locally (RAY_ENABLED, else APP_ENV=local); it is excluded from the release zip.
