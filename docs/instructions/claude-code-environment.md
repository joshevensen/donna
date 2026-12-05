# Your own Claude Code sessions on Donna

Your own Claude Code cloud sessions (claude.ai/code, or the Claude app) run in your `orc` environment, the one you use for every repository. To work on Donna there, that environment needs two changes: a current Orc, and Donna's test setup. The unattended runs Donna starts use a separate environment, `donna-runs`, set up in [code-runs.md step 3](code-runs.md#3-make-the-cloud-environment).

A cloud environment is a saved setup a session starts from: repositories, network access, network secrets, a setup script and environment variables. The setup script runs as root each time a container is built fresh, after the repositories are cloned and before Claude starts. Anthropic caches the result, so sessions keep what the last build installed until the script changes. Changing anything in it, even a comment, makes the next session build again.

## 1. Bring Orc up to date

Open claude.ai/code, the environment selector, then **Edit** on `orc` *(unverified: from a session it's the cloud environment menu in the title bar)*. In **Setup script**, change the first line to the current versions:

```bash
# orc 2.2.0 / util 0.5.0 (edit on each release to rebuild the cached environment)
```

Your `orc` environment said 2.0.0 on 2026-12-04, and its sessions had no `/orc:task-mockup`, `/orc:task-update` or `/orc:task-build`. Edit this line whenever Orc or util releases (the version is in `plugins/orc/.claude-plugin/plugin.json` in hexbyte), here and in `donna-runs`.

## 2. Add Donna's test setup

Donna's tests need pgvector in Postgres, a test database, and dependencies installed in a way that keeps Pest's `--parallel` working. Paste this at the end of the `orc` setup script. It uses the `retry` helper and `APT_OPTS` the script already defines, and only runs in a session that has the `donna` repository:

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

## 3. Check it

Start a session on `orc` with the `donna` repository and ask Claude to run the verification commands in [`CLAUDE.md`](../../CLAUDE.md#verification). Check that:

- `php -v` says 8.4,
- the Pest suite passes, in parallel,
- `/orc:task-build` is offered, which shows the new Orc loaded.

## The mockup skills

`/orc:task-mockup` and `/orc:task-update` talk to Donna. To use them in your cloud sessions, give the `orc` environment a Donna token of its own, so revoking one place's token doesn't break the others. On the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:token cloud-orc --abilities=code-tasks
```

Then on the `orc` environment:

1. **Environment variables**: add `DONNA_URL=https://donna.joshevensen.com` on its own line.
2. **Network secrets** → **Add secret**: **Bearer**, **Allowed websites** `donna.joshevensen.com`, header and prefix left at `Authorization` / `Bearer`, the token as the **Value**, **Add**. The session never sees it: the proxy adds it to requests to Donna.
3. **Save changes**. A new session picks them up.

## When something is off

| What you see | Cause | Fix |
|---|---|---|
| Tests fail with connection refused on port 5432 | Postgres isn't running. The setup script starts it, but it doesn't survive the session's container restarting *(seen on 2026-12-04)* | Ask Claude to run `service postgresql start`. |
| `Unknown option "--parallel"` | Composer skipped its plugins because it ran as root, so Pest's plugin list wasn't built | Check the `composer install` line in step 2 has `COMPOSER_ALLOW_SUPERUSER=1`. In the current session, ask Claude to run `COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload`. |
| An Orc skill you expect isn't there | The cached environment has an older Orc | Step 1, then start a new session. |
| The setup log has `WARNING: Donna setup failed` | A step in step 2 failed; the lines above the warning say which | Fix it in the script, or ask Claude to run that step in the session. |

---

[← All setup instructions](README.md)
