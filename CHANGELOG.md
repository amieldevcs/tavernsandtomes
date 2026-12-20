# Changelog

Taverns & Tomes uses [Semantic Versioning](https://semver.org/). The API (`tavernsandtomes`) and the web app
(`web-tavernsandtomes`) share one version number. While we're below 1.0.0:

- **PATCH** (0.4.0 → 0.4.1): bug fixes, docs, small tweaks.
- **MINOR** (0.4.0 → 0.5.0): a new feature, a big chunk of feature progress, or a breaking change.

Versions before 0.4.0 were never tagged at the time. They were worked out afterwards from the git history.

## [Unreleased]: 0.5.0 (in progress)
**Characters** (from Dec 21)
- Character creation API and the step form in the web app (started).

## [0.4.0]: 2026-12-20
**Game sessions** (Dec 16 – Dec 20)
- Session events (the session log) with status and a finish action.
- Game session pages and UI: session list, New Session form, quick logs, combat mode.
- Campaign invitations and notifications.
- Global D&D rules database (`dnd_` tables) with migration and seeder.

## [0.3.0]: 2026-12-14
**Campaign updates** (Dec 8 – Dec 14)
- Current campaign stored on the server.
- Campaign member list, Start Campaign (assigns the DM and creates Session 1), campaign description.
- Campaign registration in the web app.
- Dashboard v1 and the campaign switcher.

## [0.2.0]: 2026-12-08
**Login** (Dec 4 – Dec 8)
- Fortify (replacing Breeze), CSRF and cookie auth, CORS.
- Vue auth views (login, register and the rest of the auth flow).

## [0.1.0]: 2026-12-01
**Foundation** (Nov 7 – Dec 1)
- Project setup for both repos.
- First campaign and game session API, migrations and seeders.
- Dashboard design and app prototype.
