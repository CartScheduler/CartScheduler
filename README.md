# Cart Scheduler

***

# Please Note, these directions assume you are a developer and understand advanced concepts such as hosting, setting up a database, and using the command line. If these concepts are foreign to you, please find someone who can help you.

***

## Deployment

Releases are deployed to each site over SSH with [Deployer](https://deployer.org):

- **[Setting up deployment](docs/deployment-setup.md):** prepare your computer and a server. Do this once per site.
- **[Deploying a release](docs/deploying.md):** tag a version, deploy it to staging and then beta, and roll it back.

MariaDB 11.4 is the recommended database. MySQL 8.0 is also supported. See the full
[requirements](docs/deployment-setup.md#requirements).

## Development

This section is for development only and is not required to run the application on a live server.

### Branches and releases

- **`master`** is always the next major version, which is v5 for now. All new work branches off `master`, and its
  pull requests target `master`. Releases of that version are tagged on `master`.
- **`vX`** (`v4` and `v3`) is the maintenance branch of an older major version. It only receives fixes, and that
  version's releases are tagged on it. Maintain one only while sites still run that version. **v4 is the version to
  deploy to sites until v5 is ready.**

**Starting the next major version:** create a maintenance branch from `master` for the current version (for example
`v5`), and push it. From then on, `master` is the version after it (v6). Then update the version numbers in this section
and in [Deploying a release](docs/deploying.md).

**Fixing an older version (backporting):** fix it on `master` first, so that the next version can't lose the fix. Then
copy the commit to the older version and open a pull request that targets its branch:

```bash
git fetch origin
git switch -c fix/my-fix-v4 origin/v4
git cherry-pick -x <commit>   # -x records which commit it came from
```

If the problem doesn't exist on `master`, branch off `v4` and fix it there directly. Never merge `master` into a
maintenance branch, as that would bring the newer version with it.

Release tags follow the version and its stage. The release workflow marks alphas, betas and release candidates as
GitHub pre-releases automatically:

| Stage             | Tag example | GitHub release |
|-------------------|-------------|----------------|
| Alpha (staging)   | `v4.0.0a`   | Pre-release    |
| Beta              | `v4.0.0b`   | Pre-release    |
| Release candidate | `v4.0.0rc1` | Pre-release    |
| Stable            | `v4.0.0`    | Latest         |

Don't use release candidates while any v3 site still updates itself from **Admin → Settings**: those sites take them for
stable releases.

v3 was only released as betas and has no stable release. v4 is the next stable version.

### Vue Devtools

Vue devtools is enabled in development. You can configure the 'component inspector' to open the respective component
in your editor by setting the `LAUNCH_EDITOR` [environment variable](https://github.com/yyx990803/launch-editor?tab=readme-ov-file#custom-editor-support):

```env
LAUNCH_EDITOR=
```

### TypeScript
This project is now using TypeScript with Vue.

### Frontend Packages Size
To ensure the project doesn't get out of control, utilise `npx vite-bundle-visualizer` to visualise the size of the
frontend packages and see if there's anything that can be removed. 

### Ziggy
For synchronicity between Laravel Routes and Vue, we use [Ziggy](https://github.com/tighten/ziggy).

The Ziggy types can be generated via the composer script called `ziggy`:
#### Laravel Sail:
```bash
sail composer ziggy
```
#### CLI:
```bash
php composer ziggy
```


### Email Testing

For development, `.env.example` points at [Mailpit](https://github.com/axllent/mailpit) (`MAIL_HOST=mailpit`, port `1025`).
Open http://localhost:8025 to inspect captured mail. Production should override these (e.g. SES).

Local development can set `QUEUE_CONNECTION=sync` to run jobs inline, without a worker. Shift changes are then logged
straight away instead of once they have settled for 10 minutes.

### Notes:

- If the link to `/storage/example-user-import.xlsx` isn't working (found on the admin, import users page), make sure
  the symlink has been created. Run `php artisan storage:link` to create the symlink.

## TODO:

- [ ] Add support for an arbitrary in the report comments. Should be configurable in the admin.
- [ ] Add Content Security Policy (CSP)
- [ ] If admin enters a wrong email address and it generates a \Symfony\Component\Mailer\Exception\UnexpectedResponseException, send a notification to the admin
- [ ] If a user sets their availability to being not available but admin has assigned them a shift before the shift is released, notify the admin. If the shift is released, notify the volunteer.
- [ ] Add flag to highlight a shift hasn't opened yet
- [ ] Make locations and shifts sortable
- [ ] Add selected dates to the shifts, so rather than entering a range, admin can enter individual dates
- [ ] Facility to detect if a volunteer's 'availability' conflicts with a shift
- [ ] Facility to detect if a shift lost a volunteer after removing themselves - and causing the shift to be closed
- [ ] Test that if a shifts can't be defined at the same day/time unless there is a start and end date that doesn't
  overlap
- [ ] Improve the reports table
- [ ] Make publication reporting optional
- Reports:
    - [ ] Make reporting of literature optional
    - [ ] Feature to disable the reporting feature
    - [ ] Show restricted volunteers
    - [ ] Show who has outstanding reports
- [x] Temporary volunteer
- [x] Implement feature for admin to remove a user from a shift in addition to moving them to another shift
    - [ ] Create relationships between users so admin can assign user and their relationship to a shift
- [ ] Allow users to book another user onto a shift
- [ ] Support dark mode for toast notifications
- [ ] Test that disabled users are removed from future shifts
- [ ] Test that if a disabled shift is re-enabled, it doesn't conflict with existing shifts
- [ ] Feature to flag shifts as not self-bookable
- [ ] Content pages feature
- [ ] Day overseer feature
- [ ] User tags feature
- [ ] Notifications feature
- [ ] If a location or a shift is "re-enabled", the system should first look for schedule conflicts and show those to the admin
- [ ] Make a 'trainer' user type and allow them to un-restrict users who are with them on a shift. This feature needs to be configurable
- [ ] In admin, if 'location choices' is enabled, add location filter to the find volunteers dialog
- [ ] Add capability for admin to self-publish shifts per location. This will override automatic publishing of shifts per location
- [ ] Admin controlled feature to limit how many shifts a user can be assigned to
