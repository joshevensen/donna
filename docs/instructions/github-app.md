# Donna's GitHub App

How Donna sees your code: your repos, their issues, pull requests, comments, CI and docs, copied into her own database and kept current by GitHub itself. She reads, and once you allow it (step 7) she comments, each comment approved by you. Nothing here lets her label, merge or create anything.

It is a **GitHub App** that you create, own and install on two accounts: your own (`joshevensen`) and the `ptrnformat` org. Its three secrets (an App ID, a private key and a webhook secret) are typed into one command on the server, which stores them encrypted in the database. They are never put in the environment file, a chat with Donna, or the repo.

**Nobody has followed these steps yet.** They were written from GitHub's documentation, so every screen label is marked *(unverified)* until you have been through it once. When a label differs from what you see, the goal of the step is what matters; fix the file afterwards.

## Before you start

- The site is deployed with this phase's code, its migrations have run, and the queue worker and scheduler are running ([forge-site.md](forge-site.md), [queue-and-scheduler.md](queue-and-scheduler.md)).
- You can sign in to the server as `forge`.
- You are an owner of the `ptrnformat` org on GitHub.
- `DONNA_GITHUB_ACCOUNTS` is right. Its default is `joshevensen,ptrnformat`, so there is nothing to set unless that changes ([environment-variables.md](environment-variables.md)).

## 1. Make a webhook secret

On your Mac:

```bash
openssl rand -hex 32
```

Copy what it prints. You will paste it twice in the next ten minutes: into GitHub in step 2, and into the server in step 4. It doesn't need keeping after that.

## 2. Create the App

1. On GitHub, open your own **Settings** (your picture, top right), then **Developer settings** at the bottom of the left column, then **GitHub Apps**, then **New GitHub App** *(unverified)*.
2. Fill in:

| Field | Value |
|---|---|
| **GitHub App name** | `Donna Dispatch`, or anything: the name has to be unique across GitHub, so yours may need to differ |
| **Homepage URL** | `https://donna.joshevensen.com` |
| **Callback URL**, **Setup URL** | Leave empty |
| **Expire user authorization tokens**, **Request user authorization (OAuth) during installation** | Leave as they are; Donna doesn't sign in as you |
| **Webhook → Active** | On |
| **Webhook URL** | `https://donna.joshevensen.com/api/webhooks/github` |
| **Webhook secret** | The secret from step 1 |
| **SSL verification** | Enabled |

3. Under **Permissions → Repository permissions**, set these six as shown and leave everything else at **No access** *(unverified: the names)*:

| Permission | Set to | Why |
|---|---|---|
| **Metadata** | Read-only | Which repos exist. GitHub requires it and may have set it for you |
| **Contents** | Read-only | READMEs and the markdown in `doc` and `docs` folders |
| **Issues** | **Read and write** | Reading issues, their comments and milestones. Writing is what lets Donna comment, only after you tap Approve (or once you have granted her trust for it in that repo) |
| **Pull requests** | Read-only | Pull requests, reviews and review comments |
| **Checks** | Read-only | CI results reported as check runs (GitHub Actions) |
| **Commit statuses** | Read-only | CI results reported as statuses (older services) |

