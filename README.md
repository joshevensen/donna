# Donna

**D**istinctly **O**pinionated & **N**o-**N**onsense **A**ssistant

Donna is a self-hosted AI agent I built to be my chief of staff. She keeps one memory across my whole life, so she knows my work, my projects and the people in it. She stays three steps ahead and holds me to what I say I'll do. As she earns my trust, she gets the authority to act on my behalf.

Think JARVIS, but she has to earn the keys: built for one person, around exactly how I work.

---

## One conversation, forever

There are no threads, no projects and no "new chat" button. I talk to Donna about anything, any time, and it all stays one conversation, the way it would with a person. When an old topic comes back, she opens with where we left it: *"Last time on Fibermade, three weeks ago, you'd just decided X."*

## She remembers

Memory is the product. I tell Donna something once and she keeps it. She remembers what we've said, what she's learned about me, the people in my life and the files I've given her. Every message draws on all of it, so the longer I use her, the better she gets.

## She has opinions

Donna is a thinking partner first. She pushes back when I'm wrong, says when she doesn't know, and doesn't celebrate mediocre ideas. She's concise by default and honest rather than confident.

## She holds me to it

When I say I'll do something, Donna tracks it. If it stalls, she calls it out. Dropping a goal is fine; drifting isn't.

## She does the work

Donna reaches into the tools I live in, starting with GitHub. She watches my code projects, knows which issues are ready, and keeps the work moving. When I'm away, she can hand a specced issue to Claude Code and come back with a pull request.

## Autonomy is earned

Like any new assistant, Donna asks before acting and earns the right to stop asking. Anything reversible she can do freely. Anything external or irreversible waits for my yes until she's proven she gets it right.

## Mine, entirely

Donna runs on my own server. My data lives there, my credentials stay encrypted there, and nothing is stored by third parties. She's a personal tool, not a product: there's no pricing and no customers, only what's useful to me.

---

## Where she is today

Donna chats on the web from my Mac and my iPhone, in one conversation with one memory. She keeps and reads my files, follows my GitHub projects, and comments on them once I approve, earning trust per action. She turns specs we write together into Code Tasks, and Claude Code builds them unattended and leaves a pull request for me to merge. Next come ways to test her against my real conversations and to pick her models by cost and capability, then the rest of my day: reminders, travel, email and native apps. The full road is in [`docs/phases.md`](docs/phases.md).

## Learn more

- [Vision](docs/vision.md): what Donna is and why (the source of truth)
- [Phases](docs/phases.md): the build order and where things stand
- [Domain](docs/domain.md): the concepts and the rules that always hold
- [Design](docs/design.md): palette, icon, type and components
- [Setup](docs/instructions/README.md): everything outside the repo, from keys and hosting to installing Donna on an iPhone

## Working on it

```
composer dev                              The app, the queue worker, the log and Vite with hot reload
php artisan test --parallel               The API's tests (needs Postgres with pgvector)
npm test                                  The web app's unit tests
npm run build && npm run test:e2e         A few flows through the built web app, with the API faked
```
