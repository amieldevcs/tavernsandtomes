<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>


You are continuing work on "Taverns & Tomes", a D&D campaign companion app. I'm building it to learn, so
explain your reasoning and don't skip implementation steps (details under "How I want you to work").

## Repos and stack
- API: Laravel (PHP), PostgreSQL, Sanctum, dev env is Sail on WSL2. Path: ./tavernsandtomes
- Web: Vue 3 + TypeScript + Vite + Pinia + Vue Router + Tailwind, unplugin-icons (~icons/material-symbols/...).
  Path: ./web-tavernsandtomes
- API is under /api/v1. Frontend talks to it through src/api/client.ts (axios instance), with API functions in
  src/api/*.ts, shared types in src/types/*.ts, helpers in src/lib/ (formatDate, parseApiError in lib/error.ts).
- Vue conventions: Pinia setup-stores (see src/stores/campaign.ts), <script setup lang="ts">, named routes
  (never hardcode paths in links), existing components: Panel, PanelTitle, Separator, GlyphButton, RpgIcon.
  Theme color classes in use: almond, leather, gold, jade, moss, red, parchment, cream, timber, ink, stone.
  Fonts: font-tavern, font-jim, font-island.
- Laravel conventions: route-model-binding + FormRequest authorize()/rules(), API Resources for output, policies in
  app/Policies/CampaignPolicy.php (isAdmin / isDM / isStoryWriter / isMember on Campaign), ULID primary keys
  with custom key names (campaign_id, session_id, game_session_event_id).
- Migrations in a release are frozen: the live database already ran them, so edits never reach it and CI fails.
  Add a new "alter table" migration instead. Migrations not released yet may still be edited in place.
  Locally the database is still refreshed with migrate:fresh --seed. NEVER run migrate:fresh on the live one.

## How I want you to work
- Put explanatory comments in all Laravel code so I can keep up (why, not just what).
- Work one feature at a time. After each feature, report to me in this shape:
  Feature > steps taken > explanation of the reasoning > list of files changed. Keep the report short.
- Don't write any summary/docs files. I'll ask for that at the end of all changes.
- Run the tests/type-check yourself before saying something is done. Don't assume.
- If a decision is genuinely mine (product behaviour), ask one short question; otherwise pick the default below
  and say so.

## "Feature partial done" / "Feature done" commands
These are the one exception to "don't write summary/docs files". Both repos share ONE version number
(v0.4.0 as of 2026-12-21). Read the current one from CHANGELOG.md / package.json instead of assuming.

When I type "Feature partial done" (or the older "Feature partial complete"), the feature is still in progress:
1. README: update the README of each repo touched (./tavernsandtomes and/or ./web-tavernsandtomes) with what
   was done on the feature so far, so I can include it in my push.
2. Version: usually a PATCH bump (0.4.0 -> 0.4.1). Use MINOR only if this piece is a breaking change.
3. CHANGELOG: add a new version entry with what this push adds, and keep the feature listed under
   [Unreleased] with its target version.

When I type "Feature done", the feature is finished:
1. README: describe the finished feature in each touched repo (replace any "in progress" wording).
2. Version: MINOR bump (0.4.x -> 0.5.0), or PATCH if the whole feature was only a small fix or tweak.
3. CHANGELOG: turn the feature's [Unreleased] entry into the released version, with today's date and the
   full list of what the feature added (folding in the partial entries' highlights).

For both commands:
- Keep the version in sync everywhere: CHANGELOG.md and the "Current version" line in README.md in BOTH
  repos (even an untouched repo gets the same CHANGELOG entry and version), and
  web-tavernsandtomes/package.json + package-lock.json (npm version X.Y.Z --no-git-tag-version).
- Follow the CHANGELOG format already in the file (newest first, "## [X.Y.Z]: YYYY-MM-DD", bold feature name).
- Tell me old -> new version and what was added to the README and CHANGELOG.

## Step 0: sync and audit BEFORE changing anything
1. git pull both repos. Run the Laravel test suite (php artisan test) and, for the web repo, npm run type-check.
2. I may or may not have applied code from my previous chat session. Check what already exists, then
   implement only what is missing, matching the spec below:
   - Laravel: GameSession::events() relation, GameSession::partyGold() / lootTotals(), games_sessions.party_gold_start,
     game_session_events.position, GameSessionEventController (index/store/update/destroy/reorder),
     GameSessionEventRequest, ReorderGameSessionEventsRequest, CampaignPolicy::manageSessions allowing the DM,
     tests/Feature/GameSessionLogTest.php.
   - Web: members in the campaign store (members, loadMembers, memberCount), src/components/campaign/PartyMembers.vue,
     used on DashboardHome.vue and CampaignView.vue.
3. Known bugs that may still be in the repo (fix them if present, each is small):
   - StartCampaignController: missing ->firstOrFail() after lockForUpdate(); typos "campaiign_start_date" and
     "sesson_date"; "return $locked;" must be outside the "if no sessions" block; it must use $session->events().
   - campaign_invitations migration: column must be expires_at (not expired_at), and ->nullable() (not nullale()).
   - CampaignInvitation::scopePending uses "revoed_at" (should be revoked_at).
   - Tests that POST /campaigns need a 'description' (it is required now). tests/Feature/ExampleTest should assert the
     root URL redirects to config('app.frontend_url').
   - Old GameSessionEventController used event_log() (wrong), forced log_type=combat, and had empty show/destroy;
     its update used $request->validated without (); the model cast used "type" instead of "log_type".
   Pre-existing frontend issues (tell me, but don't fix unless I say): src/views/About.vue is empty,
   VerifyEmailView imports "@/lib/errors" but the file is src/lib/error.ts (both break npm run build),
   TextField.vue prop is "error" while LoginView passes ":errors", plus several vue-tsc errors in
   ArcaneButton/GlyphButton/ResetPasswordView/NewCampaignView.

## Decisions already made (design contract)
Campaign/session basics:
- A campaign with campaign_start_date = null is "not started". Start Campaign (POST /campaigns/{id}/start) sets the DM,
  start date, DM's pivot role = 'dm', and creates Session 1 with a first log line "Campaign started" (position 1).
- Creator is stored in campaigns.created_by (server-set) and is admin member with role 'player' until Start.
- Current campaign is stored server side (users.current_campaign_id), Vue reads it through the campaign store.
- GET /campaigns/{campaign}/members already exists (id, name, role, is_admin, is_story_writer; no email).

Session log API (this is the contract the UI should be built on):
- GET    /game-sessions/{game_session}/events          all lines ordered by position (no pagination)
- POST   /game-sessions/{game_session}/events          append a line (position = last+1)
- PATCH  /game-sessions/{game_session}/events/{event}  partial edit; "details" is replaced as a whole
- DELETE /game-sessions/{game_session}/events/{event}
- PUT    /game-sessions/{game_session}/events/order    body {"ids":[...every event id in new order...]}; 422 if the
  list isn't exactly the session's lines (client must reload)
- GET/POST /campaigns/{campaign}/game-sessions, GET/PATCH/DELETE /game-sessions/{game_session}
- Permissions: any campaign member can read; admins, story writers and the DM can write; only admins and
  story writers can delete a session.
- Event fields: log_type (enum: general, combat, social, exploration, loot, quest, rest), log_action (string),
  log_characters (string <=100), note, round, logged_at, details (validated JSON; unknown keys are dropped).
- details keys: roll{die,result,modifier,purpose}, spell{name,level}, target, damage, status, items_used[],
  loot[{name,quantity}], gold_delta (int, +gained/-spent), initiative[{name,roll,modifier}].
- Party gold is COMPUTED, never stored: party_gold_start + sum(details.gold_delta). Loot is aggregated by item name
  (case-insensitive). A new session's party_gold_start defaults to the previous session's ending gold.
  GameSessionResource exposes party_gold_start, party_gold, loot. (in_game_location, npcs, session_participants are
  still empty placeholders in the resource.)

## Work to do (in this order)
### Feature 1: party members on DashboardHome and under the campaign (verify, finish if missing)
Members come from the campaign store (cached per campaign, cleared when the campaign changes, request-numbered so
stale responses are ignored). DashboardHome shows compact chips + real player count; CampaignView shows full rows
in the right column. Fix the Campaign type: the API key is members_count (not member_count).

### Feature 2: Game Sessions UI
Routes (replace the placeholder that points /game-sessions at DashboardHome):
- /game-sessions        list of all sessions of the CURRENT campaign, newest first, each with number, title, date,
                        party gold, and a summary block. The summary is lorem ipsum for now, but render it from
                        session_summary / ai_summary so I can plug in the AI summary later.
                        Include a "New Session" button (opens a form: title, session date, real-world location,
                        optional starting gold; session number is automatic).
- /game-sessions/:id    the session page (below).
Hide write controls from users who can't write (use is_admin / is_dm from the campaign; a plain player sees read-only).

A session has: logs, loot, characters, NPCs met, party gold, real-world location, in-game location.
- Header: title, date, real-world location, party gold, aggregated loot.
- Backend gap to fill for "NPCs met" and "in-game location": tables npcs, forgotten_realms_location, session_npcs and
  session_locations already exist but have no endpoints. Add minimal endpoints (list/attach by name with
  firstOrCreate per campaign, detach), with policy checks and tests, and show them on the session page.
- "Character" source: the characters table has no campaign link and the Character model is empty. Until character
  sheets exist, the Character dropdown lists the campaign's players (from the members store) plus free text for
  monsters/NPCs. Keep that behind one small component so it's easy to swap later.

### Feature 3: Quick logs (less typing)
A quick-log panel with: Character, Action, then fields that CHANGE depending on the chosen action:
- attack: character, target, roll (d20 result + modifier), damage
- cast_spell: character, spell name + level, roll, target
- roll: character, die, result, modifier, purpose
- purchased / forged: character, item(s), gold spent (stored as negative gold_delta)
- loot: character, items + quantity, gold gained
- status/damage: character, status, damage
Optional extras on any action: roll done?, spell used?, items used, loot gained. Submit appends a log line via the API
and the form resets quickly for the next entry (keyboard friendly). Show per-field validation errors from the API
(parseApiError). Build the action->fields mapping as data (a config object), not as a giant v-if chain.

### Feature 4: Log entry window
A scrollable window listing every log line, one per row, showing position/time, character, action, and a readable
summary of details. Each row has Edit and Delete (edit reuses the quick-log form pre-filled; delete asks for
confirmation). Lines are draggable to reorder; on drop call PUT .../events/order and roll the UI back with a
message if it returns 422 (then reload). Pick a drag-and-drop approach and justify it (e.g. SortableJS wrapper vs
native HTML5), and ALSO provide keyboard/accessible move up / move down buttons.

### Feature 5: Combat mode
- A Combat button switches the whole session UI into combat mode. Combat state is derived from the log: a line with
  log_type=combat and log_action=combat_start begins it, combat_end ends it (no extra tables).
- Starting combat opens an "Roll initiative" popup: a row per character (campaign players + free-text rows) with
  inputs for roll and modifier (later we'll pull DEX; for now plain inputs). Saving writes one combat line with
  details.initiative and shows the initiative order (roll + modifier, highest first).
- In combat mode the main buttons are: Cast spell, Attack, Roll, Status/Damage. They log lines with
  log_type=combat and the current round number. Add a "Next round" control that increments the round.
- Put the initiative sorting/total logic in a small pure function with unit tests.

## Definition of done for each feature
- Laravel: feature tests added/updated, php artisan test is green. Authorization is tested (member can read,
  non-writer gets 403, outsider gets 403).
- Vue: npm run type-check has no NEW errors, no console errors, loading + error + empty states handled.
- Report in the format above, plus anything you decided on my behalf.

## Backlog (do NOT start unless I ask)
Invites UI (invite form on the Campaign page, /invitations/:token landing page with login/register prefill,
bell notifications that poll about once a minute, auto-verify email when registering via a valid invite token),
guild registration (assume one guild per campaign unless I say otherwise), remove-member, character sheets.