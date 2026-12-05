# Checking it worked

After setup, and again after anything big changes on the server.

## Right away

- `https://donna.joshevensen.com/up` answers 200. If not, the site or its certificate isn't set up ([forge-site.md](forge-site.md)).
- `https://donna.joshevensen.com` shows Donna's icon and a sign-in form.
  - A 500 instead means the web app wasn't built: check the deploy script has its `npm` lines ([forge-site.md](forge-site.md)).
- **Sign in.** Enter your address, press **Email me a code**, and type the code from the email.
  - No email: [mail.md](mail.md). To get in anyway, `php8.4 artisan donna:login` on the server prints a code; enter it with **I already have a code**.
  - The right code only ever gets "Something went wrong": `SANCTUM_STATEFUL_DOMAINS` doesn't match the site's address ([environment-variables.md](environment-variables.md)). The code isn't used up by those tries.
  - The code is accepted and you are straight back at the sign-in form: `SESSION_SECURE_COOKIE=true` on a site without its certificate, or opened over `http://`.
  - A "New sign-in to Donna" email follows every sign-in. That is working as intended.
- **Send her a message.** Your message appears at once, three dots bounce, and a reply arrives.
  - If the dots go on forever, the queue worker isn't running ([queue-and-scheduler.md](queue-and-scheduler.md)).
  - If the thread says "Donna couldn't reply", read the end of `storage/logs/laravel.log` on the server. A wrong API key is the usual cause. **Try again** asks her for the same reply; it does not send your message twice.
- **Close the tab and open it again.** You are still signed in. If not, `SESSION_LIFETIME` is still `120` ([environment-variables.md](environment-variables.md)).
- **Get a notification.** With the app installed and notifications on ([web-push.md](web-push.md)), send a message and lock the phone. Her reply arrives as a notification.
- Ask her "what did you cost me today?" A non-zero answer means cost tracking is recording.
- Write `@` in front of a name she doesn't know ("lunch with @Dave on Friday"). She should ask who that is.

## Files

After Phase 3 is deployed and [storage.md](storage.md)'s check has printed `ok`:

- **Attach a markdown file.** Tap the plus, **Choose a file**, pick a `.md` file, and send it with "here are my notes". A chip appears above the text, the message shows the file as a card, and she answers about what is in it.
  - The chip says "Couldn't upload" for a PDF or a photo but text files work: the Space isn't reachable ([storage.md](storage.md)).
  - The chip says "Too large. Max 10 MB" for a file under 10 MB: the server's upload limits ([forge-site.md](forge-site.md), step 7).
- **Edit it together.** "Replace X with Y everywhere in that file." Her reply has a card that says what changed. Tap it: the viewer shows the new text.
- **Edit it yourself.** In the viewer press **Edit**, change a line, **Save**. Then tell her "I changed it, carry on" and ask what you changed. She should know without being told.
- **See it kept.** Give her something to keep ("this is my vendor notes file, I'll be coming back to it"). She says she kept it and its card shows **Kept**. Flip the switch in the viewer off and on: the badge follows.
- **Get it back.** Much later, or after other talk, ask about something only that file says. She answers from it, and "sources" on her reply lists the file and the section. Tap that source: the file opens.
- **Undo and delete.** "Undo that" after one of her edits puts the text back. "Delete that file", then "bring it back".
- **A CSV.** Attach a Stripe or Shopify export and ask for a total. Check her number against the export. (She gets it from a query run in code, not by adding it up herself.)
- **A PDF.** Attach a real Stripe or Shopify PDF, open it in the viewer, and read the text she was given. The columns of a table should be apart, each amount under its heading. If the cells run together, `pdftotext` isn't installed ([forge-server.md](forge-server.md)). **This is the one check that has never been run on your real files.**
- **A scan.** Attach a scanned PDF or a photo of a receipt and ask what it says. Then, a few messages later, "look at that receipt again".
- `/files` lists kept files, then recent ones, without her.
- Ask "what did you cost me today?" after keeping a long file: the number includes embedding it.

## GitHub

After Phase 4 is deployed and [github-app.md](github-app.md) has been followed. None of these has been run against real GitHub yet: the build could only test against copies of GitHub's payloads.

- **The first sync finished.** `php8.4 artisan donna:github --status` on the server shows `connected`, both accounts `allowed`, no repos "not read yet", and nothing "waiting to be embedded".
- **`/repos` lists your repos**, and an archived repo isn't among them. A fork isn't either.
- **Put a repo in a project.** Tell her "fibermade-app and fibermade-website are part of Fibermade". `/repos` then groups them under Fibermade, and `/projects` shows Fibermade's line: its open issues, how many have a pull request, and a mark per open pull request for its CI. Check the counts against GitHub.
- **A test push shows up within a minute.** Edit a line of a README or a doc on a repo's default branch on GitHub and commit it. Within a minute or two, `/doc {repo} readme` shows the new text.
  - If it takes up to an hour, webhooks aren't arriving and only the hourly catch-up is: see the table at the end of [github-app.md](github-app.md).
