
# Taverns&Tomes 🎲   

A Dungeons & Dragons 5e campaign and character management application.

Taverns&Tomes aims to provide players and Dungeon Masters with a centralized platform for managing campaigns, characters, inventories, spells, quests, NPCs, and campaign lore.

## Current Status

🚧 Under active development.

## Technology Stack

- Laravel
- PHP
- PostgreSQL
- Docker
- Laravel Sail

## Current Features

- D&D 5e (2014) magic item compendium integration
- Equipment categories
- Item variants

## Development Setup

### Requirements

- Docker Desktop
- WSL2 with Ubuntu
- Git

### Installation

1. Clone the repository:

   ```bash
   git clone https://github.com/YOUR_USERNAME/tavernsandtomes.git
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

4. Generate the application key:

   ```bash
   ./vendor/bin/sail artisan key:generate
   ```

5. Start the containers:

   ```bash
   ./vendor/bin/sail up -d
   ```

6. Run migrations:

   ```bash
   ./vendor/bin/sail artisan migrate
   ```

## Project Goals

- D&D compendium management
- Character sheet management
- Campaign and session management
- Quest and NPC management
- Homebrew content
- AI-powered session summaries

## Currently Working on

The focus right now is the campaign and game session API: campaign CRUD, sessions inside a campaign, and quick tools for logging what happens during a session (initiative, attacks, loot and so on).

### Status
 
| Area | Status |
|---|---|
| Campaign CRUD (`/api/v1/campaigns`) | In progress: create/update validation and mass-assignment fixes being tested in Postman |
| Local dev auth bypass | Done (local only, see below) |
| Game sessions API | In progress: controller, requests and resource written, schema being reworked |
| Session schema rework (NPCs, locations, loot, players present) | In progress: rewriting migrations |
| Session event log (quick logging) | In progress: reworking the migration to type / action / characters |


#### Campaigns
- The member roles (DM, Co-DM, Player and the Admin / Story Writer flags) are removed for now. The DM is stored in `campaigns.assigned_dungeon_master`, and a user counts as the game master if they are the assigned DM or the campaign creator.
- `created_by` is set by the server from the logged-in user and should not be accepted from the client.
- Fixed: `campaign_start_date` and `assigned_dungeon_master` were silently dropped on create because they were missing from `Campaign::$fillable` (casts do not make an attribute fillable).
- Update requests use `sometimes` rules so a PATCH with only `campaign_name` is valid.
- Dates are validated strictly as `Y-m-d`.
#### Game sessions
- Endpoints: `GET/POST /campaigns/{campaign}/sessions` and `GET/PATCH/DELETE /sessions/{game_session}` (shallow routes).
- `session_number` is assigned by the server inside a transaction that locks the campaign row (`lockForUpdate`), so two simultaneous creates cannot get the same number. A unique index on `(campaign_id, session_number)` backs this up.
- `dm_notes` only appears in responses for the game master. `ai_summary` is never client-writable.
- No `orderBy` on the `sessions()` relation (it breaks aggregates on Postgres). Order in the query instead.

## ✅ To-Do List  
- [ ] 📜 **Character Sheet** – Track stats, abilities, and backstory.  
- [ ] ✨ **Spell References** – Quick lookup for spells, including descriptions and effects.  
- [ ] 📖 **Campaign & Party Progress** – Log quests, sessions, and key moments.  
- [ ] 🎒 **Party Inventory** – Manage shared loot, gold, and magical items.  
- [ ] 👥 **Party Character Sheet Reference** – Easily view party members’ stats and abilities.  
- [ ] 🎲 **Virtual Dice** – Roll anything from a d4 to a d100 with modifiers.  
- [ ] 🗺️ **Map Explorer** – Navigate iconic locations across Faerûn.  


## License
📜 **License:** MIT  
