# Claude Code environment for Donna

How to set up the `donna` cloud environment, which your own Claude Code sessions on the Donna repository run in (claude.ai/code, or the Claude app). A session there starts with Orc loaded, PHP 8.4, Postgres with pgvector, and Donna's PHP and web app dependencies installed, so it can run the whole test suite. The unattended code runs use a separate environment, set up in [code-runs.md](code-runs.md). It reuses the setup script below.

A cloud environment is a saved setup that a session starts from. It has repositories, network access, network secrets, a setup script and environment variables. The setup script runs as root each time a container is built fresh, after the repositories are cloned and before Claude starts. Anthropic caches the result, so changing the script (even a comment) is what makes the next session build it again.

The script was run end to end in a cloud session on 2026-12-04, and the full Pest suite passed against the Postgres it sets up. That session had Full network access. Whether the domain list in step 3 is enough on **Limited** is *(unverified)*. The first session shows it.

## Before you start

- The Claude GitHub App is installed on `joshevensen/donna` (github.com/apps/claude). A cloud session can't push without it.
- A GitHub token for `gh`, the command-line tool Orc uses for issues and pull requests. You can reuse the one in your `orc` environment. To make a new one: github.com → **Settings** → **Developer settings** → **Fine-grained tokens** → **Generate new token**. Pick the repositories you work on in Claude Code. Give it read and write on **Contents**, **Issues** and **Pull requests**, and read on **Actions**, **Commit statuses** and **Metadata** *(unverified: the least Orc needs; add a permission if a session reports a `403`)*.

## 1. Add the environment

