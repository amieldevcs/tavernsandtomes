# Changelog

Taverns & Tomes uses [Semantic Versioning](https://semver.org/). Since 0.10.0 the API (`tavernsandtomes`) and the web app
(`web-tavernsandtomes`) each have their own version number, and this file is about the API. While we're below 1.0.0:

- **PATCH** (0.4.0 → 0.4.1): bug fixes, docs, small tweaks.
- **MINOR** (0.4.0 → 0.5.0): a new feature, a big chunk of feature progress, or a breaking change.

Versions before 0.4.0 were never tagged at the time. They were worked out afterwards from the git history.

## [Unreleased]
**App updates** (in progress, planned for 0.11.0)
- Still to do: count magic items for maximum hit points, and for the spell save DC, spell attack and number of prepared spells.

**Game session improvements** (in progress, planned for 0.11.0)
- Still to do: spend a spell slot when a spell is logged, choose story writers in a campaign that has already started, and a campaign setting for one initiative roll per group of monsters or per monster, which comes with the bestiary.

## [0.10.1]: 2027-01-01
**Game session improvements** (in progress)

No migration is needed. Release this before web 0.9.6.
### Added
- Starting a campaign can also choose its story writers: `story_writers`, a list of member ids. Members who aren't in the list lose the role, and without the list nothing changes.

## [0.10.0]: 2026-12-30
**Admin panel**

API only: the web app stays on its own version.
### Added
- An admin panel at `/dev_admin` on the API's address, in Vue, with the colours of the web app and animated pages. It uses the same accounts as the web app, but only **dev users** get in. `artisan dev-user {email}` makes somebody one, and `--remove` takes it away.
- A dashboard, and lists of users, campaigns, characters, game sessions and homebrew with search, filters and sorting. All of it is view-only. Diary entries, session notes and invitation links stay private.
- **Compendium**: edit, undo and delete the global items, spells and conditions, for every campaign at once. Something that is still in use can't be deleted.
- **Commands**: download the rules data again or reload races and classes, with the progress of each step.
- The new Taverns & Tomes logo on the login page and in the sidebar, and a favicon.

### Changed
- `dnd:sync-rules` keeps what was changed in the admin panel.
- The live container builds the panel's pages, and the tests on GitHub build them too.

### Removed
- The old React pages, which nothing used.

## [0.9.2]: 2026-12-30
**Game session improvements** (in progress)
### Added
- **Group Roll**: a saving throw or check for the whole party on one line, with a DC, who passed and what happens to them. Tab goes from die to die.
- **Gold** has its own quick log, for money received or spent. Amounts can be typed with their coin, such as `15 sp`.
- Skill checks, attacks, spells and initiative fill in the modifier from the character sheet. Type the die or the total, the other one is worked out, and a DC decides pass or fail.
- Attacks pick a weapon the character owns, and know critical hits and misses. Dice double on a critical hit.
- Cast Spell picks from the character's own spells and knows damage, healing, buffs, saving throws and **rituals**.
- Active spells stay in view during a fight, with the rounds left and a reminder of the concentration save.
- An **End Round** button, and enemies in **Roll Initiative**: `Goblin × 3` becomes three rows, each with its own roll. The order can be changed during the fight.
- Items can be given to an NPC, and then leave the inventory.
- Loots shows the money that came in and went out, strikes through what was given, sold or used, and can edit an item's details.
- **Characters Present** is chosen when a session starts, and is saved.
- The quick logs can be made higher or lower by dragging the top edge, and hidden with the ribbon above it.

### Changed
- Characters are a row of small portraits instead of a dropdown. The choice stays when you switch between quick logs, and follows the initiative order in a fight.
- Notes are told by the Narrator or by a character.
- Coins have an icon in their own colour, and party gold has a piggy bank. Coins there are none of are hidden.
- The quick logs start with Notes, Skill Check, Group Roll and Cast Spell. A fight opens on Attack.
- The hover hints on the session page are gone.

### Fixed
- Every fight stayed in round 1.
- Spells without damage showed "Missed", and healing was logged as damage.
- Number boxes changed when you scrolled the page.

## [0.9.1]: 2026-12-30
**App updates** (in progress)

Web app only: nothing changes in how the API works.
### Added
- The dashboard greets you by your character's name and shows your current campaign with its last session. A new **Party Members** panel has everyone's picture and name, and how many you are.
- Magic items count on the character sheet: ability scores, saving throws, skills, Armor Class, speed, proficiency and passive Perception. The item must be equipped, attuned if it needs that, and its conditions met. Two items with the same name don't add up.
- A number changed by a magic item is green with an arrow up, or red with an arrow down.
- Tooltips show how a number is made up, such as *Adamantine Plate (18) + Pariah's Shield (2)*, and which bonuses don't count right now.
- **Initiative** on the character sheet.
- Buttons show a turning ring while they're busy.
- A menu button that opens the sidebar on phones.
- `NOT_WORKING_YET.md` in the web app: every link and button that waits for a feature.

### Changed
- The party's gold stays in view while you scroll the inventory.
- Links and buttons that did nothing now go somewhere, or are switched off when the feature doesn't exist yet.
- Everything you can click has the hand pointer.
- Multiclassing is switched off on the character sheet for now.

### Removed
- Recent notes and the chronicles on the dashboard, which only had sample text.

## [0.9.0]: 2026-12-30
**Spells**
### Added
- A **Spells** page in the sidebar. Its lists follow the class: known spells, a wizard's spellbook, prepared spells, the spells a subclass gives (Domain, Circle, Oath, Patron...) and what there is still to learn.
- Each class keeps to its own rules: which spells it can pick, how many it can know or prepare, and up to which level. That includes half casters, warlocks, Eldritch Knights, Arcane Tricksters and multiclassing.
- The spell save DC and spell attack with how they are made up, the number of spells, and the spell slots stay in view while you scroll.
- Spell slots are flames: click one to use it, click again to get it back, or restore all of them. They are saved with the character.
- A card for each spell with its school, casting time, range, components, classes, subclasses, damage for the slot and level, and description. Search and filters for the lists.
- Party members can look at each other's spells. Only the player changes their own.
- Spells that dnd5eapi.co doesn't have: 158 for 2014 (Player's Handbook, Xanathar's, Tasha's) and 52 for the 2024 Player's Handbook, the Artificer's spell list, and the spells that subclasses give.

