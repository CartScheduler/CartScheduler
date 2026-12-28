# Setting up deployment

How to prepare your computer and a server so that Cart Scheduler can be deployed. You do this once per site. To release
and deploy a version afterwards, see [Deploying a release](deploying.md).

These directions assume you understand hosting, databases and the command line.

Releases are deployed with [Deployer](https://deployer.org) (v8), run from your own computer over SSH. Each deployment
downloads a GitHub release's `release.zip`, installs the Composer dependencies pinned in `composer.lock`, migrates the
database and then switches the site over in one step. The previous release stays on disk, so a broken deployment can be
rolled back in seconds.

On the server, each site ends up looking like this:

```
~/cartapp/
  releases/41/  42/  43/        ← the 5 most recent releases
  shared/.env                   ← your configuration, shared by every release
  shared/storage/               ← uploads, logs and cache, shared by every release
  current -> releases/43        ← the live release; the web server serves current/public
```

Each release also keeps the front-end assets of the releases before it, so volunteers with an older page still open
(or cached) keep working after an update.

## Requirements

- **Server:** PHP 8.3 or higher, SSH access, and the `curl` and `unzip` commands. Composer is not required; Deployer
  downloads it if it's missing.
- **Database:** MariaDB 11.4 is recommended, for its performance. MySQL 8.0 is also supported. Every change is tested on
  both. Keep `DB_CONNECTION=mysql` in the site's `.env` for either one.
- **Your computer:** a copy of this repository, PHP 8.3 or higher, and Composer. Install Deployer with:
    ```bash
    composer global require deployer/deployer:^8
    ```

Run every `dep` command from the root of this repository, on an up-to-date `master`.

## 1. Describe your sites

Copy `hosts.yml.example` to `hosts.yml` (it is git-ignored) and add an entry per site. Each site needs SSH key access
for its account, a `deploy_path`, and an `env` label of `staging` or `prod`:

```yaml
hosts:
  my-site:
    hostname: server1.example.org
    remote_user: myaccount
    deploy_path: ~/cartapp
    labels:
      env: prod
```

> [!IMPORTANT]
> On cPanel, the default `php` command is often not PHP 8.3. Add `bin/php: /opt/cpanel/ea-php83/root/usr/bin/php`
> (or the path for your version) to the host so that Composer and Artisan use the right PHP.

If the site already runs Cart Scheduler, go to [Moving an existing site to Deployer](#moving-an-existing-site-to-deployer)
now. The steps below are for a new site.

## 2. Point the website at `current/public`

The web server must serve `~/cartapp/current/public`.

- **Addon domain or subdomain:** set the domain's document root to `cartapp/current/public`.
- **Main cPanel domain, or any document root you can't change:** add `webroot` to the host in `hosts.yml`, set to
  the directory the web server already serves:
    ```yaml
        webroot: ~/public_html
    ```
  Every deployment keeps that path as a symlink to `current/public`, and `dep rollback` moves it too. If it's still a
  real directory, the deployment stops before changing anything. Move the directory aside first:
    ```bash
    mv ~/public_html ~/public_html.bak
    ```

## 3. Create the configuration

Create the directory structure, then upload `.env.example` as the shared `.env` and edit it:

```bash
dep deploy:setup my-site
scp .env.example myaccount@server1.example.org:~/cartapp/shared/.env
```

In `shared/.env`, set at least these:

- **`APP_URL`:** the site's real address. Requests for any address other than this one or its subdomains are refused
  with a 400 error.
- **`FORCE_HTTPS=true`** if the site is served over HTTPS.
- **The other `APP_*` values, `DB_*` and `MAIL_*`.**
- **`QUEUE_CONNECTION=database`.**

`APP_KEY` needs a random key, which you can generate with:

```bash
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
```

On cPanel, sendmail usually works for mail:

```dotenv
MAIL_MAILER=sendmail
MAIL_HOST=localhost
```

## 4. Deploy for the first time

Pick a version from the [releases page](https://github.com/CartScheduler/CartScheduler/releases) and deploy it:

```bash
dep deploy my-site --tag=<version>
```

## 5. Finish setting up the site

1. Set up a cron job to run the scheduler every minute. On cPanel, replace `php` with the PHP path from step 1:
    ```bash
    * * * * * cd ~/cartapp/current && php artisan schedule:run >> /dev/null 2>&1
    ```
1. All emails are sent from the queue. The scheduler cron above also starts a queue worker every minute, so cPanel
    and other cron-only hosts need nothing else. Don't add a separate `queue:work` cron as well.
    If Supervisor (or Forge, systemd) runs a permanent worker instead, set `CA_RUN_QUEUE_WORKER_FROM_SCHEDULER=false`;
    each deployment restarts it automatically.
    **Admin → Queue** shows whether the scheduler and worker are running, and lets you retry failed jobs.
    **Admin → Notifications** lists every email sent.
1. Create the admin user. Note, this can only be run once. Use `dep ssh my-site`, then:
    ```bash
    php artisan cart-scheduler:create-user "<name>" <email> <phone> <gender> [<password>]
    ```
1. Navigate to the site and login with the admin user you just created.

## Moving an existing site to Deployer

Use this for sites that were installed by hand or update themselves from **Admin → Settings**, which includes every v3
site not yet on Deployer. Move the site first, on the version it already runs, and upgrade it to v4 afterwards as a
separate deployment.

Use a new `deploy_path` that isn't the old installation's directory, such as `~/cartapp` alongside `~/smpw_app`.
The old installation then keeps serving the site until the switch, and switching back is one command.

1. Back up the database.
1. Add the site to `hosts.yml` (step 1 above). If it needs `webroot`, leave that out for now so the old installation
    stays live.
1. Run `dep deploy:setup my-site`.
1. Copy the existing `.env` to `~/cartapp/shared/.env`, and the existing `storage` directory to
    `~/cartapp/shared/storage`.
1. Deploy the version the site is already running: `dep deploy my-site --tag=<version>`. Using the same version
    means no migrations run while the old installation is still live.
1. Switch the website over:
    - **With `webroot`:** move the old symlink or directory aside (`mv ~/public_html ~/public_html.bak`), add
      `webroot` to the host, and deploy the same version again.
    - **Otherwise:** change the domain's document root to `cartapp/current/public`.
1. Change the cron job's path (step 5 above).
1. To switch back, point the web root at the old installation again, for example
    `rm ~/public_html && mv ~/public_html.bak ~/public_html`, and restore the cron job.
1. Once the site is working, delete the old installation directory and the `.bak`.

> [!WARNING]
> v3 still shows its own software update form in **Admin → Settings**. Don't use it once the site is on Deployer: it
> replaces files inside the live release, so a rollback no longer returns to a known version.
