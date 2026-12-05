# Claude Code environments

Every Claude Code environment Donna's work uses, and how to set each up. A cloud environment is a saved setup that a Claude Code cloud session starts from: repositories, network access, network secrets, a setup script and environment variables. There are two:

| Environment | Used by | Network |
|---|---|---|
| `donna-runs` | The unattended runs Donna starts ([code-runs.md](code-runs.md)) | Limited |
| `orc` | Your own cloud sessions (claude.ai/code, or the Claude app), Donna included | Full |

They are separate because runs work unattended and read issue and pull request text from outside: they get their own tokens and a narrow network, and your own sessions keep theirs.

The setup script runs as root each time a container is built fresh, after the repositories are cloned and before Claude starts. Anthropic caches the result, so sessions keep what the last build installed until the script changes. Changing anything in it, even a comment, makes the next session build again.

## donna-runs: the runs Donna starts

Do this as step 3 of [code-runs.md](code-runs.md#3-make-the-donna-runs-environment).

### Before you start

- The `orc-runs` Donna token from [code-runs.md step 2](code-runs.md#2-make-the-runs-token), still on screen.
- A GitHub token for `gh`, which Orc uses for the pull request, its comments and CI. Make one for the runs rather than reusing your `orc` environment's, so you can revoke either alone: github.com → **Settings** → **Developer settings** → **Fine-grained tokens** → **Generate new token**. **Resource owner**: your account (make a second token for `ptrnformat` if the organization's repositories don't appear; a fine-grained token belongs to one owner *(unverified)*). Pick the repositories Donna builds in. Give it read and write on **Contents**, **Issues** and **Pull requests**, and read on **Actions**, **Commit statuses** and **Metadata** *(unverified: the least Orc needs; add a permission if a run reports a `403`)*.

### Steps

If you already made an environment called `donna` from an earlier version of these steps, edit that one instead of adding a new one: rename it in step 2 and change each setting below.

1. Open claude.ai/code. Click the environment selector under the message box, then **Add environment** *(unverified: from a session it's the cloud environment menu in the title bar)*.
2. **Name**: `donna-runs`.
3. **Repositories**: leave empty. The scheduled task ([code-runs.md step 4](code-runs.md#4-create-the-scheduled-task)) says which repositories a run has.
4. **Network access**: **Limited**, with **Allow package managers** ticked. **Allowed domains**, one per line:

   ```text
   donna.joshevensen.com
   github.com
   api.github.com
   codeload.github.com
   keyserver.ubuntu.com
   ppa.launchpadcontent.net
   ```

   Donna's host is for her task API. The GitHub hosts are for `gh`, adding Orc's marketplace, and Composer packages downloaded from GitHub. The Ubuntu hosts are for PHP 8.4: the cloud image ships 8.3. Package managers (apt, npm, Packagist) are covered by the tick box. Limited keeps a run misled by text it read from sending anything to a host you didn't list. Whether this list is enough is *(unverified)*: if a run reports `request blocked: no rule allows host`, add that host.
5. **Environment variables**, two lines, the second with the runs' GitHub token (**Before you start**):

   ```text
   DONNA_URL=https://donna.joshevensen.com
   GH_TOKEN=github_pat_…
   ```

   Never put the Donna token here. Variables are stored in plain text, and every run can read them. The GitHub token has to be here, because a cloud session's `gh` has no other way to sign in *(seen in a cloud session on 2026-12-04)*.
6. **Network secrets** → **Add secret**:
   - **Secret type**: **Bearer**.
   - **Allowed websites**: `donna.joshevensen.com`.
   - **Header name** `Authorization`, **Prefix** `Bearer`. Leave both at their defaults.
   - **Value**: the `orc-runs` token from [code-runs.md step 2](code-runs.md#2-make-the-runs-token).
   - **Add**. You can't see the value again. To change it, delete the secret and add it again.
7. **Setup script**: paste the script below. It loads Orc ([Keeping Orc current](#keeping-orc-current)), installs PHP 8.4, and sets up Donna's tests: pgvector for the Postgres 16 already in the image, the `donna` role and `donna_testing` database, `composer install` and `npm ci`, and a `.env`. Each repository's part runs only when its folder is there, and fails with a warning instead of stopping the run. For another repository whose tests need something installed, add a block like the `crochet-theory` one at the end; most need nothing.

   ```bash
   # donna-runs: orc 2.2.0 / util 0.5.0 (edit on each release to rebuild the cached environment)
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

   # PHP 8.4 (the image ships 8.3).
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

   # crochet-theory (formerly pattern-analyzer): Node deps for scripts/tests
   for d in crochet-theory pattern-analyzer; do
     if [ -d "$d" ]; then (cd "$d" && npm ci --no-audit --no-fund) || echo "WARNING: $d setup failed; continuing" >&2; fi
   done
   ```

   The Donna part was run end to end in a cloud session on 2026-12-04, and all 789 tests passed in parallel against the Postgres it sets up. The `donna` role is a superuser so the migrations can create the `vector` extension; it only exists inside the run's throwaway container.
8. **Save changes**.

The run never sees the Donna token. Anthropic's network proxy adds the `Authorization` header to every request it sends to Donna's host.

## orc: your own sessions

Your `orc` environment is the one you use for every repository. To work on Donna there, it needs a current Orc and Donna's test setup.

### 1. Bring Orc up to date

Open claude.ai/code, the environment selector, then **Edit** on `orc` *(unverified: from a session it's the cloud environment menu in the title bar)*. In **Setup script**, change the first line to the current versions:

```bash
# orc 2.2.0 / util 0.5.0 (edit on each release to rebuild the cached environment)
```

Your `orc` environment said 2.0.0 on 2026-12-04, and its sessions had no `/orc:task-mockup`, `/orc:task-update` or `/orc:task-build`. See [Keeping Orc current](#keeping-orc-current).

### 2. Add Donna's test setup

Donna's tests need pgvector in Postgres, a test database, and dependencies installed in a way that keeps Pest's `--parallel` working. Paste this at the end of the `orc` setup script. It is the same Donna part as in the `donna-runs` script. It uses the `retry` helper and `APT_OPTS` the script already defines, and only runs in a session that has the `donna` repository:

```bash
# Donna: Postgres with pgvector for the tests, then PHP and web app dependencies.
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

What it does:

- Installs pgvector for the Postgres 16 already in the image, starts Postgres, and makes the `donna` role and the `donna_testing` database the tests use. The role is a superuser so the migrations can create the `vector` extension. It only exists inside the session's throwaway container.
- Runs `composer install` (allowed to run its plugins as root, which Pest needs for `--parallel`) and `npm ci`, and makes a `.env` from `.env.example` with the test database's password and an app key.
- A failure prints a warning instead of stopping the session from starting.

It was run end to end in a cloud session on 2026-12-04, and all 789 tests passed in parallel. Your `orc` script already installs PHP 8.4 and has Full network access, so nothing else changes. **Save changes**.

### 3. Check it

Start a session on `orc` with the `donna` repository and ask Claude to run the verification commands in [`CLAUDE.md`](../../CLAUDE.md#verification). Check that:

- `php -v` says 8.4,
- the Pest suite passes, in parallel,
- `/orc:task-build` is offered, which shows the new Orc loaded.

### The mockup skills

`/orc:task-mockup` and `/orc:task-update` talk to Donna. To use them in your cloud sessions, give the `orc` environment a Donna token of its own, so revoking one place's token doesn't break the others. On the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:token cloud-orc --abilities=code-tasks
```

Then on the `orc` environment:

1. **Environment variables**: add `DONNA_URL=https://donna.joshevensen.com` on its own line.
2. **Network secrets** → **Add secret**: **Bearer**, **Allowed websites** `donna.joshevensen.com`, header and prefix left at `Authorization` / `Bearer`, the token as the **Value**, **Add**. The session never sees it: the proxy adds it to requests to Donna.
3. **Save changes**. A new session picks them up.

## Keeping Orc current

`/orc:task-build`, `/orc:task-mockup` and `/orc:task-update` are skills in Orc, a plugin from your `hexbyte` marketplace; `/orc:task-build` arrived in **Orc 2.2.0**. A cloud session only has a plugin if its environment's setup script installs it: the `claude plugin` lines at the top of both scripts do that. A plugin enabled only in your Mac's settings isn't loaded in the cloud.

Because the build is cached, sessions keep the Orc version from the last build. Each script's first line names the version. When Orc or util releases (the version is in `plugins/orc/.claude-plugin/plugin.json` in hexbyte), edit that line in **both** environments, and the next session or run builds again with the new version.

## Changing things later

- **A leaked GitHub token.** Revoke it on github.com (**Settings** → **Developer settings** → **Fine-grained tokens**), make a new one, and replace `GH_TOKEN` in that environment's **Environment variables**.
- **A leaked Donna token.** Revoke it on the server ([code-runs.md → Changing things later](code-runs.md#changing-things-later)), make a new one, then delete the environment's network secret and add it again with the new value.
- **A new Orc release.** [Keeping Orc current](#keeping-orc-current).
- **A new repository the runs build in.** Give the runs' GitHub token access to it. If its tests need something installed, add a block to the `donna-runs` setup script like the `crochet-theory` one, and change the script's first line so the next run builds again. Most repositories need nothing. The rest is in [code-runs.md](code-runs.md#changing-things-later).

## When something is off

| What you see | Cause | Fix |
|---|---|---|
| Tests can't connect to Postgres on port 5432 | Postgres stopped: the setup script starts it, but it doesn't survive the container restarting *(seen on 2026-12-04)* | In a session, ask Claude to run `service postgresql start`. A run can do the same; if it blocks on it instead, tell Donna to go. |
| `Unknown option "--parallel"` | Composer skipped its plugins because it ran as root, so Pest's plugin list wasn't built | Check the `composer install` line has `COMPOSER_ALLOW_SUPERUSER=1`. In a session, ask Claude to run `COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload`. |
| A session or run doesn't know an Orc skill, such as `/orc:task-build` | The cached environment has an older Orc, or the script didn't install it | [Keeping Orc current](#keeping-orc-current), then a new session or run. |
| `gh` asks for `gh auth login`, or gets `403` on a repository | `GH_TOKEN` is missing, expired, or doesn't reach that repository | Fix the token and the environment variable. A new session picks it up. |
| `request blocked: no rule allows host` | `donna-runs` is on Limited network and the host isn't listed | Add the host under **Allowed domains** (donna-runs step 4). A new run picks it up. |
| A run can't reach Donna, or gets `401` from her | The allowed domain or network secret is missing or wrong, or the token was revoked | donna-runs steps 4 and 6. Network changes take up to a minute. |
| The setup log has `WARNING: Donna setup failed` or another `WARNING` | One part of the setup script failed; the lines above the warning say which | Fix it in the script and change its first line, or ask Claude to run that step in the session. |

---

[← All setup instructions](README.md)