### Changed
- The inventory and the spells share the same rows, cards and layout. The party inventory groups its items by kind.
- Spells have their names from the books: *Bigby's Hand* instead of *Arcane Hand*.

### Fixed
- The damage of spells was not kept when they were imported, and some of it was missing or wrong.

## [0.8.13]: 2026-12-30
**Going live**
### Added
- Uploaded pictures (portraits, guild emblems and homebrew items) are kept on Cloudflare R2 on the live site. Locally they stay in `storage/app/public`.

### Changed
- Smaller picture limits, because Vercel refuses requests over 4.5 MB: 2 MB for each character picture, 4 MB for guild emblems and item pictures.

## [0.8.12]: 2026-12-30
Web app only: the API stays on 0.8.11.
### Fixed
- Registering, logging in and out, and the password and verification emails failed on the live site, because the web app sent them to a wrong address.

## [0.8.11]: 2026-12-29
**Going live** (in progress)
### Added
- The API runs on Vercel in a container (`Dockerfile.vercel`, `Caddyfile`), with a Neon PostgreSQL database.
- The web app passes `/backend` on to the API, so the browser sees one site and logging in works.
- Tests run on every pull request. Publishing a GitHub release puts that version live: tests, then the database, then Vercel.

### Changed
- Email verification links open on the web app's address, and keep working when Vercel passes them on to the API.
- Migrations that are in a release can't be edited anymore: add a new one. The tests check this.

### Removed
- The GitHub Pages workflow of the web app, which was never used.

## [0.8.10]: 2026-12-26
### Added
- Tags for what an item is worn as (`boots`, `cloak`, `gloves`, `belt`, `ring`...) are suggested when tagging an item.

