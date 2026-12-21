# The local WordPress test harness

Every WordPress plugin project tests against a **disposable WordPress the run owns
outright** — provisioned by [`scripts/wp-test-env.mjs`](../scripts/wp-test-env.mjs).
No Docker, no MySQL, no hosted staging.

```bash
node ../bluegroup_core_foundation/scripts/wp-test-env.mjs up --plugin .
```

That downloads WordPress, wires up the SQLite drop-in, links your plugin, installs
and activates it, and serves it on `http://127.0.0.1:8881` on whatever PHP you
already have. Then:

```bash
PLAYWRIGHT_BASE_URL=http://127.0.0.1:8881 \
WP_ADMIN_USER=admin WP_ADMIN_PASS=admin \
  npx playwright test --workers=1
```

Tear down with `... wp-test-env.mjs down`. Both `up` and `down` reconcile against
whatever `php` is actually listening on the port, not just the pid they last
recorded — so an orphan left by an interrupted run (on Windows two servers can
bind one port and requests then route to whichever answers first) is cleaned up
rather than left holding the port. Only `php` processes on that port are ever
killed.

The site answers **four requests at once** (#92), so a screen that loads a dozen
scripts and REST calls is not waiting for each in turn. Change it with
`--server-workers <n>`; `1` is the old one-at-a-time server. Windows always runs
one, because PHP cannot do more there. This is not the same as Playwright's
`workers`, which run several tests at once against one site — leave that at 1.

## Running several test sites at once

Each site needs its own folder and its own port. Run each one from its own
checkout or worktree, so each has its own `.wp-test/`, and give each a different
port:

```bash
node ../bluegroup_core_foundation/scripts/wp-test-env.mjs up --plugin . --port 8891
PLAYWRIGHT_BASE_URL=http://127.0.0.1:8891 \
WP_ADMIN_USER=admin WP_ADMIN_PASS=admin \
  npx playwright test --workers=1
node ../bluegroup_core_foundation/scripts/wp-test-env.mjs down --port 8891
```

**Pass the same `--port` to `down`.** `down` stops whatever `php` is listening on
its port, and without `--port` that port is 8881: it would stop somebody else's
site and leave its own running.

The Forge Runner gives each of its agents a port from 8891 up and leaves 8881
for a person. See [`runner-mode.md`](runner-mode.md).

## Testing an upcoming WordPress release

The site installs the current WordPress release unless told otherwise. To test a
release before it reaches client sites, pass its version, and give it its own
folder, since a test site keeps the version it was made with:

```bash
node ../bluegroup_core_foundation/scripts/wp-test-env.mjs up --plugin .   --wp-version 7.2-RC1 --dir .wp-test/7.2-RC1
```

`--wp-version` takes `latest` (the default), an exact version such as `7.1` or
`7.2-RC1`, or `nightly`. Add `--gutenberg` to switch on the Gutenberg plugin as
well: that is where the block editor's next changes, React 19 among them, are
turned on first. In CI the same two settings are `wordpress_version: 7.2-RC1` and
`gutenberg: true`; leave them out and nothing changes.

A test site never updates WordPress itself, so a site made with `7.1` stays on
`7.1`. Before this, a new install updated itself to the next major release
within the hour, and a comparison between two versions could quietly be 7.2
against 7.2. Plugins still update themselves, so a plugin that installs its own
releases can be tested.

## Testing a theme

```bash
node ../bluegroup_core_foundation/scripts/wp-test-env.mjs up --theme . --theme-slug my-theme
```

That links the folder into `wp-content/themes/my-theme` and switches the site to
it. No plugin is set up unless you also pass `--plugin <dir>`, which puts that
plugin on top of the theme. `--theme-slug` defaults to the folder's name. In CI,
set `theme_slug` instead of `plugin_slug` on both WordPress workflows.

## Browsing the site without signing in

The admin password above is what the test suite needs. For simply looking at a
plugin's screens it means going through wp-login every time, and for a plugin that
gates its whole front end behind a login there is no way to click around as a
visitor would at all.

```bash
node ../bluegroup_core_foundation/scripts/wp-test-env.mjs up --plugin . --open
```

Every request on that site is then the admin — wp-admin, the front end, and REST
saves, which keep working because the flag signs the request in early enough for
the nonce to be computed for the same user. (Hand-rolling this with an auth cookie
is the version that breaks: the cookie arrives after the nonce, so every save comes
back 403.)

**Turn it off by running `up` again without `--open`** — the generated file is
removed and the site signs in through wp-login as before. It lives in `.wp-test/`,
never in the plugin, so it cannot reach a release.

Leave it off when running the suite. Specs that assert what a signed-out visitor
sees will pass against a site where nobody is ever signed out.

## Running this repo's own worked example end to end

`bluegroup_core_foundation` is the one repo where the harness tests itself: the
page editor library's worked example lives at `.wp-test/example-plugin/` and its
Playwright spec at `.wp-test/tests/page-editor.spec.js`, run against
`playwright.config.js` in the repo root. This repo has no `package.json` and
must not gain one, so there is no local `node_modules` for the config or the
spec files to resolve `require('@playwright/test')` against — `npx
@playwright/test` runs a CLI fine, but from its own separate on-demand cache.
Pointing `NODE_PATH` at a different local install than that CLI itself came
from loads two physical copies of the same package, and Playwright refuses to
run ("test.beforeAll() did not expect to be called here" — its own way of
detecting exactly this). Downloading the browser through yet another copy
(`npx playwright install`) is the same mistake again. The fix is one
disposable, gitignored local install, used for the CLI, `NODE_PATH` and the
browser download alike — not something to rediscover per person running the
suite.

**Prerequisites:** PHP on PATH with `pdo_sqlite` (`wp-test-env.mjs` checks and
fails clearly if either is missing), and port 8881 free — that is what the
harness serves on by default and what `PLAYWRIGHT_BASE_URL` below points at.

The commands below are **Git Bash** (this repo's shell of choice for the
harness; a PowerShell equivalent follows). Staging still has to run before
`up`: `wp-test-env.mjs` activates the plugin as part of coming up, and that
fatals immediately if the library it requires is not there yet. What you no
longer have to remember is staging again after that — `playwright.config.js`'s
`globalSetup` runs `scripts/stage-example-plugin.mjs` automatically before
the suite itself starts, so editing the library and re-running just the
suite (harness already up from before) can never quietly test yesterday's
copy. Running the script by hand stays useful on top of both, for poking at
the screen outside the suite entirely.

```bash
# Once per checkout:
npm install --no-save --prefix .wp-test/.pw @playwright/test
.wp-test/.pw/node_modules/.bin/playwright install chromium

# Every run:
node scripts/stage-example-plugin.mjs
node scripts/wp-test-env.mjs up --theme ../blueworx_labs_wordpress_theme --theme-slug blueworx-labs-wordpress-theme --plugin .wp-test/example-plugin
NODE_PATH="$(pwd)/.wp-test/.pw/node_modules" \
  PLAYWRIGHT_BASE_URL=http://127.0.0.1:8881 \
  WP_ADMIN_USER=admin WP_ADMIN_PASS=admin WP_LOGIN_PATH=admin_login \
  .wp-test/.pw/node_modules/.bin/playwright test --workers=1
node scripts/wp-test-env.mjs down
```

PowerShell:

```powershell
# Once per checkout:
npm install --no-save --prefix .wp-test/.pw @playwright/test
.\.wp-test\.pw\node_modules\.bin\playwright.cmd install chromium

# Every run:
node scripts/stage-example-plugin.mjs
node scripts/wp-test-env.mjs up --theme ../blueworx_labs_wordpress_theme --theme-slug blueworx-labs-wordpress-theme --plugin .wp-test/example-plugin
$env:NODE_PATH = "$PWD\.wp-test\.pw\node_modules"
$env:PLAYWRIGHT_BASE_URL = "http://127.0.0.1:8881"
$env:WP_ADMIN_USER = "admin"
$env:WP_ADMIN_PASS = "admin"
.\.wp-test\.pw\node_modules\.bin\playwright.cmd test --workers=1
node scripts/wp-test-env.mjs down
```

Foundation CI runs exactly these commands on every PR, in its `wordpress` job —
the disposable Playwright install included, which is why that install is a
documented step and not a dev dependency. A break in the save model, the field
controls or the round trip now blocks the merge instead of waiting to be found
by hand.

`scripts/stage-example-plugin.mjs` copies the library and design system assets
the example plugin needs from `.claude/skills/blueworx-admin-design/` into
`.wp-test/example-plugin/`, validating every source exists before touching any
destination — a source missing partway through used to be able to wipe an
earlier destination and then fail, leaving the plugin half-staged. Only
`blueworx-editor-example.php` and `dev-fixture.php` are committed under
`.wp-test/example-plugin/`; everything the staging script writes is
gitignored, so a library fix can never leave the example running against a
stale copy of itself — the failure mode that let this suite quietly stop
proving anything the first time round.

## Why this exists

WordPress CI used to point Playwright at a staging URL. When that URL was a
placeholder, every spec skipped itself — and `npx playwright test` exits 0 when
everything skips, so **CI reported green while running zero tests**. One project
had 40 tests skipping for the entire life of the suite. The first time they ran
for real they surfaced two genuine bugs and two tests that could never have
passed.

A hosted staging site does not fix this. It is shared mutable state, it drifts,
it can be down, and nothing about a green tick tells you whether it was reachable.
An instance the run creates and destroys cannot silently degrade: if it fails to
come up, the run fails loudly.

## Using it in CI

Set one input. `preview_url` becomes unnecessary:

```yaml
jobs:
  guardrails:
    uses: blueworx-io/bluegroup_core_foundation/.github/workflows/ci-wordpress.yml@v1
    with:
      plugin_slug: my-plugin
      use_local_wordpress: true
      foundation_ref: v1
    secrets: inherit
```

The workflow provisions the instance, points Playwright at it, injects the
harness's own admin credentials, tears it down afterwards, and uploads the PHP
and WordPress debug logs as an artifact if the run fails. You no longer need
`WP_ADMIN_USER` / `WP_ADMIN_PASS` secrets for a local run.

**Add `.wp-test/` to the project's `.gitignore`.** It is a full WordPress tree.

### Sharding a slow suite

**A big suite is split for you.** Unless a project sets `shards`, the workflow
counts the tests in its spec files and runs one runner per 150 tests, up to six
(#89). A small suite stays on one runner; Forge's 800-odd tests run on six. The
`prep` job's log says how many it chose and why.

To fix the number instead, set it:

```yaml
    with:
      plugin_slug: my-plugin
      use_local_wordpress: true
      shards: 3
```

Each shard is a **separate runner with its own WordPress**, which is the whole
reason this works. The suites pin `workers: 1` because specs toggle site-wide
state — feature flags, menu order, protection settings — and running them
concurrently against one site makes one spec's "off" another's "on". Raising
`workers` would do exactly that; raising `shards` gives each group its own site
instead, so nothing is shared to corrupt. Leave `workers: 1` alone.

Playwright decides the split, so the shards are roughly even but not identical,
and wall clock lands near the slowest shard rather than `total / shards`.

Two things to know:

- **One shard changes nothing.** The test command is run without a `--shard`
  argument at all, exactly as before this existed. `shards: 1` keeps a suite
  on one runner whatever its size.
- **Sharding requires `use_local_wordpress: true`.** Against a `preview_url`
  the automatic split always picks one runner, and a number set above one
  fails the run, because that is one shared site and the shards would corrupt
  each other.

The zero-tests gate is applied to the **sum** across shards, not per shard: with
more shards than spec files one shard can legitimately get an empty slice, but
every shard asserting nothing still fails the build. Each shard uploads its JSON
report and the `guardrails` job adds them up.

### The test browser is kept between runs

Each runner keeps the downloaded browser in the repo's Actions cache, keyed on
the project's Playwright version (#91), so a warm run skips the download. The
install gets five minutes and is retried once if it fails or runs over, so a
stuck one costs minutes, not the 48 it once cost a Forge PR.

Only Chromium is installed, since that is what every project tests in. The
runner already has every Linux library it needs, so no packages are fetched
unless one turns out to be missing. That matters because those packages come
from an Ubuntu mirror that can slow to a crawl, and a new PR cannot use another
PR's cache. A project that also tests in Firefox or WebKit sets
`playwright_browsers: chromium firefox webkit`, which does fetch their packages
(about 100 MB) and keeps them in the cache.

The cache is warm for later pushes to the same PR. A new PR only starts warm if
the workflow also runs on pushes to `main`, since a PR can read its base
branch's cache but not another PR's. Bumping Playwright starts a fresh entry.

## Requirements

- **PHP on PATH with `pdo_sqlite`.** The script checks and fails with a clear
  message if either is missing. CI installs the extension via `setup-php`.
- **Node 20+** for `fetch`.
- **bsdtar or unzip** to extract. On Windows the script uses `System32\tar.exe`
  deliberately — GNU tar in Git Bash cannot read zip files.

## What it sets up, and why each part matters

Each of these was a real failure before it was handled. Do not remove them
casually.

| Setting | Why |
|---|---|
| Pretty permalinks (`/%postname%/`) | Plain permalinks make `/wp-json/` return HTML. Every REST spec then fails with `Unexpected token '<'`, which looks like a broken endpoint. |
| `BLUEWORX_LABS_JWT_SECRET` defined | The headless auth endpoints return `503 blueworx_auth_unconfigured` without it, so auth specs fail for the wrong reason. |
| `WP_DEBUG_DISPLAY` **off**, `WP_DEBUG_LOG` on | The SQLite drop-in emits notices on large transients. Rendered into a REST body they corrupt the JSON. Errors go to `wp-content/debug.log` instead. |
| Plugin linked, not copied | Junction on Windows (no admin rights needed), symlink elsewhere. Your edits are live — no re-provision between runs. |
| `--workers=1` | PHP's built-in server is single-threaded, and `PHP_CLI_SERVER_WORKERS` is not supported on Windows. Parallel workers cause spurious timeouts. |

## Gotchas worth knowing

- **A custom login slug will break login.** If the plugin moves the login screen
  (Blueworx Labs uses `admin_login` and 301s `wp-login.php` away), pass
  `wp_login_path` in CI or `WP_LOGIN_PATH` locally, or every admin spec fails at
  the sign-in step.
- **The suite is slower here than you expect** — roughly 9 minutes for ~40 tests
  at one worker. That is the cost of a single-threaded server; it is still far
  cheaper than maintaining staging.
- **Default content is 1 post and 1 page.** Tests that depend on counts, or on a
  third-party plugin's menu existing, will behave differently than on a populated
  staging site. Prefer tests that create what they need over tests that assume
  ambient state — the latter pass or fail based on what happens to be installed.
- **`up` is idempotent.** It reuses an existing install and only redoes what is
  missing. Delete `.wp-test/` for a genuinely clean slate.

## What this is not

It is not a production mirror. It is real WordPress on real PHP, but on SQLite
rather than MySQL, served by PHP's built-in server. Behaviour that depends on
MySQL specifics, on real cron, or on outbound mail will not be representative.
For those, test against a real host — but do not make that the everyday gate.