- **An issue, as written.** Open a repo with `/repos`, then an issue Orc built: its body with the Decisions table drawn as a table, its comments in order with Orc's in the quieter style, and the linked pull request with its CI at the top. Compare it with the same issue on GitHub. **GitHub**, at the top right, opens it there.
- **A pull request's CI.** Open a pull request with a failed check from the repo's Pull requests tab. The CI section names each check. Push a fix: once the new run finishes, it turns to passing without you doing anything, and the old failure is gone.
- **Close an issue on GitHub.** Within a minute or two it has left the repo's Issues tab and the project's count.
- **Delete a comment on GitHub.** Open that issue again: the comment is gone.
- **Ask her.** "What's the state of my projects?", then "what's left on #42?" for a real issue, then "what did we decide about storage in the vision?". Each answer should match GitHub, and **sources** on a reply lists the repo text she was given; tapping one opens it.
- **Ask her how Orc does something** ("what does Orc do when CI fails?"). She should read it from the hexbyte repo's docs, not guess.
- **A repo with no project.** If one has been pushed to in the last 90 days, she should propose a project for it when it fits the conversation, once.
- **Milestones.** "What's left before {a milestone's due date}?" only has an answer if the issues are in a milestone with that due date. Fibermade's issues may not use milestones yet *(unverified)*; if they don't, she will say there is nothing, which is true.
- **It costs nothing to look.** `/tasks`, `/drafts`, `/doc`, `/repos` and `/projects` don't move the spend line under the input. Asking her does.
- **Is it syncing?** Ask her "is GitHub syncing?". She only brings it up herself when it is failing.

## Actions and approvals