### Changed
- Party gold always shows platinum, gold, electrum, silver and copper, also the ones there are none of.

### Fixed
- Homebrew tagged `boots` can be worn in the Boots slot, whatever its name is. The same goes for the other slots, and for a tag on the item or on one copy of it.
- The note in **Edit item** has the same hint as in **Add Item**.

## [0.8.9]: 2026-12-26
### Changed
- Campaign admins see everything a story writer sees: **Log a Session** and **Add NPC** on the campaign page, and the button to edit an item's information.

## [0.8.8]: 2026-12-26
### Fixed
- **Character Sheet** in the menu under your avatar opens your character sheet, or character creation when you don't have one yet. The menu closes after you choose something.

## [0.8.7]: 2026-12-26
### Changed
- **Add Item**, **Homebrew Item** and everything that writes in the ledger by hand (spend, receive, transfer, exchange, remove an entry) are for admins and story writers only.
- Players no longer change the gold in their own purse; it changes through the session log or by an admin or story writer. They still equip, attune and use their items.
- The DM still gives, edits and removes items, and hands out loot and gold through the session log.

## [0.8.6]: 2026-12-26
### Added
- **Exchange** in the gold dialog, for a visit to a money changer: 100 silver for 10 gold. It has to come out even, and it's written in the ledger.

### Changed
- Coins never turn into bigger ones by themselves. Every purse keeps the coins it was given, so 100 silver stays 100 silver until somebody exchanges it.
- Paying uses the coin the price was named in first, then smaller ones, then bigger ones. A bigger coin is only broken when that's needed, and the change comes back in smaller coins.
- A transfer hands over the same coins the giver had. The ledger, the session log and the gold dialogs show and remember the coin that was typed in.

## [0.8.5]: 2026-12-26
**Equipment** (Dec 26)
- A new or homebrew item says what kind of equipment it is and where it's worn, so homebrew boots go in the Boots slot. "Automatic" goes by the name.
- Weapons and armor can get their damage or Armor Class right away in Add Item.
- Items can have any number of bonuses: AC, saving throws, attack, damage, an ability, a skill and more. The item card shows them; the character sheet doesn't count them yet.
- Unequipping an item ends its attunement. Swapping a weapon between the right hand and Utility/Offhand keeps it.
- The note asks for the item's description and what it does.

## [0.8.4]: 2026-12-26
**Session logs** (Dec 26)
- Loot lines are gold, item lines brown and skill checks purple.
- Items in a log line have the colour of their rarity, like in the Loots panel.
- Gold gained is bold green, gold spent is bold red.
- Finished combat has a dark red background.
- The labels on log lines have dark text, so they can be read on every colour.
- In the quick logs the purse is right of the action.

## [0.8.3]: 2026-12-26
**Loots** (Dec 26)
- Item names have the colour of their rarity, and the bin is red.
- Click an item to see its card.
- Party gold is shown as platinum, gold, electrum, silver and copper coins.

**Confirmations** (Dec 26)
- Every "are you sure?" now opens a modal in the app's own style instead of the browser's alert.

## [0.8.2]: 2026-12-26
**Campaign page** (Dec 26)
- Log a Session and Add NPC are only shown to story writers.
- The guild can only be added or changed by admins and story writers. The API enforces it too, so the DM needs one of those roles.

## [0.8.1]: 2026-12-25
**Fixes** (Dec 25)
- Gold a character already spent can't be taken back by editing or deleting a session log line, or by deleting the session.
- Only a campaign admin can delete a finished session.

**Code quality** (Dec 25)
- Strict types in every PHP file, and return types on every controller method.
- Unused models, components and imports are removed, and the web app has no lint errors.

## [0.8.0]: 2026-12-25
**Campaign invitations** (Dec 25)
- An invitation page behind the link in the email: sign in and accept or decline, or create an account and join in one step.
- Signing up from an invitation verifies the email, so there is no second email to open.
- Clear messages for the wrong account, an unverified email, and expired, cancelled or unknown invitations.
- Accepting opens the campaign you joined.