If you created the App before Donna could write (Issues was Read-only), change it in [step 7](#7-let-donna-write-to-github).

Leave **Organization permissions** and **Account permissions** at No access.

4. Under **Subscribe to events**, tick these eleven *(unverified: which appear depends on the permissions above, so set those first)*:

   **Repository**, **Push**, **Milestone**, **Issues**, **Issue comment**, **Pull request**, **Pull request review**, **Pull request review comment**, **Check suite**, **Check run**, **Status**.

   You won't find **Installation** in the list. GitHub sends installation events to every App without being asked *(unverified)*.

5. Under **Where can this GitHub App be installed?**, choose **Any account**.

   This is what lets it be installed on `ptrnformat`: an App limited to "Only on this account" can't be installed on an org *(unverified; if GitHub does let you install a private App on an org you own, choose "Only on this account" instead and tell Donna's maintainer, since the doc assumed it couldn't)*. "Any account" means a stranger who found the App could install it too. That is harmless: Donna only reads installations on the accounts named in `DONNA_GITHUB_ACCOUNTS`, records any other as ignored, and never fetches or stores anything from it.

6. Press **Create GitHub App**.

## 3. Get its ID and its private key

You are now on the App's settings page.

1. Note the **App ID**, a number near the top under **About** *(unverified)*. It is not the Client ID.
2. Scroll to **Private keys** and press **Generate a private key**. Your browser downloads a `.pem` file.

## 4. Give Donna the three secrets

On the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:github
```

It asks for three things:

1. **App ID**: the number from step 3.
2. **Private key**: open the `.pem` file in a text editor on your Mac, copy all of it (from `-----BEGIN RSA PRIVATE KEY-----` to `-----END RSA PRIVATE KEY-----`), paste it, then press **Ctrl+D** *(unverified: pasting many lines over SSH; if it won't take the paste, see below)*.
3. **Webhook secret**: the secret from step 1. It isn't shown as you paste.

The command checks the ID and key with GitHub before it saves anything. On success it prints `Connected to the GitHub App "…"`, and then, because the App isn't installed anywhere yet, that it isn't installed on `joshevensen` or `ptrnformat`. That is expected.

Then delete the `.pem` file from your Mac, or keep it in your password manager. Donna has her own encrypted copy.

**If the paste doesn't work**, copy the file to the server instead and point the command at it:

```bash
scp ~/Downloads/donna-dispatch.*.private-key.pem forge@donna.joshevensen.com:/home/forge/donna-key.pem
```

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:github --key=/home/forge/donna-key.pem && rm /home/forge/donna-key.pem
```

**If it says GitHub didn't accept the App ID and private key**, nothing was saved. The usual causes are the Client ID typed instead of the App ID, or a key from a different App. Run it again.

## 5. Install the App on both accounts

1. On the App's settings page, open **Install App** in the left column *(unverified)*.
2. Next to `joshevensen`, press **Install**. Choose **All repositories**, then **Install**.
3. Go back to **Install App**, and do the same for `ptrnformat`.

"All repositories" is what makes a repo you create next month show up without you doing anything.

Each install sends Donna a webhook, and she starts reading that account in the background. Forks are skipped, and archived repos are noted but not read.

## 6. Check the first sync

On the server, a minute or two later:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:github --status
```

You are looking for:

- **Status** `connected`.
- **Installed on joshevensen** and **Installed on ptrnformat**, both `allowed`.
- **Repos** climbing to about thirty, and "not read yet" falling to 0.
- **Searchable pieces**, with "waiting to be embedded" falling to 0 over the next few minutes.

If an account is missing, the install webhook didn't arrive. This finds the installations by asking GitHub, and reads them:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:github --sync
```

Then in the web app, type `/repos`. Your repos should be listed. They will all be under **Not in a project** at first: tell Donna which project each belongs to ("the fibermade-app and fibermade-website repos are part of Fibermade"), or let her propose one.

**While the first sync runs, a reply can wait.** There is one queue worker, and it reads one repo at a time between replies, so a reply sent in those first minutes can take up to a minute or two longer than usual *(unverified: not timed against your real repos)*.

The rest of the checks, including a test push, are in [verify-setup.md](verify-setup.md#github).

## 7. Let Donna write to GitHub

Skip this if you created the App with **Issues: Read and write** in step 2 and installed it afterwards: `--status` (below) will already say it can write.

Donna comments on issues and pull requests through the same App. That needs one permission raised, and then **each account's owner has to accept the change**. Until an account accepts, its installation stays read-only: Donna keeps reading it as before, and tells you she can't write there yet when you ask her to.

1. On GitHub, open your **Settings → Developer settings → GitHub Apps**, and **Edit** next to Donna's App *(unverified)*.
2. Open **Permissions & events** in the left column. Under **Repository permissions**, change **Issues** from Read-only to **Read and write**. Change nothing else, and leave the events as they are *(unverified)*.
3. Press **Save changes** at the bottom. GitHub warns that the owner of each account the App is installed on will be asked to accept the new permission *(unverified)*.
4. **Accept it on your own account.** GitHub emails you "Donna Dispatch is requesting updated permissions" *(unverified: the subject)*. Follow its link, or go to **Settings → Applications → Installed GitHub Apps**, press **Review request** next to the App *(unverified)*, and **Accept new permissions**.
5. **Accept it on `ptrnformat`.** The same, on the org: open the org's **Settings → GitHub Apps** *(unverified: it may be under Third-party Access → GitHub Apps)*, press **Review request**, and accept. The email for this one goes to the org's owners.
6. On the server, check what GitHub now allows (this asks GitHub each time it is run):

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan donna:github --status
```

Each account's line should end `can write (comments)`. One that still says `read-only: the new permissions haven't been accepted there yet` hasn't been accepted on that account (steps 4 and 5). Donna hears about an acceptance from GitHub straight away, and also asks GitHub herself the next time you ask her to write somewhere she thinks she can't, so there is nothing else to run.

**Comments on pull requests.** GitHub's documentation says write access to Issues is enough to comment on a pull request, and nothing more is set above. If Donna can comment on issues but a comment on a pull request fails with "GitHub hasn't given Donna's App write access", set **Pull requests** to **Read and write** as well, save, and accept it on both accounts again (steps 2 to 5) *(unverified: nothing here has been run against real GitHub; tell Donna's maintainer if you needed this, so the instructions can say so)*.

What Donna does with this is in [verify-setup.md](verify-setup.md#actions-and-approvals), and how to read back what she did is in [operating.md](operating.md#what-she-did-the-action-log).

## Good to know

- **What is written.** One thing, and only in repos she already reads: a comment on an issue or pull request. Each waits for your tap on a card in the chat until you have granted her trust for comments in that repo. She can't file issues, change labels, edit, delete, close, reopen or merge: no code does those. (Filing issues and changing labels were in Phase 5 and retired in Phase 6, when work moved to Code Tasks.) What she posts is posted by the App (it shows as the App's name with a `bot` tag), not under your name.
- **What is read.** Every repo on the two accounts that isn't archived and isn't a fork: its issues and pull requests (open and closed), their comments, milestones, CI on each open pull request, every README, and markdown under a `doc` or `docs` folder or `.orc/decisions/`. From a repo that is a Claude Code plugin marketplace (`hexbyte`, and her own `donna`), also the markdown under `plugins/`, which is how she knows how Orc and her own plugins work. Never anything in `vendor`, `node_modules`, `bower_components`, `dist` or `build`. The code itself isn't copied into the database: from Phase 6 she reads it from a shallow copy of each repo's default branch on the server, refreshed on every push to it and hourly ([code-runs.md](code-runs.md#1-give-the-server-ripgrep)).
- **How current it is.** GitHub tells Donna about each change as it happens; she is usually current within a minute or two. Once an hour she also asks for anything that changed, in case a webhook was missed, and once a week (Sunday, 04:30) she checks for things deleted on GitHub.
- **A doc over 500 KB** is listed but not stored.
- **What it costs.** No model is called to sync. The text is embedded so she can search it: a few million tokens the first time, which is cents, and inside Voyage's free allowance *(unverified against your Voyage account's rate limits; if embedding is refused, the pieces are still found by their words, and it is tried again every hour)*.
- **The secrets are encrypted with `APP_KEY`.** If `APP_KEY` is ever changed, or the database is restored onto a server with a different one, run `php artisan donna:github` again.

## Changing things later

- **A new account.** Add it to `DONNA_GITHUB_ACCOUNTS` in the site's environment (your own account stays first), redeploy, install the App on it, and run `php8.4 artisan donna:github --sync`.
- **A new webhook secret or private key.** Change it on the App's settings page (generate a new key before deleting the old one), then run `php8.4 artisan donna:github` again with all three values. Until you do, deliveries are refused and nothing new arrives.
- **Taking write access away.** Set **Issues** back to Read-only on the App's **Permissions & events** page. Lowering a permission takes effect at once on GitHub, with nothing to accept *(unverified)*. Donna finds out at the next hourly catch-up, or sooner if you run `donna:github --status`. Until then she may still put up a card, and approving it fails with "GitHub hasn't given Donna's App write access". Nothing is posted either way.
- **Disconnecting.** Uninstall the App from each account (**Settings → Applications → Installed GitHub Apps → Configure → Uninstall**) *(unverified)*. Donna marks those repos as out of reach and stops listing them. Her copies stay in the database.

## When something is off

| What you see | Cause | Fix |
|---|---|---|
| `--status` says the App isn't connected | The command in step 4 hasn't succeeded on this server | Step 4. |
| An account shows `ignored` | Its name isn't in `DONNA_GITHUB_ACCOUNTS`, or is spelled differently | Fix the variable, redeploy, then `donna:github --sync`. |
| Repos stay "not read yet" | The queue worker isn't running | [queue-and-scheduler.md](queue-and-scheduler.md). |
| Status `failing`, with a "Last error" | A sync gave up after three tries. Donna will also tell you if you ask her whether GitHub is syncing | Read the error: it names the repo. It clears by itself the next time that repo syncs cleanly, which the hourly catch-up tries; `donna:github --sync` tries at once. |
| A change on GitHub doesn't show up for up to an hour | Webhooks aren't arriving, and only the hourly catch-up is | On the App's settings page open **Advanced → Recent Deliveries** *(unverified)*. A red delivery with `401` means the webhook secret on GitHub and the one Donna has differ: set a new one in both places (above). **Redeliver** is always safe; Donna applies each delivery once. |
| Donna says "GitHub hasn't given Donna's App write access on …" | That account hasn't accepted the App's new permission, or Issues is still Read-only on the App | [Step 7](#7-let-donna-write-to-github). `donna:github --status` shows which account. |
| A card you approved says "Unknown whether it was posted: check GitHub" | GitHub's answer was lost (a timeout, or the server restarted mid-call). Donna never sends the same thing twice, so she doesn't know | Look at the issue on GitHub. If it isn't there, ask her again. |
| "Waiting to be embedded" never reaches 0 | Voyage is refusing or down | [voyage-api-key.md](voyage-api-key.md). Search by words still works meanwhile. |
| The strip above the input says something failed behind the scenes | A sync job gave up | `php8.4 artisan queue:failed` names it. `php8.4 artisan queue:retry all` runs it again. |

Next: [verify-setup.md](verify-setup.md).

---

[← All setup instructions](README.md)
