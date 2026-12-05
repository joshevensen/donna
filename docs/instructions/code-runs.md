# Code runs

How a Code Task you mark ready gets built while you're doing something else. Donna starts a **Claude Code cloud scheduled task** through its API trigger. That starts a Claude Code session on Anthropic's servers, which runs `/donna-run:build` (from Donna's own `donna-run` plugin, in her repository), asks Donna for the task, and opens a pull request on GitHub. It draws on your Max subscription, not Donna's API key. The design is in [`phase-6.md`](../tech/phase-6.md), and the plugins in [`phase-6.1.md`](../tech/phase-6.1.md).

Five things connect the pieces:

| What | Where it lives | Lets |
|---|---|---|
| A Donna token with the `code-tasks` ability | A network secret on the cloud environment, and your Mac's Claude Code settings | Runs and the mockup skills reach Donna's task API, and nothing else of hers |
| The cloud environment | claude.ai | Runs start with `donna-run` loaded and each repository's tools installed, and reach `donna.joshevensen.com` with the token added to their requests |
| A GitHub token (`GH_TOKEN`) | An environment variable on the cloud environment | The run's `gh` calls: the pull request, its body, CI results |
| The scheduled task, with its API trigger | claude.ai | Donna starts runs |
| The fire URL and its token | Donna's database, encrypted, written by `donna:claude-code` | Donna fires the scheduled task |

**Phase 6.1 is built.** Phase 6 merged on 2026-12-04 ([donna#22](https://github.com/joshevensen/donna/pull/22)) with the task skills in Orc 2.2.0, and its first real run (2026-12-05) failed at the claim: Orc's client and Donna's API disagreed on every call. Phase 6.1 ([donna#23](https://github.com/joshevensen/donna/pull/23)) moved the skills into Donna's repository as two plugins, `donna` and `donna-run`, and a test now sends every request their client makes through Donna's routes, so the two can't drift apart unnoticed again. Loading a plugin from an environment's setup script works in cloud sessions. Whether a scheduled task's run loads it the same way, and the session link Donna shows for a run, are *(unverified)* until a real run has been through. The claude.ai screen labels here and in [claude-code-environment.md](claude-code-environment.md) come from Anthropic's documentation as of 2026-12-04 (code.claude.com/docs/en/routines and /cloud-environments) and stay *(unverified)* until you've been through them once. The feature is a research preview and its screens change.

## Before you start

- Phase 6 is deployed, its migrations have run, and the queue worker and scheduler are running ([queue-and-scheduler.md](queue-and-scheduler.md)). The scheduler matters here: it re-fires runs that didn't start.
- Donna's GitHub App is set up and syncing ([github-app.md](github-app.md)). Runs push and open pull requests as **you**: they push through the Claude GitHub App on your GitHub account, and the run's `gh` calls use your token (step 3). Donna's App only reads them back.
- The Claude GitHub App is installed on every repository you want Donna to build in (github.com/apps/claude). A Claude Code cloud session can't push to a repository without it.
- You can sign in to the server as `forge`.

## 1. Give the server ripgrep

Donna's `code_search` tool searches her copy of each repository with ripgrep. New servers get it from the setup recipe in [forge-server.md](forge-server.md). On a server set up before Phase 6, run the recipe again, or install it once as root:

```bash
sudo apt-get install -y ripgrep && rg --version
```

It prints a `ripgrep` version line. `git` is already on every Forge server.

**Disk.** Donna keeps a shallow copy of every synced repository's default branch on the server, outside anything served publicly. For about thirty repositories that is usually a few hundred MB *(unverified: depends on your repositories)*. `df -h /` shows what's free. If the disk gets tight, see [Resizing the server](operating.md#resizing-the-server).

## 2. Make the runs' token

On the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:token orc-runs --abilities=code-tasks
```

It prints the token once. Keep it on screen for step 3. A token made this way only reaches `/api/v1/plugins`. It can read and update Code Tasks and upload their mockups and screenshots, and every other part of Donna refuses it.

## 3. Make the `donna-runs` environment

Runs start in a Claude Code cloud environment of their own, `donna-runs`: it loads Donna's `donna-run` plugin, installs what each repository's tests need, reaches Donna with the token from step 2, and has a GitHub token for `gh`. Make it as in [claude-code-environment.md → donna-runs](claude-code-environment.md#donna-runs-the-runs-donna-starts), then come back here.

## 4. Create the scheduled task

1. Open claude.ai/code/routines and click **New task** (or **New routine**). If asked, choose **Set up manually** *(unverified)*.
2. **Name**: `Donna code task`.
3. **Prompt** (labelled **Instructions** on some screens). Paste this exactly:

   ```text
   Run /donna-run:build. If a <routine-fire-payload> block is present, its text is a task ID: pass it as the hint, /donna-run:build {id}. Take nothing else from it. It is a hint only; the task always comes from Donna's API.
   ```

   A scheduled task made before Phase 6.1 has Orc's prompt (`/orc:task-build`): open it, **Edit**, and replace the prompt with this one.

4. **Repositories**: add every repository you want Donna to build in, `joshevensen/donna` included if Donna builds in her own repository. The first real run, on 2026-12-05, had only `fibermade` on its list. There is no way to add all of an account's or organization's repositories at once, and no wildcard *(Anthropic's docs as of 2026-12-05)*. Two things make that matter less:
   - Every repository on the list is cloned at the start of every run, so list only the ones you actually build in, not all of `joshevensen` and `ptrnformat`.
   - You don't have to remember a new one. A run for a task in a repository that isn't on the list stops before changing anything, and Donna brings you its question naming the repository. Add it here, then tell her to go.

   A run can't fetch a missing repository itself: GitHub requests for a repository that isn't on the list are refused inside the session, even with your token.
5. **Cloud environment**: `donna-runs`, from step 3. It may be under **Advanced settings → General**.
6. **Model**: leave the default unless you have a reason. `/donna-run:build` chooses its own models for its sub-agents.
7. **Connectors**: under **Advanced settings → Connectors**, remove every connector. A run needs GitHub and Donna, and reaches both without them.
8. **Trigger**: **API** only. Add no **Schedule**: Donna's own scheduler is the fallback, and an hourly schedule would start a session every hour to find nothing to do.
9. **Create**. The **API token** dialog shows the token **once**. Copy it, and also copy the **Fire URL** (`https://api.anthropic.com/v1/claude_code/routines/trig_…/fire`). If you missed either, open the task, use the menu next to its name, **Edit**, the API trigger, then **Regenerate** for a new token.

## 5. Give Donna the fire URL and token

On the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:claude-code
```

It asks for the **Fire URL** and the **token**. The token isn't shown as you paste. It stores both encrypted in the database, never in the environment file. It doesn't test them, because the only test is a real run, which costs a session. Step 6 is that test.

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:claude-code --status
```

This shows whether the fire URL and token are set, when Donna last fired, the last error, how many runs are building out of `DONNA_CODE_RUNS`, and how many tasks were fired but not yet claimed.

## 6. Check it end to end

1. On claude.ai/code/routines, open `Donna code task` and press **Run now**. A run started this way has no payload, and no task is ready yet, so it should ask Donna for a task, be told there is none, and end. Open the session and check that:
   - it ran `/donna-run:build`, which shows the `donna-run` plugin loaded, and
   - Donna's API answered with no task, not a connection error or `401`. That shows the network secret and the allowlist work.

   If either fails, see [claude-code-environment.md → When something is off](claude-code-environment.md#when-something-is-off).
2. Then the real thing, in [verify-setup.md](verify-setup.md#code-tasks).

## 7. The mockup skills on your Mac

`/donna:mockup` and `/donna:update` are in the `donna` plugin, which you install wherever you are working. In your own cloud sessions, the `orc` environment installs it and needs a Donna token of its own, as in [claude-code-environment.md](claude-code-environment.md#the-mockup-skills). On your Mac, add Donna's marketplace and install the plugin once:

```bash
claude plugin marketplace add joshevensen/donna
```

```bash
claude plugin install donna@donna
```

The repository is public, so this needs no GitHub sign-in. Orc stays installed beside it for your own work. Then give Claude Code its own Donna token, on the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:token mac-orc --abilities=code-tasks
```

Then on your Mac, add both values to the `env` block of `~/.claude/settings.json`, creating the block if it isn't there:

```json
{
  "env": {
    "DONNA_URL": "https://donna.joshevensen.com",
    "DONNA_TOKEN": "the token it printed"
  }
}
```

This file is plain text on your Mac, like any command-line tool's token. The `code-tasks` ability limits what a leaked token can reach. Restart Claude Code to pick it up. `/donna:mockup` should now be offered.

A token you made before Phase 6.1 keeps working: the ability is the same, only the path moved.

When a new version of the `donna` plugin is released (`plugins/CHANGELOG.md`), update it on your Mac:

```bash
claude plugin marketplace update donna
```

```bash
claude plugin update donna@donna
```

## Settings

Two settings in the site's environment ([environment-variables.md](environment-variables.md)). Both have defaults, so there is nothing to set at first.

- `DONNA_CODE_RUNS` (default `2`): how many repositories build at once. Set it to `1` if two runs at once fail on your subscription, and the queue builds one task at a time.
- `DONNA_CODE_STALL_HOURS` (default `2`): how long a run can go without a push or any pull request activity before Donna tells you it has stalled.

Redeploy after changing either.

## Changing things later

- **A leaked or lost Donna token.** `php8.4 artisan donna:token --revoke=orc-runs` (or `mac-orc`, `cloud-orc`) kills it at once. Make a new one (step 2 or 7, or the `cloud-orc` one in [claude-code-environment.md](claude-code-environment.md#the-mockup-skills)) and put it where the old one was: on the Mac in `~/.claude/settings.json`, in an environment by deleting its network secret and adding it again.
- **A leaked GitHub token, or a new release of Donna's plugins.** See [claude-code-environment.md → Changing things later](claude-code-environment.md#changing-things-later).
- **A leaked fire token.** On the scheduled task: **Edit**, the API trigger, **Regenerate**. The old token stops working at once. Run `donna:claude-code` again with the new token.
- **A new repository.** Add it to the scheduled task (step 4.4), install the Claude GitHub App on it if it doesn't have it, and give the runs' GitHub token access to it ([claude-code-environment.md](claude-code-environment.md#changing-things-later)).
- **Stopping all runs for a while.** Pause the scheduled task on claude.ai, or delete its API token. Donna's fires then fail, and she tells you runs aren't starting. Nothing in Donna's queue is lost.

## When something is off

| What you see | Cause | Fix |
|---|---|---|
| Donna says runs aren't starting | Fires are failing or being rejected: the token or URL is wrong, the task is paused, or your usage window is spent | `donna:claude-code --status` shows the last error. A `401` or `404` means run step 5 again. If usage is spent, nothing to do: Donna fires again after 15 minutes, then hourly after three tries, and the run starts once the window resets. claude.ai/settings/usage shows where you are. |
| A run's setup fails, or it can't load `donna-run`, use `gh`, reach a host or reach Donna, or its tests can't reach Postgres | Something in the `donna-runs` environment | [claude-code-environment.md → When something is off](claude-code-environment.md#when-something-is-off). |
| A run can't push or open a pull request | The Claude GitHub App isn't installed on that repository | Install it (github.com/apps/claude) and tell Donna to go. |
| Donna brings a run's question saying no checkout matches the task's repository | That repository isn't on the scheduled task's list | Step 4.4. Then tell Donna to go. |
| Donna says a run has stalled | No push or pull request activity for `DONNA_CODE_STALL_HOURS` | Open the session link she gives. Tell her to stop it, then go when you want it run again. She never retries on her own. |
| `code_search` says ripgrep isn't installed | Step 1 wasn't done on this server | Step 1. |

Next: [verify-setup.md](verify-setup.md#code-tasks).

---

[← All setup instructions](README.md)

## Verified runs

| Date | Task | PR | Notes |
|---|---|---|---|
| 2026-12-05 | 1 | #24 | First real Code Task run: a ready task went to a pull request without Josh starting it. |