1. Open claude.ai/code. Click the environment selector under the message box, then **Add environment** *(unverified: on an existing session it's the cloud environment menu in the title bar)*.
2. **Name**: `donna`.

## 2. Repositories

Click **Add** and choose `joshevensen/donna`. New sessions in this environment start with it cloned.

## 3. Network access

Choose **Limited**, keep **Allow package managers** ticked, and put these under **Allowed domains**, one per line:

```text
github.com
api.github.com
codeload.github.com
keyserver.ubuntu.com
ppa.launchpadcontent.net
```

- The GitHub hosts are for `gh`, for adding Orc's marketplace, and for Composer packages downloaded from GitHub.
- The Ubuntu hosts are for PHP 8.4. The cloud image ships 8.3, and Donna requires 8.4.
- Package managers (apt, npm, Packagist) are covered by the tick box.

Limited keeps a session that has been misled by text it read (an issue, a web page) from sending anything to a host you didn't list. If a session reports `request blocked: no rule allows host` while setting up or working, add that host here.

## 4. Network secrets

None, unless you want to run `/orc:task-mockup` or `/orc:task-update` from this environment. Then make a token of its own on the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:token cloud-orc --abilities=code-tasks
```

and add it the way [code-runs.md step 3](code-runs.md#3-make-the-cloud-environment) does for the runs: the network secret for `donna.joshevensen.com` (3.6), `DONNA_URL=https://donna.joshevensen.com` as a second environment variable (3.5), and `donna.joshevensen.com` under **Allowed domains** (3.4). A token of its own means revoking one place's token doesn't break the others.

## 5. Setup script

Paste this. The first line names the versions of Orc and util it installs. When Orc or util releases, change that line, so the next session builds the environment again and installs the new version. Without that, sessions keep the old version.

```bash
# Donna environment 2: orc 2.2.0 / util 0.5.0 (edit on each release to rebuild the cached environment)
set -e

export DEBIAN_FRONTEND=noninteractive

# Retry helper: Launchpad/apt mirrors intermittently return 503
retry() {
  local i
  for i in 1 2 3 4; do
    "$@" && return 0
    echo "Attempt $i failed: $*; retrying in $((i * 10))s" >&2
    sleep $((i * 10))
  done
  return 1
}

APT_OPTS="-o Acquire::Retries=5 -o Acquire::http::Timeout=30 -o Acquire::https::Timeout=30"

# Orc and util, from the hexbyte marketplace
claude plugin marketplace add joshevensen/hexbyte
claude plugin install orc@hexbyte
claude plugin install util@hexbyte

# PHP 8.4 (Donna requires it; the image ships 8.3).
# Non-fatal: a keyserver/PPA outage must not abort the whole setup.
install_php() {
  retry apt-get $APT_OPTS update || return 1
  retry apt-get $APT_OPTS install -y gnupg ca-certificates curl || return 1
  mkdir -p -m 755 /etc/apt/keyrings
  retry bash -c 'curl -fsSL "https://keyserver.ubuntu.com/pks/lookup?op=get&search=0xB8DC7E53946656EFBCE4C1DD71DAEAAB4AD4CAB6" \
    | gpg --dearmor --yes -o /etc/apt/keyrings/ondrej-php.gpg' || return 1
  chmod go+r /etc/apt/keyrings/ondrej-php.gpg
  echo "deb [signed-by=/etc/apt/keyrings/ondrej-php.gpg] https://ppa.launchpadcontent.net/ondrej/php/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") main" \
    > /etc/apt/sources.list.d/ondrej-php.list
  retry apt-get $APT_OPTS update || return 1
  retry apt-get $APT_OPTS install -y \
    php8.4-cli php8.4-bcmath php8.4-curl php8.4-gd php8.4-intl \
    php8.4-mbstring php8.4-pgsql php8.4-sqlite3 php8.4-xml php8.4-zip || return 1
  update-alternatives --set php /usr/bin/php8.4
}
if ! php -v 2>/dev/null | grep -q '^PHP 8\.4'; then
  install_php || { echo "WARNING: PHP 8.4 install failed; continuing" >&2; rm -f /etc/apt/sources.list.d/ondrej-php.list; }
fi
php -v | head -1 || true

# Donna: Postgres with pgvector for the tests, then PHP and web app dependencies.
# Non-fatal, so a failure still leaves a session to fix it from.
setup_donna() {
  retry apt-get $APT_OPTS update || return 1
  retry apt-get $APT_OPTS install -y postgresql-16-pgvector || return 1
  service postgresql start || return 1
  su postgres -c "psql -tAc \"SELECT 1 FROM pg_roles WHERE rolname='donna'\"" | grep -q 1 \
    || su postgres -c "psql -c \"CREATE ROLE donna LOGIN SUPERUSER PASSWORD 'donna'\"" || return 1
  su postgres -c "psql -tAc \"SELECT 1 FROM pg_database WHERE datname='donna_testing'\"" | grep -q 1 \
    || su postgres -c "createdb -O donna donna_testing" || return 1
  cd donna || return 1
  # Root runs Composer here; without this it skips plugins, and Pest's --parallel is missing
  COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --no-progress || return 1
  npm ci --no-audit --no-fund || return 1
  [ -f .env ] || cp .env.example .env
  sed -i 's/^DB_PASSWORD=.*/DB_PASSWORD=donna/' .env
  php artisan key:generate --no-interaction
}
if [ -d donna ]; then
  (setup_donna) || echo "WARNING: Donna setup failed; continuing" >&2
fi
```

What it does, apart from Orc and PHP (which match your `orc` environment, minus the PHP extensions Donna doesn't use):

- Installs pgvector for the Postgres 16 already in the image, starts Postgres, and makes the `donna` role and the `donna_testing` database the tests use. The role is a superuser so the migrations can create the `vector` extension. It only exists inside the session's throwaway container.
- Runs `composer install` (allowed to run its plugins as root, which Pest needs for `--parallel`) and `npm ci`, and makes a `.env` from `.env.example` with the test database's password and an app key.
- The Donna part only runs when the `donna` folder is there, and a failure there prints a warning instead of stopping the session from starting.

## 6. Environment variables

One line, with the token from **Before you start**:

```text
GH_TOKEN=github_pat_…
```

The screen warns that anyone using the environment can read these values. This environment is personal, so that's only you and your sessions. Keep the token fine-grained and limited to your own repositories. `gh` doesn't work without it: a cloud session's `gh` has no other sign-in *(seen in a cloud session on 2026-12-04)*.

**Save changes**.

## 7. Check it

Start a session in the `donna` environment and ask Claude to run the verification commands in [`CLAUDE.md`](../../CLAUDE.md#verification). Check that:

- `php -v` says 8.4,
- the Pest suite passes (789 tests on 2026-12-04),
- `/orc:ship` is offered, which shows Orc loaded, and
- `gh api user --jq .login` prints your GitHub login.

## When something is off

| What you see | Cause | Fix |
|---|---|---|
| Tests fail with `could not connect to server` / connection refused on port 5432 | Postgres isn't running. The setup script starts it, but it doesn't survive the session's container restarting *(seen on 2026-12-04)* | Ask Claude to run `service postgresql start`. |
| `Unknown option "--parallel"` | Composer skipped its plugins because it ran as root, so Pest's plugin list wasn't built. Environments set up before 2026-12-04 have this | Use the script in step 5 as it is now (its first line changed, so the next session builds again). In the current session, ask Claude to run `COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload`. |
| `request blocked: no rule allows host` during setup or work | Limited network, host not listed | Add the host in step 3. A new session picks it up. |
| `php -v` says 8.3 and Composer refuses to install | The PHP 8.4 install failed (the setup log has `WARNING: PHP 8.4 install failed`) | Usually a Launchpad or keyserver outage, or a host missing from step 3. Edit the script's first line to rebuild, and start a new session. |
| An Orc skill you expect isn't there | The cached environment has an older Orc | Change the first line of the setup script (step 5) and start a new session. |
| `gh` asks you to run `gh auth login` | `GH_TOKEN` is missing or expired | Step 6. |

---

[← All setup instructions](README.md)
