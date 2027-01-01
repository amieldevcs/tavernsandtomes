# Taverns&Tomes 🎲

A Dungeons & Dragons 5e campaign and character management application.

Taverns&Tomes gives players and Dungeon Masters one place to run their campaigns: sessions and their logs, characters, party loot and gold, NPCs, locations, and the D&D rules themselves (classes, races, spells...).

This repository is the **API** (Laravel). The web app (Vue 3) lives in its own repository, `web-tavernsandtomes`, and talks to this API under `/api/v1`.

## Current Status

🚧 Under active development. **Current version: v0.10.1** (see [CHANGELOG.md](CHANGELOG.md)). The web app has its own version number.

### What's being worked on

Taverns & Tomes is live on Vercel, with tests on every pull request and a new live version for every GitHub release. Version 0.9.0 added spells. Version 0.9.1 added a real dashboard and magic items that count on the character sheet. Version 0.10.0 added an admin panel, and 0.10.1 story writers, chosen when a campaign starts. Now we're working on **game session improvements**: rolls filled in from the character sheet, group rolls, rituals and buff spells, rounds, enemies in the initiative, and gold between the loot. Still to do there: spending spell slots from the log, and choosing story writers in a campaign that has already started. Magic items still have to count for maximum hit points and on the Spells page. Next come the campaign dashboard, user roles, class and item trackables, and a compact character sheet for during a session.

## Technology Stack

- Laravel 13 (PHP 8.3+)
- PostgreSQL
- Laravel Sanctum (SPA cookie auth) and Fortify
- Docker with Laravel Sail (WSL2 for development)
- Vercel (FrankenPHP container), Neon PostgreSQL and GitHub Actions for the live site

## Features

### Campaigns
- Create, edit and delete campaigns, each with a ruleset: **2014** or **2024**.
- Members with roles: the creator is an admin, members can be flagged as story writers, and **Start Campaign** assigns the Dungeon Master and the story writers, and creates Session 1.
- Invite players by email; invitations can be accepted, declined or cancelled, and show up as notifications. The person who sent one is notified when it's accepted.
- Signing up with a valid invitation token verifies the email, because the link already proves who owns the mailbox.
- Each user has a "current campaign" stored on the server.

### Game sessions
- Sessions inside a campaign, numbered automatically, with a real-world location, a finish action and a session summary (an AI summary will come later).
- A session log: one line per event (combat, social, exploration, loot, quest, rest...) with details such as rolls, DCs, group rolls, spells (rituals, concentration, how long they last), damage, healing, loot, gold and the initiative of enemies. Lines can be edited, deleted and reordered.
- Loot, used, given and sold items and gold in a log line change the inventory and the ledger. Items given to an NPC leave the inventory. Editing or deleting the line corrects them too.
- Party gold is a running total of the party's ledger, including changes made outside a session.
- NPCs met and in-game locations can be attached to a session, and it remembers which characters were present.
- Permissions: any member can read; admins, story writers and the DM can write; only admins and story writers can delete a session.

### Characters
- One character per player per campaign, created through a step form in the web app.
- Race, class and subclass are picked from the rules data (see below), checked against the campaign's ruleset, and the subclass must belong to the chosen class.
- Ability scores, proficiency bonus, saving throw and skill proficiencies, and skill expertise.
- A character sheet the player can edit, including pictures, multiclassing and maximum hit points (limited by hit dice and Constitution). Other party members can read it.
- Armor, shield, weapon and tool proficiencies, **calculated** from the character's race, classes and subclasses, with separate rules for 2014, 2024 and extra classes.
- Starting items for each class, given once. Players can change what's inside a pack, because its contents are up to the DM.
- Missing a proficiency never blocks equipping an item.
- Diary notes, private to the character's player.
- The campaign's member list includes each member's character (name, class, picture), which the session page uses for its logs.

