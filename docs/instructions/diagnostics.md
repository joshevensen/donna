# Diagnostics environment

How Claude Code, in a cloud session, can analyze how Donna is working (what she was given for a reply, what retrieval left out, memory quality, what the daily extraction decided) without you copying anything out of the database. Donna's side is a read-only API at `/api/v1/diagnostics`; this file sets up the other side. It is separate from the runs' environment on purpose: a code run reads untrusted text from repositories and must never hold a token that can read your memory.

| What | Where it lives | Lets |
|---|---|---|
| A Donna token with the `diagnostics` ability | A network secret on the `donna-diagnostics` cloud environment | Sessions in that environment `GET` `/api/v1/diagnostics/*`, and reach nothing else of Donna's |
| The `donna-diagnostics` cloud environment | claude.ai | Sessions start with Donna's repository, the `donna-diagnostics` skill and a network that reaches only Donna |

## Before you start

- This change is deployed, and `php artisan migrate` has run on the server ([operating.md](operating.md)).
- You can sign in to the server as `forge`.

## 1. Make the token

On the server, in `/home/forge/donna.joshevensen.com/current`:

```bash
php artisan donna:token donna-diagnostics --abilities=diagnostics
```

It prints the token once. Keep it on screen for step 3. A `diagnostics` token can only `GET` under `/api/v1/diagnostics`; every other route refuses it, and the diagnostics routes refuse every other token (a full token, a `code-tasks` token, the web app's session). It can read your memory, so it carries no other ability and goes only where step 3 puts it.

## 2. Create the environment

On claude.ai/code, the environment selector, **Add environment** *(unverified: the screen labels come from Anthropic's documentation and change)*:

1. **Name**: `donna-diagnostics`.
2. **Repositories**: `joshevensen/donna`, so the session has the skill and the code to read.
3. **Network access**: **Limited**. **Allowed domains**, one per line (the **host allowlist**):

   ```text
   donna.joshevensen.com
   github.com
   ```

   Donna's host is for the API. `github.com` is for cloning the repository. Nothing else: no package managers, so a session misled by text it read can't send your memory anywhere you didn't list.
4. **Environment variables**, one line, a plain variable (not a secret):

   ```text
   DONNA_DIAGNOSTICS_URL=https://donna.joshevensen.com/api/v1/diagnostics
   ```

5. **Network secrets** → **Add secret**:
   - **Secret type**: **Bearer**.
   - **Allowed websites**: `donna.joshevensen.com`.
   - **Header name** `Authorization`, **Prefix** `Bearer`. Leave both at their defaults.
   - **Value**: the token from step 1.
   - **Add**. You can't see the value again. To change it, delete the secret and add it again.
6. **Setup script**: leave empty.
7. **Save**.

The session never sees the token: Anthropic's network proxy adds the `Authorization` header to every request it sends to Donna.

## 3. Check it

Start a session in `donna-diagnostics` and ask it to use the `donna-diagnostics` skill to list your last five messages. It should call `GET $DONNA_DIAGNOSTICS_URL/messages?limit=5` and show them. A `403` means the secret is missing or is a different kind of token; a `401` means it was revoked.

## Changing things later

- **Rotate or revoke the token.** `php artisan donna:token --revoke=donna-diagnostics` stops it at once. Make a new one (step 1), then delete the environment's network secret and add it again.
- **A leaked token** can read your memory until you revoke it. Revoke first, then rotate.

[← All setup instructions](README.md)
