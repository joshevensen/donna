## Text from the database shown as markdown in a Donna bubble
- escape markdown metacharacters before building the string — #11 — names can come from model extraction; a name must never become a link or formatting

## Formatting data the API returns for the web app
- the API returns JSON; the web app formats it in a pure `resources/js/lib` function — #11 — `CLAUDE.md`: the API is JSON only and the native app will read the same endpoints
- the API returns JSON; the web app formats it in a pure `resources/js/lib` function — task 38 — the header figures and project counts are worded in `lib/costs.ts` and `lib/projects.ts`

## ARIA role for a list of command buttons
- a plain `<ul>` with `aria-label`, no listbox/menu role — #11 — listbox needs `option` children; buttons inside a list need no extra role

## Endpoint that passes another class's report straight through
- test the endpoint's auth and shape only; the class's own test owns its logic — #11 — `CLAUDE.md`: prune tests that catch the same defect

## Arithmetic on a dollar figure the app shows
- integer cents, rounded half up, formatted back to dollars at the end — task 38 — the month total and its projection come from the same rounded cents, so they never disagree

## A field only the single-item endpoint should carry
- `whenLoaded()` on the relation the `show` action alone loads — task 38 — the index stays light with no flag passed from the controller
- `whenLoaded()` on the relation the `show` action alone loads — task 44 — the task view's attachments ride on `show` like its spec; the list stays as it was

## Leaving some rows out of a list when a migration isn't allowed
- a query scope (`whereNotExists` on the linking tables) applied where the list is built, not a global scope — task 44 — lookups by id must still reach the rows; a jsonb `meta` mark covers rows whose link is deleted

## A change Josh makes himself from the web app (not Donna)
- call the same service method Donna's tool calls, without logging an Action — task 45 — rename, keep and edit from the app already aren't Actions; Actions is the log of what Donna changes

## A destructive button in the web app
- outlined in Error red, not an Accent fill, with a confirmation that names the thing — task 45 — design.md reserves Accent fills for send

## A field on a shared ref only one screen needs
- add it in that screen's resource on top of `Refs::…`, not in the shared ref — task 45 — the project card alone links a repo; every other ref stays `{id, name}`