**Notifications** (Dec 25)
- The notification bell works: unread count, list and mark as read, refreshed every minute.
- The person who sent an invitation is notified when it is accepted.

**Fixes** (Dec 25)
- Login returns to the page you came from.
- The register, forgot password and reset password pages show errors under their fields.
- Dates in the invitations list are readable.

## [0.7.1]: 2026-12-25
**Inventory polish** (Dec 25)
- The character inventory has three columns: the portrait with the magical and attuned counts, the equipped items, and the potion pouch, gold and bag.
- Equipped items show only their picture, slot and name, in the colour of their rarity. The tooltip has the bonuses, and what the item requires in red.
- Utility is now Utility/Offhand, with a button to swap a weapon there with the one in the right hand.
- The bag can be searched, filtered by rarity and sorted, and long lists scroll inside their panel.

## [0.7.0]: 2026-12-25
**Inventory** (Dec 25)
- An Inventory page with everything the party and its characters own, with search, filters and sorting.
- Item cards in the colour of their rarity, to equip, attune, use, give, edit or remove an item.
- Equipment slots, a potion pouch and a belt for every character, on the Inventory page and the character sheet. Attuned items glow, and equipped items show their damage, range and bonuses in a tooltip.
- A gold ledger for the party and every character: received, spent, sold and transferred, with coin conversion.
- A compendium per campaign: the DM and story writers can edit an item for their campaign, or add homebrew with a picture and tags.
- Players manage their own character's items; admins, story writers and the DM manage everything.

**Game session page** (Dec 25)
- Loots are connected to the inventory: add, edit and remove them, and add or subtract party gold.
- Looted, used, given and sold items in the session log change the inventory and the gold. Editing or deleting a line corrects both.
- A new Items quick log (used, gave, sold), and "Spent" for gold.
- New layout: characters present and locations at the top, with the log and loots side by side.

**Look and feel** (Dec 25)
- Arcane buttons have a faded colour and a diamond icon.
- A new popup style, also used for Roll Initiative.

## [0.6.0]: 2026-12-25
**Character proficiencies and starting items** (Dec 23 – Dec 24)
- Armor, shield, weapon and tool proficiencies from a character's race, classes and subclasses, with separate rules for 2014, 2024 and multiclassing.
- A Proficiencies page on the character sheet, where players also choose their tools.
- Starting items for every class, chosen while creating a character or later on the sheet.
- Equipment packs can be edited while choosing: add, remove and count the items inside.
- Characters own items and gold. The Equipment page shows what's equipped and the inventory.
- Equipping items: one armor and one shield at a time, which set the Armor Class. Items without proficiency give a warning but can still be equipped.
- Traits, speed and languages of the 2014 orc.
- Fixes: centered ability scores in character creation, and panels no longer cut off dropdowns and button glows.

**Item catalog** (Dec 22 – Dec 23)
- Weapons, armor, accessories, magic items and other gear for both rulesets, with the bonuses they give.
- Descriptions for the normal weapons and armor.

## [0.5.0]: 2026-12-23
**Characters** (from Dec 21)
- Character creation API and the step form in the web app.
- Character sheet with information, abilities, features and diary pages.
- Diary notes with colored ribbons.
- Editing on the sheet: race, class, level, alignment, languages, ability scores, saving throws, skills and pictures.
- Multiclassing: extra classes with their own level and subclass.
- Maximum hit points can be entered, limited by hit dice and Constitution.
- Class banners in the sheet sidebar.
- Saving throws no longer offer expertise.

**Campaign party and guild** (Dec 22)
- Party cards showing each member's character.
- Guild name and emblem.
- Party members' character sheets can be opened, read-only.
- Restyled actions panel; the last session summary was removed.

**Rules data and session page** (Dec 21 – Dec 22)
- Paladin subclasses use their full "Oath of..." names.
- The session page uses the real party: character names and classes under Characters Present, and real characters in the quick logs and Roll Initiative.
- Session log lines show the character's profile picture.
- Quick log improvements, and the quick logger stays fixed to the bottom of the session page.
- Development seeder with a test character and game session.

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