### Inventory
- The party and every character have their own items and gold. Players wear, attune and use their own character's items; admins, story writers and the DM move and edit items. Only admins and story writers add items, make homebrew and write in the ledger by hand; the DM hands out loot and gold through the session log.
- Equipment slots, a potion pouch and a belt, with limits in `config/inventory.php`. Attunement can go over its limit of 3; the app shows a warning.
- A ledger of all money: received, spent, sold, exchanged and moved between purses. Every purse keeps the coins it was given: 100 silver only becomes 10 gold in an exchange. Paying breaks a bigger coin when that's needed. Totals are stored in copper.
- A compendium per campaign: admins, the DM and story writers can change an item for their campaign only. Admins and story writers can add homebrew with a picture.

### Spells
- Every character that casts has a spell save DC, spell attack, spell slots and limits, **calculated** from class, subclass and level (`app/Services/Dnd/Spellcasting.php`). Multiclass casters share their slots; a Warlock's Pact Magic stays apart.
- Players pick from their class's list: known spells, prepared spells or a wizard's spellbook. The API refuses a spell that isn't on the list, is too high in level or goes over the limit.
- Spells from a subclass are always prepared and don't count. 2014 Warlock patrons only make the list longer.
- Used spell slots are saved with the character. The party can read each other's spells; only the player changes them.

### Admin panel
- For developers, at `/dev_admin` on the API's address (locally http://localhost/dev_admin). Built with Vue and Inertia in `resources/admin`; the routes are in `routes/admin.php`.
- Log in with a normal account that is a **dev user**: `./vendor/bin/sail artisan dev-user you@example.com` (`--remove` to undo). The dev user from the seeder already is one.
- A dashboard, and lists of users, campaigns, characters, game sessions and homebrew. These are view-only.
- The global items, spells and conditions can be edited and deleted there. Changes are kept in `rules_overrides`, and `dnd:sync-rules` puts them back after every import. They belong to one database: a correction that should be everywhere goes in the CSV files.
- The Commands page runs `dnd:sync-rules` or the rules seeders, one step at a time.

### Global rules data ("dnd_" tables)
Rules data that every campaign shares, kept apart from campaign data:

| Data | Where it comes from |
|---|---|
| Classes, subclasses and their features | SRD seeder + our CSV files |
| Races (with subraces) and their features | SRD seeder + our CSV files |
| Backgrounds | SRD seeder + our CSV files |
| Spells (with each class's spell list and the spells a subclass gives) | `dnd:sync-rules` command + our CSV files |
| Conditions | `dnd:sync-rules` command |
| Damage types | `dnd:sync-rules` command |
| Weapon properties and 2024 weapon masteries | `dnd:sync-rules` command |
| Items (weapons, armor, magic items, gear) | `dnd:sync-rules` command + our `items.csv` |

Every rules row has a `ruleset` (`2014` or `2024`), because the two Player's Handbooks define the same thing differently.

## Development Setup

### Requirements

- Docker Desktop
- WSL2 with Ubuntu
- Git

### Installation

1. Clone the repository:

   ```bash
   git clone https://github.com/amieldevcs/tavernsandtomes.git
   cd tavernsandtomes
   ```

2. Install PHP dependencies:

   ```bash
   composer install
   ```

3. Create your environment file:

   ```bash
   cp .env.example .env
   ```

4. Start the containers:

   ```bash
   ./vendor/bin/sail up -d
   ```

5. Generate the application key:

   ```bash
   ./vendor/bin/sail artisan key:generate
   ```

6. Create the tables and fill them (rules data, a dev user and a test campaign):

   ```bash
   ./vendor/bin/sail artisan migrate:fresh --seed
   ```

7. Pull spells, conditions, damage types and items (needs internet, takes about 5 minutes):

   ```bash
   ./vendor/bin/sail artisan dnd:sync-rules
   ```

8. Build the admin panel (needs Node; use `npm run dev` while you work on it):

   ```bash
   npm install
   npm run build
   ```

> Migrations that are in a release are never edited, because the live database has already run them: add a new migration instead (CI checks this). Locally you can still rebuild everything with `migrate:fresh --seed`, which **deletes all data**. Run `dnd:sync-rules` again after every fresh migrate.

### Environment notes

- `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` must point at the web app (default `localhost:5174`).
- **Local auth bypass:** with `APP_ENV=local`, setting `DEV_AUTO_LOGIN_USER_ID` logs every API request in as that user, so you can test in Postman without logging in. The dev user seeder prints the id to use. It never applies outside `local`.
- The `dnd5eapi.co` address used by `dnd:sync-rules` can be changed with `DND_API_ROOT_URL`.

- **Uploaded pictures** are saved in `storage/app/public`. When `R2_BUCKET` is set (the live site), they go to Cloudflare R2 instead; that needs the other `R2_*` variables too. Limits: 2 MB per character picture, 4 MB for guild emblems and item pictures, because Vercel refuses requests over 4.5 MB.

### Running the tests

```bash
./vendor/bin/sail artisan test
```

Tests use their own `testing` database and never call the internet (API responses are faked).

## Releasing

Merging to `main` only runs the tests. A version goes live when its GitHub release is published:

1. Publish the release in the **API** repo (tag `vX.Y.Z` on `main`) and wait for it to turn green under **Actions**.
2. If the **web** repo changed too, publish its release after that, with its own version number.

The release workflow runs new migrations and the rules seeders on the live database, then deploys to Vercel. To also run `dnd:sync-rules` there, use **Actions → Release → Run workflow**, pick the version tag and tick the box. **Never run `migrate:fresh` on the live database.**

## The `dnd` CLI

Artisan commands that pull D&D data from [dnd5eapi.co](https://www.dnd5eapi.co). List them with:

```bash
./vendor/bin/sail artisan list dnd
```

### `dnd:sync-rules`

Imports **spells**, **conditions**, **damage types**, **weapon properties** and **items** for the 2014 and 2024 rulesets, and links each spell to the classes that have it on their spell list.

```bash
# Everything, both rulesets
./vendor/bin/sail artisan dnd:sync-rules

# Only the 2024 rules
./vendor/bin/sail artisan dnd:sync-rules --ruleset=2024

# Only some data sets (repeat --only for more)
./vendor/bin/sail artisan dnd:sync-rules --only=spells --only=conditions
```

| Option | Values | Default |
|---|---|---|
| `--ruleset` | `2014`, `2024` | both |
| `--only` | `damage-types`, `conditions`, `spells`, `weapon-properties`, `items` | all |

- Safe to run again: rows are matched on ruleset + slug (the API's `index`, e.g. `fireball`) and updated, never duplicated. Edits made in the admin panel are kept.
- Run it **after** `migrate:fresh --seed`: spells link to the classes the seeders create. Damage types are imported before spells, so each spell can link to its damage type.
- The two rulesets come back from the API in different shapes (2014: lists of paragraphs; 2024: one text). The importers convert both into the same columns.
- Details are fetched 10 at a time; a request that fails is retried on its own.

The spells that dnd5eapi.co doesn't have, corrections and the subclass spells come from our own CSV files, which this command reads too (not the seeders). After changing one, run `dnd:sync-rules --only=spells`.

Current counts: 477 spells (2014) and 391 spells (2024), 522 items (2014) and 452 items (2024), 15 conditions and 13 damage types per ruleset.

#### Items

`--only=items` fills the `dnd_items` tables. Run `damage-types` and `weapon-properties` first (the full command does).

- **Magic types** ("Vicious Weapon", "Flame Tongue") are not items on their own: `dnd_item_bases` lists the weapons or armor each one fits.
- Left out: the "+1 / +2 / +3" rows (the plus will be a number on the item a character owns), headings that only group variants, vehicles, mounts and packs.
- A picture is only saved when it really loads. Most items have none.

**`database/data/rules/items.csv`** holds our own item data. It's applied at the end of every import, so importing again keeps it.

| Column | Meaning |
|---|---|
| `ruleset` | `2014`, `2024`, or empty for both |
| `slug` | The item, e.g. `vicious-weapon`. An unknown slug gives a warning |
| `split_from` | Makes a new item out of a combined one. 2024 has a single "Ioun Stone" for all fourteen: each stone gets its own row here and the combined item is removed. Needs `item_name` and `rarity` |
| `item_name`, `rarity` | Replace the API's |
| `kind` | `weapon`, `armor`, `accessory` or `other` |
| `category` | Where the API has it wrong, e.g. `medium-armor` for the 2024 Hide Armor |
| `name_pattern` | How a magic type names the finished item: `Vicious {item}` |
| `description`, `source` | Replace the API's text. Normal weapons and armor have none in the API, so theirs are all here, in our own words |
| `bonuses` | JSON list, e.g. `[{"target":"ac","type":"add","value":1}]`, see below. Homebrew items take the same list through the API |

An empty cell keeps the current value and `NULL` clears it, as in the other CSV files.

Each bonus has:

| Key | Meaning |
|---|---|
| `target` | What it changes: `ac`, `saving_throws`, `attack`... (`app/Enums/ItemBonusTarget.php`), an ability (`str`) or a skill (`stealth`) |
| `type` | `add` (+1), `set` (becomes), or `at_least` (becomes, unless it's already higher) |
| `value` | The number |
| `max` | Optional: `add` never goes above this |
| `when` | Optional: all of these must be true: `no_armor`, `no_shield`, `good_alignment`, `evil_alignment`, `cleric_or_paladin` |
| `weapons` | Optional: only counts for these weapons, by slug |

A mistake in a bonus stops the import and names the line. Situational effects ("against ranged attacks") stay in the description. The item cards show the bonuses; the character sheet doesn't count them yet.

## Rules data: seeders and CSV files

`migrate:fresh --seed` (or `artisan db:seed`) runs these in order:

1. **`SrdSeeder`** loads the free SRD content from `database/data/srd/2014.json` (SRD 5.1) and `2024.json` (SRD 5.2): 12 classes with one subclass each and all their features, races/species with their traits, and backgrounds.
2. **`RulesCsvSeeder`** loads our own data from `database/data/rules/*.csv` **on top of** the SRD. It adds new rows (e.g. the Artificer, Eldritch Knight, 83 playable races) and can fill in or fix SRD rows.
3. `DevUserSeeder`, `TestCampaignsSeeder` and `DevCharacterSeeder` (local only): a dev user, a test campaign, and that user's character and first game session. The character's pictures are used only if they are already in `storage/app/public`.

### Filling in the CSV files

One file per table, header row first. Each file is optional.

| File | Columns |
|---|---|
| `classes.csv` | ruleset, slug, class_name, hit_die, subclass_level, caster_type, spellcasting_ability, spell_preparation, description, source |
| `subclasses.csv` | ruleset, class_slug, slug, subclass_name, caster_type, spellcasting_ability, spell_preparation, description, source |
| `class_features.csv` | ruleset, class_slug, feature_name, class_level, description |
| `subclass_features.csv` | ruleset, class_slug, subclass_slug, feature_name, subclass_level, description |
| `races.csv` | ruleset, slug, race_name, parent_slug, is_selectable, description, source |
| `race_features.csv` | ruleset, race_slug, feature_name, description |
| `backgrounds.csv` | ruleset, slug, background_name, background_description, source |
| `tool_proficiencies.csv` | ruleset, slug, class_slug or race_slug, applies_to (always / starting / multiclass), choose (0 = all), tools (item slugs or `artisan-tools`, `instruments`, `any-tool`, with spaces between) |
| `equipment_packs.csv` | ruleset, slug, pack_name, items (item slugs with spaces between, `torch*10` = ten) |
| `starting_equipment.csv` | ruleset, class_slug, choice (number), option (`a`, `b`...), if_proficient (1 = only with proficiency), gold, items (item slugs, packs, or `pick:martial` to let the player pick from a group; see `StartingItemGroup`) |
| `equipment_proficiencies.csv` | ruleset, slug, class_slug (plus subclass_slug for a subclass) or race_slug, applies_to (always / starting / multiclass), armor (`light-armor`, `medium-armor`, `heavy-armor`, `shield`), weapons (`simple`, `martial`, `martial-light`, `martial-finesse-light` or item slugs, with spaces between) |
| `spells.csv` * | ruleset (empty = both), slug, spell_name, level, school, casting_time, range, components, material, duration, concentration, ritual, damage, save_ability, save_success, attack_type, classes, description, higher_level, source |
| `class_spells.csv` * | ruleset, class_slug, spells (slugs with spaces between) |
| `spell_grants.csv` * | ruleset, class_slug, subclass_slug, class_level, kind (prepared / expanded), variant (when the player chooses a list, like the land of a druid), spells |

\* Read by `dnd:sync-rules`, not by the seeders.

- A row whose key already exists **updates** that row; otherwise it's **added**. The key is ruleset + slug (features: parent + name, plus level for class/subclass features).
- **Empty cell** = leave the current value as it is. **`NULL`** = clear the value.
- Slugs are lowercase with dashes (`eldritch-knight`).
- Allowed values: `ruleset` 2014 / 2024; `hit_die` 6 / 8 / 10 / 12; `caster_type` full / half / artificer / third / pact / none; `spellcasting_ability` str / dex / con / int / wis / cha; `spell_preparation` known / prepared.
- Subraces point at their parent with `parent_slug` (`Dwarf (Hill)` → `dwarf`). `is_selectable = 0` hides group rows like plain "Dwarf" from the character picker.
- Every row is validated. A bad row stops the seed with `<file> line <n>: <problem>` and nothing from that run is saved.

### Licensing

The SRD 5.1 and 5.2 content is © Wizards of the Coast, licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/legalcode); the attribution text is in each `database/data/srd/*.json` file and must be shown in the app before it goes public. Data comes via the [5e-bits/5e-database](https://github.com/5e-bits/5e-database) project and dnd5eapi.co. Text copied from non-SRD books into the CSV files is fine for private use only; the `source` column marks where each row came from.

## API overview

All routes are under `/api/v1` and need a logged-in user, except reading an invitation by its token.

| Area | Routes |
|---|---|
| User | `GET /user` |
| Campaigns | `GET/POST /campaigns`, `GET/PATCH/DELETE /campaigns/{campaign}`, `GET/PUT /campaigns/current`, `POST /campaigns/{campaign}/start` |
| Members | `GET /campaigns/{campaign}/members` |
| Guild | `POST /campaigns/{campaign}/guild` |
| Invitations | `GET/POST /campaigns/{campaign}/invitations`, `DELETE /campaigns/{campaign}/invitations/{invitation}`, `GET /invitations/{token}`, `POST /invitations/{token}/accept`, `POST /invitations/{token}/decline` |
| Notifications | `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all` |
| Characters | `POST /campaigns/{campaign}/characters`, `GET/PATCH /characters/{character}`, `POST /characters/{character}/pictures` |
| Character items | `POST /characters/{character}/starting-equipment` |
| Spells | `GET /characters/{character}/spells`, `PUT/DELETE /characters/{character}/spells/{spell}`, `PUT /characters/{character}/spell-variant`, `PUT/DELETE /characters/{character}/spell-slots` |
| Inventory | `GET/POST /campaigns/{campaign}/inventory`, `PATCH/DELETE /inventory/{item}`, `PUT /inventory/{item}/slot`, `PUT /inventory/{item}/attunement`, `POST /inventory/{item}/use`, `POST /inventory/{item}/move`, `POST /inventory/{item}/sell` |
| Compendium | `GET/POST /campaigns/{campaign}/compendium`, `GET/PATCH/DELETE /campaigns/{campaign}/compendium/{item}`, `POST /campaigns/{campaign}/compendium/{item}/image` |
| Ledger | `GET/POST /campaigns/{campaign}/ledger`, `POST /campaigns/{campaign}/ledger/transfer`, `POST /campaigns/{campaign}/ledger/exchange`, `DELETE /campaigns/{campaign}/ledger/{entry}` |
| Diary | `GET/POST /characters/{character}/notes`, `PATCH/DELETE /characters/{character}/notes/{note}` |
| Game sessions | `GET/POST /campaigns/{campaign}/game-sessions`, `GET/PATCH/DELETE /game-sessions/{game_session}`, `POST /game-sessions/{game_session}/finish` |
| Session log | `GET/POST /game-sessions/{game_session}/events`, `PATCH/DELETE /game-sessions/{game_session}/events/{event}`, `PUT /game-sessions/{game_session}/events/order` |
| NPCs and locations | `GET/POST /game-sessions/{game_session}/npcs`, `DELETE .../npcs/{npc}`, `GET/POST /game-sessions/{game_session}/locations`, `DELETE .../locations/{location}` |
| Rules | `GET /rules/races?ruleset=2014`, `GET /rules/classes?ruleset=2014` (subclasses included), `GET /rules/starting-equipment?class_id=1&race_id=2&subclass_id=3` |

## Project Goals

- D&D compendium management
- Character sheet management
- Campaign and session management
- Quest and NPC management
- Homebrew content
- AI-powered session summaries

## ✅ To-Do List
- [x] 🖼️ **Picture storage** – Keep uploaded portraits, guild emblems and item images in permanent storage, so they show on the live site.
- [x] 🛠️ **Admin panel** – See users, campaigns and homebrew, and change the global compendium.
- [ ] 🧾 **Who made a homebrew item** – Save it with the item, and show it in the admin panel.
- [ ] ➕ **Add to the global compendium** – Let dev users add items and spells in the admin panel, not only change them.
- [ ] 🏠 **Dashboard** – The player's name, the last session and recent activity.
- [ ] 🏰 **Campaign dashboard**
- [ ] ✒️ **Story writers after the start** – Choose them in a campaign that has already started.
- [ ] 🎭 **User roles** – Who may do what, from one table of roles.
- [ ] 🔋 **Class and item trackables** – Count uses such as Lay on Hands.
- [ ] 📋 **Compact character sheet** – Everything needed during a session, in one small view.
- [ ] 📜 **Character Sheet** – Track stats, abilities, and backstory. *(Creation, the sheet, tools, starting items and the inventory are done.)*
- [ ] 🧳 **Backgrounds** – Pick a background and get its skills, tools, languages and starting items.
- [ ] 🗡️ **Weapon choices** – Let players pick the weapons a Hobgoblin, Kensei or Bladesinger chooses, and the 2024 Cleric's Protector order.
- [ ] ❤️ **Bonus Hit Points** – Count traits and feats that add hit points (Hill Dwarf, Tough) in the maximum.
- [x] ✨ **Spells** – Known, prepared and subclass spells with slots, save DC, damage and descriptions.
- [ ] 📕 **More spells** – Spells from setting books, and those that feats, races and invocations give.
- [ ] 📖 **Campaign & Party Progress** – Log quests, sessions, and key moments. *(Sessions and session log done; quests to do.)*
- [x] 🎒 **Party Inventory** – Manage shared loot, gold, and magical items.
- [ ] ⚖️ **Inventory limits** – Let the DM set the potion, attunement and equipment limits of a campaign.
- [x] 👥 **Party Character Sheet Reference** – Easily view party members’ stats and abilities.
- [ ] 🧬 **Subrace traits and feature options** – Seed subrace traits (Hill Dwarf...) and choice options (Fighting Style...).
- [x] 🔗 **Subclass spell lists** – Link domain/oath spells to subclasses.
- [ ] ⚔️ **Item bonuses** – Show on the character sheet what items add to AC, saving throws and ability scores. *(Bonus data done; item cards show them.)*
- [ ] 🔥 **Item resistances and advantage** – Store the resistances, advantage and darkvision items give, like the bonuses.
- [ ] 📚 **More 2024 subclasses** – The 2024 ruleset only has the one SRD subclass per class so far.
- [ ] 🔔 **More notifications** – Notify players when a session is finished or their role changes. *(Invitations and accepted invitations are done.)*
- [ ] ❤️ **Hit point tracking** – Record damage and healing on a character. *(The column and the maximum exist; nothing edits them yet.)*

### 🔮 Future
- [ ] 📏 **Custom Rules** – Add your own rules to the rule list or compendium.
- [ ] 🏆 **Milestones**
- [ ] 👑 **DM Only Settings** – Add quests, send notifications and gifts, set custom rules, and more. Only the DM can see these. If a Co-DM is set, permissions control what the DM shares with them.
- [ ] ⚒️ **Forge** – Custom items created by the DM and visible to the admin.
- [ ] 🛡️ **DM Screen**
- [ ] ⚔️ **Session Mode / Battle Screen** – An easy-to-view character screen with abilities, prepared spells, possible reactions, passive skills, auras, and more in one place.

## License
📜 **License:** MIT