After [github-app.md, step 7](github-app.md#7-let-donna-write-to-github): `donna:github --status` says each account `can write`. Use a private repo and an issue you don't mind a test comment on. None of this has been run against real GitHub, so every line here is *(unverified)* until you have done it once.

- **A comment waits for your tap.** Ask "comment on donna #1: testing approvals". Under her reply is a card: "Comment on donna #1", the issue's title, the exact words, **Approve** and **Decline**. On GitHub the issue has no new comment yet.
- **Approve posts it once.** Tap **Approve**. The card reads "Posted · View on GitHub", and the link opens the comment, posted by the App with a `bot` tag. Reload the page: the card still says Posted and has no buttons.
- **Decline drops it.** Ask for another comment and tap **Decline**. The card reads "Declined. Nothing was posted.", and GitHub has nothing new.
- **A changed draft replaces the old one.** Ask for a comment, then say "shorter". A second card appears, and the first reads "Replaced by a newer draft" with no buttons.
- **No issues or labels.** "File an issue on donna: test idea" or "label donna #1 bug" gets no card: she says she doesn't do that (retired in Phase 6; an idea becomes a Code Task).
- **`/decline`.** Ask for two comments without tapping either, then type `/decline`. Both cards read Declined, and she says how many there were.
- **A public repo still asks.** Ask for a comment on an issue in a public repo. It gets a card whatever you have granted, and the card says the repo is public.
- **The notification.** With the app closed and notifications on, ask for a comment from another device. The push reads "Approval needed: Comment on donna #1", and tapping it opens the chat with the card waiting.
- **Trust, the long way.** After ten comments approved as she wrote them in one repo, her next reply offers to stop asking there. Say yes: a card asks "Stop asking before commenting in donna?" with **Stop asking** and **Keep asking**. Nothing is granted until you tap. After **Stop asking**, the next comment in that repo is posted at once and her reply ends "Commented on donna #1. View on GitHub". A comment in another repo still gets a card.
- **Trust, the short way.** You don't have to wait for ten: say "just handle comments on donna from now on" and the same card appears.
- **Taking it back.** Say "ask me before commenting on donna again". No card: her reply shows "Trust taken back: comments on donna", and the next comment there gets a card again.
- **A mention still asks.** While she is trusted in a repo, ask for a comment that @mentions someone. It gets a card, which says why.
- **Forgetting after reading GitHub.** Ask her to read an issue and, in the same message, to forget something she knows. A card lists the fact (and any earlier versions of it) with **Forget it** and **Decline**; nothing is forgotten until you tap. "Forget that" in a message where she reads nothing from GitHub or the web forgets at once, as before.
- **The log.** On the server, the query under [operating.md](operating.md#what-she-did-the-action-log) lists everything above, each with whether you approved it.

## Code tasks

After Phase 6.1 is deployed and [code-runs.md](code-runs.md) has been followed. The builds tested all of this against a faked `/fire`, GitHub's sample payloads, and the requests the plugins' own client makes. These are the parts only a real run can show.

- **Donna reads code.** Ask her something only the source answers ("where does Donna price a reply?"). She should quote the file and the lines, with a link to the file on GitHub.
- **A spec, start to finish.** Pick something small and real, in a repository with CI. Tell Donna you want it built. She proposes a tier and interviews you. Check that saying "ready" while the spec still has an open question is refused, and that it works once the question is answered.
- **It starts by itself.** Within a minute of "ready", a session appears on claude.ai/code, running `/donna-run:build`. Donna's queue ("what are you working on?") shows the task `building`, with that session's link. Open the link: it should be the run's session. The link is built from the session's ID, a pattern seen in an ordinary cloud session but not yet in a scheduled task's run; if it opens the wrong page or none, the claim still worked, so tell Donna's maintainer.
- **The draft PR comes first.** A draft pull request titled `Task {id}: {title}`, whose body starts with the `donna:task` marker, on a `donna/task-{id}-…` branch, appears on GitHub before any code. Its only commit is empty. If GitHub refused that, the run says so: tell Donna's maintainer.
- **Review.** When the run finishes, the PR is marked ready, CI is green, and the next time you talk to her Donna tells you, with the link. Only a question pushes to your phone; everything else waits for your next message. The body reads in two minutes: each acceptance criterion with its test.
- **A revision.** Comment on the PR, then tell Donna to go. The same PR gets a new push, and each comment gets a reply. A comment from another account (on a public repository) is ignored.
- **A question.** Give a task a spec with a real ambiguity left in it. The run should comment one question on the PR and stop, and your phone gets one push with that question, not two.
- **Merge.** Merge the PR yourself. The task becomes `done`, and the next task in that repository starts on its own.
- **Two at once.** With ready tasks in two repositories, both start. If the second never starts, or fails on usage, set `DONNA_CODE_RUNS=1` ([code-runs.md](code-runs.md#settings)).
- **A mockup.** For a `ui` task, run `/donna:mockup {id}` on your Mac, then `/donna:update {id}`. Back in the chat, Donna lists what arrived. After the build, she shows the run's screenshots beside the mockup.
- **Usage.** claude.ai/settings/usage after a few runs shows what they cost. Donna can't see it. Her cost report shows runs and minutes, not dollars.

## On the iPhone

These can only be checked on the phone itself:

- **The pickers, in the installed app and in a Safari tab.** **Choose a photo** opens the photo library and the photo arrives as a JPEG (a HEIC original is converted by iOS). **Choose a file** opens Files, possibly after iOS's own menu, and `.md`, `.csv`, `.json` and `.pdf` files can all be picked.
- **The viewer.** It covers the whole screen, the chat behind it can't be scrolled or tapped, and a long file scrolls inside it.
- **Edit mode.** Tapping the text raises the keyboard, the text area shrinks to sit above it, **Cancel** and **Save** stay visible, and the page doesn't zoom.
- **A PDF's "Open original"**, in Safari and in the installed app. In the installed app, check it opens without asking you to sign in and that there is a way back.
- **A repo, an issue, a pull request and a doc in the viewer.** `/repos`, tap a repo, tap an issue, tap its pull request. Each covers the whole screen; the back arrow at the top left goes back one step and the cross closes it. The three tabs are easy to hit. A wide table in an issue (Orc's Decisions) scrolls sideways inside itself without moving the page.
- **`/tasks` and `/drafts` on the phone.** Type each: the rows sit under a repo heading (and a status heading for `/tasks`), a long title wraps without widening the page, and a `PR #25` link opens the pull request on GitHub.
- **`/doc` from the command list.** Tap `/`, tap `/doc`: it goes into the field followed by a space and the keyboard stays up for the repo and doc name. When it opens the viewer, the keyboard drops.
- **"GitHub"** at the top right of the viewer opens the issue or doc on GitHub, in Safari or the GitHub app, and there is a way back to Donna from the installed app.

- **An approval card**: its text wraps inside the card without widening the page, a long draft scrolls inside its own box with the buttons still in reach, and **Approve** and **Decline** are easy to tap apart from each other.

- **The keyboard, in the installed app and in a Safari tab.** Tap the input: it opens three lines tall and sits directly above the keyboard, with the newest message still visible above it. Type until it grows to six lines, then scrolls. Send: the keyboard stays up. Tap the thread or swipe the keyboard away: the input drops back to the bottom as a slim bar, with no gap under it and nothing cut off. The page behind never scrolls or bounces.
- **The top of the screen** in the installed app: messages scroll up to the status bar and stop under it; the clock stays readable.
- **Signing in with the code**, typed into the installed app after reading it in Mail. Coming back from Mail should land on the code field.
- **The link in the email**, opened from Mail on the phone. It opens Safari and says that it signs in Safari, not the app. You should not end up signed in to the wrong place without being told.

## The morning after

Daily extraction runs at 03:00 in `DONNA_TIMEZONE`. By morning, on the server:

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan tinker --execute 'echo App\Models\ExtractionRun::latest("id")->first()?->status->value;'
```

That prints `applied`. If it prints `submitted`, the batch is still processing and the check will pick it up within the day. If it prints `failed`, see `error` on that row and `storage/logs/laravel.log`. If it prints nothing, the scheduler isn't running ([queue-and-scheduler.md](queue-and-scheduler.md)).

Then ask her something you told her yesterday and see whether she knows.

## Failed jobs

```bash
cd /home/forge/donna.joshevensen.com/current && php8.4 artisan queue:failed
```

Lists anything that gave up after its retries. The web app also shows a strip above the input ("Something failed behind the scenes…") while any failed job exists; it goes away once they are cleared with `php8.4 artisan queue:flush`.

---

[← All setup instructions](README.md)
