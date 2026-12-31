# Admin panel: working notes

2026-12-30, on `feat/admin-panel`. Only the API repo changed. Part of API v0.10.0.
**The questions for you are at the very end.**

## How to open it
1. Go to `/dev_admin` (locally http://localhost/dev_admin).
2. Log in with a normal account that is a dev user. Locally, the seeded "Dev User" already is one.
3. Give or take away access: `php artisan dev-user someone@example.com`, and the same with `--remove`.

After changing something in `resources/admin`: `npm run build`, or `npm run dev` while you work.

## What I did
| Part | What |
|---|---|
| Access | `users.is_dev_user` (new migration), the `EnsureDevUser` middleware, the `dev-user` command |
| Login | `/dev_admin/login`: same accounts and session as the web app, 5 wrong tries per minute |
| Dashboard | Totals with the last 7 days, new users and sessions per week, newest campaigns and users, how much rules data there is |
| Users | List and detail page: campaigns with roles, characters |
| Campaigns | List and detail page: members, characters, sessions, homebrew, invitations, NPCs, locations, party gold. Deleted campaigns too |
| Characters, Game sessions, Homebrew | Lists, with a panel that slides in for the details |
| Compendium | Edit, undo and delete the global items, spells and conditions |
| Commands | Download the rules data again, or reload races and classes, with progress per step |
| Lists | Search, filters, sorting and pages, all in the URL |
| Motion | Pages slide in, the menu highlight glides, numbers count up, columns grow, the login shakes on a wrong password |
| Going live | `Dockerfile.vercel` now builds the panel, and CI checks that it builds |
| Tests | `AdminPanelTest.php` (12) and `AdminCompendiumTest.php` (9) in `tests/Feature` |

## Why I did it this way
- **Inertia + Vue, no separate API.** Inertia was already installed. Laravel hands the data straight to the Vue
  page, so there are no extra endpoints to protect.
- **No ready-made dashboard.** The free Vue ones come with their own router and dozens of demo pages to remove.
  The panel uses what the web app uses: Tailwind 4, `motion-v`, the same icons, colours and fonts.
- **A flag, not a role.** You're still going to give me the table for user roles. `is_dev_user` is about the whole
  app and has nothing to do with campaign admins, so it won't get in the way.
- **Access only through a command.** No form or API can set the flag, not even registration (tested).
- **A player gets the same message as a wrong password.** So the login never tells who is a dev user.
- **Only the global compendium can be changed** (your answer). Users, campaigns, characters, sessions and homebrew stay
  view-only.
- **Private things stay private.** Diary entries show only as a number. Session notes and invitation links are not
  sent to the panel at all.
- **React is out of `package.json`.** The old React pages couldn't build: `app.tsx` imports a file that doesn't
  exist. Their Tailwind 3 settings (`tailwind.config.js`, `postcss.config.js`) broke Tailwind 4, so I deleted
  those two. The React files are gone too (your answer): `resources/js`,
  `resources/css/app.css` and `resources/views/app.blade.php`. They are still in git history.

## Changing the compendium: how it works
- **Edits survive a sync.** `dnd:sync-rules` writes every row again, so it would undo each edit and bring deleted rows
  back. Every change is therefore also kept in a new table, `rules_overrides`, and the sync puts it back on top. Only the
  fields you changed are kept; the rest still follows the rules.
- **Undo** goes back to what the rules say, right away. **Bring back** (after a delete) needs a new download, because
  the deleted data isn't kept.
- **Something in use can't be deleted:** items in an inventory, a session log, a starting pack or a campaign's own
  version, and spells a character picked or a class gives. Otherwise players would lose them without knowing.
- **Commands run in small steps**, one request each. All of it takes about 5 minutes, and the live site has no
  background worker. Keep the page open: closing it skips the steps that are left.
- **Only two commands**, on a fixed list. A free command box could run `migrate:fresh` on the live database.

## Checked
- All 253 tests pass (232 old, 21 new), run with a separate storage folder. See the first bug below for why.
- Type-check and build pass. The live container builds from a clean copy and has the panel in it.
- Clicked through every section, plus a campaign's page, in a real browser: no errors. Dashboard and menu also at phone size.
- Edited, undid, deleted and brought back rows, and ran real downloads, on a copy of your local database.
- **Not checked:** the live site on Vercel, and lists with thousands of rows.

## Potential bugs and things to know
1. **17 old tests fail on your machine**, not because of the code. `storage/framework/testing/disks/public/campaigns`
   belongs to `root`, probably from tests that once ran without `-u sail`. It also blocks building the live
   container from this folder. To fix it:
   `docker exec tavernsandtomes-laravel.test-1 chown -R sail:sail storage/framework/testing`
2. **`SESSION_DOMAIN` on Vercel.** The panel opens on the API's address, not the web app's. If `SESSION_DOMAIN` is
   set to the web app's domain there, the browser refuses the cookie and you stay on the login page. It should be empty.
3. **The first dev user on the live site.** Vercel has no terminal, so after the release run this in the Neon SQL
   editor: `update users set is_dev_user = true where email = '...';`
4. **Locally you share one login with the web app.** Logging out of the panel also logs you out at localhost:5174.
   Live they are separate.
5. **"Not started" with sessions.** Your local campaign "Lord of the Seeds" has 2 sessions but no start date, so the
   panel says "Not started". That's the data: Start Campaign was never used for it.
6. **Who made a homebrew item isn't stored**, only which campaign. The panel can't show it (question 1).
7. **Homebrew counts typed loot too.** Unknown loot in a session log becomes a homebrew item by itself, so junk like
   test names shows up. The web app works that way, so I left it.
8. **Colours are copied** into `resources/admin/app.css`. Change one in the web app, and it has to change here too.
9. **axios in the web repo** (1.21.1) has a known moderate security warning. Here it's updated; the web repo still
   needs `npm audit fix`.
10. **Each repo has its own version now.** `CLAUDE.md`, `CHANGELOG.md` and the README here say so. The web repo's own
    texts may still say they share one.
11. **Time limit on Vercel.** The slowest step (items) took 73 to 111 seconds here. If Vercel stops a request sooner,
    that step fails with a message, and the edits of that step can be missing until the next successful sync. The Release
    workflow with `sync_rules` ticked still works too.
12. **Edits belong to one database.** What you change locally isn't on the live site, and `migrate:fresh` removes your local
    edits. For a correction that should be everywhere, the CSV files in `database/data/rules` are still the place.
13. **An item's category and bonuses can't be edited** in the panel. The category decides which other data an item has,
    and bonuses are in `items.csv`. A spell's damage per level is left out as well.
14. **Races and classes can't be edited**, only reloaded: every release writes them again from the files.

## Questions for you
The two open ones are on the to-do list in the README, so they can be decided later.

Answered: *Should the panel be able to change things?* Only the global compendium: edit, delete and run commands. Done.
Answered: *Can I delete the old React files?* Yes. Done.
Answered: *May dev users see everybody's full email address?* Yes, it stays as it is.
Decided at "Feature done": the API is 0.10.0. "Game session improvements" and "App updates" are now planned for 0.11.0.

1. **Should we start saving who made a homebrew item?** It needs a new column, and only works for items made after it.
2. **Should dev users be able to add new global items and spells too?** You named edit, delete and commands, so I left
   adding out.
