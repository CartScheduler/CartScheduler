# Deploying a release

How to release a version and put it on your sites. Each site must be set up first: see
[Setting up deployment](deployment-setup.md). For which branch to release from, see
[Branches and releases](../README.md#branches-and-releases).

Sites are deployed from GitHub releases, so staging needs one too. Release an alpha (`v4.1.0a`) for staging and test
it. Once you're happy, release the same commit as a beta (`v4.1.0b`) and deploy that to beta, then to the other sites.
Run every `dep` command from the root of this repository. The examples use `my-staging-site`, `my-beta-site` and `my-site`;
replace them with the names in your `hosts.yml`.

> [!IMPORTANT]
> Always name the version with `--tag`. Without it, Deployer picks the newest stable release, which is still an old v2
> version because v3 and v4 have only been released as betas. `--pre` picks the newest release of any major version, so
> it can choose a v3 fix for a v4 site, or an unfinished v5 for a v4 site.

## 1. Release an alpha

Check that CI has passed on the branch, then tag it. v4 is released from the `v4` branch, and v5 from `master`:

```bash
git switch v4 && git pull
git tag -a v4.1.0a -m "v4.1.0a"
git push origin v4.1.0a
```

GitHub Actions runs the tests, builds `release.zip` and publishes it as a pre-release on the
[releases page](https://github.com/CartScheduler/CartScheduler/releases). Wait for it to appear before deploying.

> [!WARNING]
> End every test version in a single `a` or `b`. v3 sites that still update themselves take any other ending, such as
> `v4.1.0rc1` or `v4.1.0a2`, for a stable release and offer it to their admins. GitHub also marks `v4.1.0a2` as stable.

## 2. Check each site's configuration

Compare the site's `~/cartapp/shared/.env` with `.env.example` for new settings. When moving to a version after
`v4.0.0b` for the first time, check these:

- **`APP_URL`** must be the site's real address. Requests for any address other than this one or its subdomains are
  refused with a 400 error.
- **`FORCE_HTTPS=true`** if the site is served over HTTPS.
- **`QUEUE_CONNECTION=database`**, so that emails are sent from the queue.

## 3. Back up the database

A deployment can change the database, and a rollback does not reverse that. Back it up with your host's backup tool,
phpMyAdmin or `mysqldump` before deploying to any site whose data matters.

## 4. Deploy to staging and test

```bash
dep deploy my-staging-site --tag=v4.1.0a
```

Deployer shows the version and the sites, and asks for confirmation before changing anything. Afterwards, check that:

- **Admin → Settings** shows the new version.
- You can sign in, and the dashboard calendar loads.
- A volunteer can reserve a shift and leave it again.
- **Admin → Queue** shows the scheduler and worker running, and **Admin → Notifications** shows emails being sent.
- `~/cartapp/shared/storage/logs/laravel.log` has no new errors.

If something needs fixing, merge the fix and start again with the next number, such as `v4.1.1a`. Don't move or reuse a
tag that has been released.

## 5. Release the beta and deploy it

Tag the commit that you tested on staging, not whatever is on the branch by now:

```bash
git tag -a v4.1.0b -m "v4.1.0b" "v4.1.0a^{commit}"
git push origin v4.1.0b
```

Once the release appears, deploy it to beta, then to the other sites, and repeat the checks on each:

```bash
dep deploy my-beta-site --tag=v4.1.0b
dep deploy my-site --tag=v4.1.0b
```

`dep deploy env=prod --tag=…` deploys to every site labelled `prod` at once. Only use it when all of them run the same
major version.

## If something goes wrong

```bash
dep rollback my-site   # switch back to the previous release
dep releases my-site   # list the deployed releases and their versions
dep ssh my-site        # open a shell in the live release
```

`dep rollback` doesn't reverse database migrations. If the older version can't work with the changed database, restore
the backup too.

Deployer refuses to install a version older than the one already installed. Use `dep rollback` for that, or pass
`--allow-downgrade`.

- If you have a server issue (eg 500 error), review the log file at `~/cartapp/shared/storage/logs/laravel.log`.
- If every page shows a 400 error, `APP_URL` doesn't match the site's address. Correct it in `shared/.env`, then run
  `php artisan optimize` from `dep ssh`.
- If something isn't working, it's likely because 'something' has been cached. From `dep ssh`, run
  `php artisan optimize:clear`.
- If you have this issue: `Your serialized closure might have been modified or it's unsafe to be unserialized`, run
  `php artisan route:clear`.
- To reinstall a release, including all of its Composer dependencies, deploy the same version again.

## Sites that still run v3

v3 sites that aren't on Deployer update themselves from **Admin → Settings**.

> [!WARNING]
> With **Check for Beta updates** ticked, that form offers the newest release of any major version, so it offers v4 to a
> v3 site. Once v4 has a stable release, it's offered without ticking the box too. Don't use the form to move to v4,
> which no longer contains the updater:
> [move the site to Deployer](deployment-setup.md#moving-an-existing-site-to-deployer) first, then deploy v4.
