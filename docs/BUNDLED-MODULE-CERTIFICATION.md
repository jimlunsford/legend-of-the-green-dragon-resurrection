# Bundled module certification

**Since maintenance task 87 (2026-12-26): 29 bundled modules, 29 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED;
lifecycle/metadata 29 PASS. The 29th is The Lodge's Book (`lodgebook` 1.0), the third module Phoenix 2:33 LLC built for the
game, bundled and on by default (its section below, and "Maintenance task 87" at the end). Since maintenance task 39
(2026-12-21) the 28th has been The Crier's Board (`criersboard` 1.0), the second module Phoenix 2:33 LLC built
for the game, bundled and installed off by default (its section below, and "Maintenance task 39", "Maintenance
task 40" and "Maintenance task 41" at the end). Since
maintenance task 31 (2026-12-20) the 27th has been Thornquill's Gallery (`gallery`, 1.2 since maintenance task 98), the first module Phoenix 2:33 LLC built
for the game, bundled and on by default (its section below, and "Maintenance task 31" at the end). Since maintenance
task 28 (2026-12-20) the 26th has been Multiple Cities (`cities` 1.0), the second module admitted from the module
archive, bundled and installed off by default (its section below, and "Maintenance task 28" at the end). Since
maintenance task 26 (2026-12-19) the 25th has been Deimos' Haberdashery (`haberdasher` 2.6), the first (its section
below, and "Maintenance task 26"). The paragraphs that follow are the Phase 3 record of the 24, kept as written.**

**Accepted counts: 24 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED (Mystical Powers accepted at descendant `cf6a349`, Modern core 36317455788; see the 2026-10-15 reconciliation below). Lifecycle/metadata: 24 PASS. Modern-core merge: NOT READY. Public hosting: NO.**

This 2026-09-14 continuation updates the original all-BLOCKED checkpoint using new mutation evidence. The earlier Phase 3 history remains in [the original checkpoint](history/phase-3/MODERN-CORE-CHECKPOINT-20260913-PHASE3.md). Only the 24 shipped entrypoints are in scope. No archive module was imported. No module is promoted merely because a route renders.

PASS covers the named module in supported bundled use, not arbitrary core/editor routes or public hosting. Find Gold reads server settings, and the shared configuration boundary is now secured; broader administrator editors remain core merge blockers. Optional Cities integration, legacy-column migration and destructive uninstall recovery are outside this fresh-install bundled milestone. A nonsecurity limitation is not invented to disguise a security blocker.

| Module | Version | Lifecycle | Final certification |
|---|---|---|---|
| `cedrikspotions` | 2.6 | PASS | PASS |
| `cities` | 1.0 | PASS | PASS (maintenance task 28) |
| `crazyaudrey` | 1.1 | PASS | PASS |
| `criersboard` | 1.0 | PASS | PASS (maintenance tasks 39 to 41) |
| `dag` | 1.3 | PASS | PASS |
| `darkhorse` | 1.1 | PASS | PASS |
| `drinks` | 1.1 | PASS | PASS |
| `fairy` | 1.1 | PASS | PASS |
| `findgem` | 1.1 | PASS | PASS |
| `findgold` | 1.1 | PASS | PASS |
| `foilwench` | 1.1 | PASS | PASS |
| `gallery` | 1.2 | PASS | PASS (maintenance tasks 31, 32 and 98) |
| `game_dice` | 1.1 | PASS | PASS |
| `game_fivesix` | 1.7 | PASS | PASS |
| `game_stones` | 1.1 | PASS | PASS |
| `glowingstream` | 1.1 | PASS | PASS |
| `goldmine` | 1.0 | PASS | PASS |
| `haberdasher` | 2.6 | PASS | PASS (maintenance task 26) |
| `lodgebook` | 1.0 | PASS | PASS (maintenance task 87) |
| `lovers` | 1.0 | PASS | PASS |
| `outhouse` | 2.0 | PASS | PASS |
| `racedwarf` | 1.1 | PASS | PASS |
| `raceelf` | 1.0 | PASS | PASS |
| `racehuman` | 1.0 | PASS | PASS |
| `racetroll` | 1.0 | PASS | PASS |
| `sethsong` | 1.1 | PASS | PASS |
| `specialtydarkarts` | 1.1 | PASS | PASS |
| `specialtymysticpower` | 1.0 | PASS | PASS |
| `specialtythiefskills` | 1.0 | PASS | PASS |

## Shared evidence

All 24 install, activate, deactivate, reactivate, reinstall and round-trip named setting/preference values using the real API; registrations, dependency enforcement and cache invalidation are tested. All 24 run together. Race/specialty hooks and active daily-hook failure/retry/concurrency tests remain passing. These facts do not certify their untested HTTP mutation boundaries.

The shared player transaction locks/rechecks the actor, binds changed fields, includes related DML, rolls back invalid currency and restores in-memory state on failure. The current-event contract adds POST/CSRF, a session event generation, consumed intent and persisted completion to seven Forest modules. Outhouse additionally persists the paid/free visit stage. Stories, reward ranges, price formulas and probabilities remain historical except documented invalid-state corrections in the continuation checkpoint.

Real HTTP evidence covers Dag placement, Drinks purchase/editor save, all five Cedrik effects, full Stones choose/bet/draw/settle, seven Forest event routes, Outhouse paid/free/wash, Seth song consumption and forged player-preference namespace rejection. See [route security](CORE-ROUTE-SECURITY.md), [serialized state](SERIALIZED-STATE-AUDIT.md) and [continuation results](history/phase-3/MODERN-CORE-CHECKPOINT-20260913-PHASE3-CLOSURE.md).

## Per-module evidence and remaining gates

### cedrikspotions (2.6): PASS

PASS in supported bundled scope: real HTTP purchases, exact configured charges, typed effect values and Transmutation business schema; account reload/fresh login; cumulative rounds retain original modifiers/carry flag; actual New Day carry/reset; actual Forest combat consumes one round and expires; actual Dragon victory/reset strips sickness and retains/removes Vitality HP according to carrydk. Malformed/missing/stale state and duplicate purchase coverage; final-account-write failure rolls back the preceding debug log and exact player snapshot, then a fresh intent retries. Shared settings role/CSRF/replay/bounds/ranges and stored configuration behavior are covered. Core onboarding/combat/Dragon reset authorization remains a separate BLOCKED family.

- Previous certification: BLOCKED. Current route component: PASS in the named scope.
- Prior checkpoint evidence remains in the appended Phase 3 record.

### cities (1.0): PASS

Admitted from the module archive in maintenance task 28 (`MAINT28-20261220.md`; its component record in
`LICENSING-AND-PROVENANCE.md`), bundled and installed off by default, as `game_fivesix` is, and certified in the
supported bundled scope:

- **Lifecycle.** Install, activate, deactivate, reactivate and reinstall, its 16 hooks (`villagetext`, `village`,
  `travel`, `count-travels`, `cities-usetravel`, `validatesettings`, `newday`, `charstats`, `mountfeatures`, `faq-toc`,
  `drinks-check`, `stablelocs`, `camplocs`, `master-autochallenge`, since maintenance task 42 `villagenav` and since
  maintenance task 44 `scene`, priority 50), its five settings and two preferences
  round trips (its mount and drink preferences declared as 1.0's, and read by its hooks), and all 26 active together:
  `ModuleCertificationTest.php::testEveryBundledLifecycleAndMetadataRoundTrip`,
  `testCitiesKeepsItsInfoHooksSettingsAndTheirPair`. A fresh install installs it inactive (`FreshInstallTest.php`); an
  upgraded game gets it installed and inactive from the step `0012-cities`, equal to a fresh install
  (`UpgradeTest.php::testCitiesStepInstallsTheModuleInactiveAsTheFreshInstallDoes`, the release upgrade check).
- **Settings.** Every declaration reads in the settings form, with 1.0's labels and defaults; a danger chance below the
  safe chance, which 1.0's `validatesettings` hook refused, is refused by the form as a pair of its own, and the hook's
  check is kept: `testCitiesKeepsItsInfoHooksSettingsAndTheirPair`.
- **Setting out.** The race modules' destination links stay; a link's GET shows the travel page and changes
  nothing (until maintenance task 66, a page with one button), and its POST, with the form token and a one-use action token, pays once (a free travel, then a forest fight,
  else refused) and records the journey. The road is the safer one to or from the capital and the more dangerous one
  between two villages, from the route, never the request (`d=1` is ignored). A place the game does not know, or the
  place the player stands in, is refused; a superuser's trip (`su=1`) needs the Edit Users flag; a form with no form
  token, a replay, and a trip posted after the game day rolled over are refused and charge nothing:
  `test_web_application.py::test_module_cities_travel_road_fight_event_and_replay`.
- **The road.** The waylaying fight is the road's own route, a stored fight of type `travel` held to the forest's
  schema, which no other route continues: `testCitiesRoadFightIsItsOwnRouteHeldToTheForestSchema`. Its rounds are POSTs, and since
  maintenance task 89 the first press counts when a module changes the player as the page ends:
  `test_fight_page_http.py::test_every_first_press_works_when_a_module_changes_the_player_as_the_page_ends`;
  won, lost and run from, with the coward setting on and off; a GET shows the fight and changes nothing; Continue is
  free and goes only to the journey's destination; a travel event (Find Gold) runs on the road as in the forest and the
  journey goes on, free; the Dark Horse Tavern's visit returns to the road: the HTTP test above and
  `testCitiesRoadFightIsItsOwnRouteHeldToTheForestSchema`.
- **The villages.** The navigation each place blocks at home, in the capital and elsewhere, as 1.0 blocks it, but for
  one of 1.0's blocks: elsewhere it named `clans.php`, a page that does not exist, and since maintenance task 42 (Jim's
  decision of 2026-12-21) it names `clan.php`, and the `villagenav` hook blocks the warrior list's Clan Hall link there
  too, so the halls are in the capital and the home village only. With every active module's village text; a character with no home city the game can reach keeps the capital's forest,
  trainer and shops (Jim's decision of 2026-12-20): `testCitiesVillageNavigationAtHomeInTheCapitalAndElsewhere` and the
  HTTP test above.
- **Home cities and Qexelcrag.** The race module sets the home city for a new character (placed there) and an existing
  one (left where they are); with Cities on, the race villages are places for the travel page, the stables and the
  camps, so the Dwarf module's Grizzly Bear, stored at Qexelcrag (the 1.1.0 known issue), is at a place, and Qexelcrag's
  camp offers it for hire: `testCitiesHomeCityFromTheRaceModuleAndQexelcragAsAPlace` and the HTTP test above.
- **The allowance and the other hooks.** The daily allowance and a mount's extra travels, a travel spent before a forest
  fight, the master's truant penalty, the new day's reset, the capital's stables and camp, the drinks served there:
  `testCitiesTravelAllowanceTruancyTheNewDayAndTheOtherHooks`. The master's truant penalty is not taken from a character
  with no home city the game can reach (Jim's decision 4); `testCitiesMasterTruancyTakesNothingFromACharacterWithNoReachableHome`.
- **The FAQ.** 1.0's text without answer 4's c) and question 6, re-lettered and renumbered (Jim's decision of
  2026-12-20): `testCitiesFaqDropsOnlyTheLinesForSurfacesThisGameLacks` and the HTTP test above. A page of the game, in its
  frame, since maintenance task 70 (a window until then): `test_papers_http.py::test_every_paper_is_in_the_games_frame`.
  Since maintenance task 72 it is "Travel and the Other Villages", a topic of the help that `faq-toc` gives back rather than
  prints; its questions open on the page without their numbers, and "Or press Travel on the village's map." names the map:
  `test_help_and_about_http.py::test_every_string_of_the_old_help_is_there_in_order`.
- **The uninstall.** Everyone not in the inn goes to the capital, with bound values, the signed-in staff member too;
  the uninstall question names the step and its count: `testCitiesUninstallMovesEveryoneButTheInnToTheCapital`.
- Since maintenance task 44 its travel page and a refusal to set out show the travel scene (and, until maintenance task
  66, its form to set out), and
  its road pages the road's, the module's `scene` hook answering on its own pages only (`ArtTest.php`,
  `ModuleCertificationTest.php::testCitiesNamesTheTravelPagesAndTheRoadsScenes` and the HTTP test above).
- Previous certification: none (not in 1.1.2's distribution; its installer names it, off its recommended list).

### crazyaudrey (1.1): PASS

Village pet/play uses authenticated active-module state, a locked player transaction, typed locked server settings, nonnegative affordable cost/profit, a paidvisit preference, daily played state, POST/CSRF and day/action-bound one-use intents. Historical repeat petting is retained; free or repeated daily basket play is rejected. Configured UTF-8/apostrophe/backslash/markup and escaped buff names pass. Actual HTTP tests cover insufficient funds, forged values, GET/no mutation, CSRF, replay, inactive/anonymous access, final-account-write rollback of account/preferences/profit/debug log, fresh retry and New Day reset. Fixed seeds exercise all basket rewards and both loss/lower-bound paths through Forest and Village callbacks; retained Forest HTTP proves current-event completion/replay. Evidence: test_module_audrey_village_authority and testAudreyDeterministicBasketsAndDailyReset.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### criersboard (1.0): PASS

Built for the game in maintenance task 39 (`MAINT39-20261221.md`; its component record in
`LICENSING-AND-PROVENANCE.md`), Jim Lunsford's own work for Phoenix 2:33 LLC, built from Bonumark Stream 0.8.11, bundled
and installed off by default, and certified in the supported bundled scope:

- **Lifecycle.** Install, activate, deactivate, reactivate and reinstall, its seven hooks (`village`, `bioend`,
  `delete_character`, `newday-runonce`, `scene`, since maintenance task 41 `moderatepages` and since maintenance task 57
  `bioactions`, priority 50), its three settings round trips, and all 28 active together:
  `ModuleCertificationTest.php::testEveryBundledLifecycleAndMetadataRoundTrip`. A fresh install installs it inactive,
  with its six tables, `criersboard`, `criersboard_follows`, `criersboard_pins`, `criersboard_blocks`,
  `criersboard_reports` and `criersboard_audit` (`FreshInstallTest.php`); an upgraded game gets both from the step `0014-criersboard`,
  equal to a fresh install (`UpgradeTest.php`, every upgrade path; the release upgrade check). Off keeps every row;
  uninstall drops the six tables: `ModuleCriersBoardTest.php::testUninstallDropsTheTablesAndOffKeepsThem`. A table that
  cannot be made leaves none that call made: `testATableThatCannotBeMadeLeavesNoneThisCallMade`.
- **Header, settings and tables.** Jim's license header word for word, its info, the three bounded settings with the
  decision's defaults (level 5, 5 notices and replies in 600 seconds), each read at its bounds and refused past them,
  and the six tables' columns and indexes: `testHeaderInfoSettingsHooksAndItsPlaceInTheBundle`.
- **Who may post.** From the level, or with a dragon kill, notices and replies alike; below it the board reads and says
  from which level: `testFromTheLevelOrWithADragonKillNoticesAndRepliesAlike`.
- **The limit.** Notices and replies together, counted over the window from what was pinned (`criersboard_pins`, since
  maintenance task 40), not from what is left, a moderator (`SU_EDIT_COMMENTS`) exempt:
  `testTheLimitItsWindowAndTheModerator`, `testPinningAndDeletingAndPinningAgainIsLimited`; the 429 with `Retry-After`, Barnaby's line and
  the text kept read-only on the game's pages: `test_criersboard_http.py`.
- **The text.** 280 characters as typed, colour codes included, the 281st refused; the word filter and the colour cap as
  the chat applies them: `testTwoHundredEightyCharactersTheWordFilterAndTheColourCap`. Every row is the chat's
  (`resurrection_comment_row()`, its board form): the text, the name and the clan tag escaped, nothing made a link,
  never an emote or a game line: `testEveryPlayerValueIsEscapedAndNothingBecomesALink`; the chat's own rows as maintenance
  task 55 drew them, each one's class, link and ban reason still byte for byte as at `3602a9e`:
  `testTheChatsRowsAreByteForByteUnchanged`.
- **Replies and deleting.** One level deep, oldest first, at most 50, the 51st refused; a notice deleted takes its
  replies: `testRepliesOneLevelDeepFiftyAtMostOldestFirst`. Since maintenance task 89 a reply comes back to Everyone, opened at the
  reply: `test_criersboard_http.py::test_a_reply_comes_back_to_everyone_opened_at_the_reply`. Someone else's or one not there is refused and changes
  nothing: `testDeletingSomeoneElsesOrOneNotThereIsRefusedAndChangesNothing`; a replayed POST is 409 on the game's
  pages, and since maintenance task 69 Take Down asks first on a page from the server (`test_criersboard_http.py`).
- **Pages.** Since maintenance task 69 the four tabs, Everyone, Following, Replies and Yours, and a player's notices,
  newest first, 25 to a page, Older and Newer:
  `testRecentAndAPlayersNoticesNewestFirstTwentyFiveToAPage`; the bio page's foot, and since maintenance task 57 Follow and Block among
  its buttons (`test_player_pages_http.py`), for a signed-in player only:
  `testTheBioFootIsShownToASignedInPlayerOnly`; the village's Info link and the board's scene
  (maintenance task 44): `testTheVillageLinkAndTheScene` and the HTTP test, with no inline style or script.
- **Follows** (maintenance task 40). One-way and at once, at most 500, nobody told; oneself, a player not there or
  locked, and the 501st refused with nothing changed: `testFollowAndUnfollowAreAtOnceAndEachRefusalChangesNothing`. The
  Following tab and Players You Follow, the signed-in player's own rows whatever the request carries:
  `testTheFollowingPageItsOrderItsPagesAndItsTwoEmptyLines`. Nobody else sees who follows whom, the staff's account
  editor included: `testNobodyElseEverSeesWhoFollowsWhom`. The bio's two counts, locked accounts left out:
  `testTheCountsLeaveOutLockedAccountsAndALockedPlayersBioOffersOnlyUnfollow`. The way back, a foreign value ignored, and
  a replayed POST 409: `test_criersboard_http.py`.
- **New replies** (maintenance task 40). Counted on the Replies tab, since maintenance task 69, until it is opened, never
  one's own, a locked player's or a blocked one's, and never in the kept page: `testNewRepliesAreSaidUntilThePageIsOpened`. A name's markup escaped on each new page:
  `testANameIsEscapedOnEachNewPage`.
- **Report** (maintenance task 41). One report a player an item, with a reason of up to 100 characters, 20 open at
  most; one's own, one not on the board, one reported already and a reason that cannot be read refused with nothing
  changed: `testReportOnceAnItemAndEachRefusalChangesNothing`, `testReportIsOnEveryRowOfAnotherPlayerAndSaysReportedOnceDone`.
  It asks first, and the page the game keeps never tells where it was made:
  `test_criersboard_http.py::test_report_asks_first_and_keeps_nothing_of_where_it_was_made`.
- **What the kept page and the allowed links tell** (maintenance task 69). On each page and press, those of a player who
  follows or blocks somebody are those of one who does not, less tokens, counters and times; on Following the random words
  its names lead by follow what it lists, and name nobody:
  `test_criersboard_http.py::test_the_kept_page_and_links_tell_nobody_whom_a_player_follows_or_blocks`. Since maintenance task
  70 "Back to the Game" opens a page with a private part again by its own address, once, and the copy, the links and the
  return page still tell nothing: `test_papers_http.py::test_nothing_tells_staff_whom_a_player_follows_or_blocks`.
- **Block** (maintenance task 41). At once, at most 500, the follows both ways gone with it, nobody told:
  `testBlockAndUnblockAreAtOnceTakeTheFollowsAndEachRefusalChangesNothing`. Every query a player's page makes leaves out
  the other player, each way: `testABlockHidesEachPlayerFromTheOtherInEveryQuery`. What a blocked player gets is word for
  word a locked account's: `testABlockedPlayerSeesWordForWordWhatALockedAccountGives` and its HTTP test. The list is the
  blocker's own and never in the kept page: `testBlockedPlayersIsThePlayersOwnListAndIsNeverKept`.
- **Staff** (maintenance task 41). Take It Down, Keep It and Put It Back (Remove, Keep and Restore until maintenance task 76), each a
  POST with both tokens, answered with a 303 to the page it was made on when it is done, and the flag read again in its
  transaction: `testStaffRemovalWhatTheAuthorAndTheOthersSeeAndRestore`, `testKeepTheCountAndTheHook`. A reported line its
  author deletes leaves a copy in the audit: `testDeletingAReportedNoticeLeavesACopyForStaff`. The lists, their order and
  the author's link: `testTheStaffListsTheirOrderTheirPagesAndTheAuthorsLink`. Every value escaped:
  `testEveryValueIsEscapedOnEachNewPageTheStaffsIncluded`. Every staff address refused without its flag, GET and POST:
  `test_criersboard_http.py::test_the_staff_page_its_count_and_its_audit`.
- **A deleted character.** Their notices, the replies on them, their replies on others' notices, their follows both ways,
  their pin times and, since maintenance task 41, their blocks both ways, the reports they filed and the reports on every
  row that goes, go in the deletion's
  transaction and stay on its rollback: `testADeletedCharactersNoticesAndRepliesGoWithItAndStayOnARollback`. Deleted
  while the board is off, their rows go once a game day (`newday-runonce`, in daily maintenance's transaction), nobody
  else's changing, a locked account's included:
  `testTheDailyHookTakesTheRowsOfACharacterDeletedWhileTheBoardWasOff`.
- Previous certification: none (new in maintenance task 39).

### dag (1.3): PASS

PASS: real funded PvP win derives actor, target and payout from locked server state; mature open bounties pay once, own/delayed/closed rows do not pay. Four actual CHECK-constraint failures at bounty close, bounty news, in-game mail and final winner credit roll back account/victim/bounty/news/debug/mail state. Fresh intent retries preserved combat safely. Anonymous/ordinary/insufficient/authorized administrator place/close/cleanup/list HTTP matrix, malformed/deleted IDs, invalid targets/amounts, GET/CSRF/replay and literal UTF-8/apostrophe/backslash/LIKE-symbol searches pass. General core settings, account deletion and remaining PvP defeat/inn/combat gates remain separate core blockers.

- Component route result: PASS.

- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### darkhorse (1.1): PASS

PASS in supported bundled scope: mounted entry derives the account mount and declared findtavern preference from server state and uses POST/CSRF/one-use intents; GET does not enter. No mount, invalid/disabled preference, stale/removed mount and replay are tested. Actual Forest discovery and persisted event dispatch are exercised without a mount; forged developer event-handler input cannot select an event for a normal user. Exit is one POST press and a GET only shows the tavern (maintenance task 65); replay cannot re-enter or pay. Existing wager/abandonment/information tests remain passing. Shared typed tavern settings and declared mount preferences, including cross-object/module attempts, bounds, stale/deleted objects, output and transaction rollback, are covered.

- Previous certification: BLOCKED. Current route component: PASS in the named scope.
- Prior checkpoint evidence remains in the appended Phase 3 record.

### drinks (1.1): PASS

PASS: protected active purchase, server price, configured hardlimit/maxdrunk boundaries, bounded drunkenness and actual New Day reset pass. Real editor create/save/activate/deactivate/delete passes for SU_EDIT_USERS and legitimately stored canedit; anonymous/ordinary/insufficient/forged/revoked editors are denied. Typed extreme values round-trip; out-of-range, arrays, unknown fields, invalid IDs, GET, missing CSRF and duplicates are rejected. UTF-8/apostrophe/backslash and markup storage/rendering pass. General configuration and administrator preference assignment remain separately tracked core gates.

- Since maintenance task 89 a drunk's `*hic*` stands between letters: `TalkTest.php::testADrunksHicStandsBetweenLetters`.
- Component route result: PASS.

- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### fairy (1.1): PASS

All seven historical outcomes are deterministic: configured turns, net gem reward, max/current HP and specialty skill/use increments. Award boundaries 1 and 5 and both carry flags pass. No-gem give and decline paths complete without reward. Declared settings and bounded accumulated HP fail closed before rewards or recalculation. Real shared-editor invalid/boundary/replay cases and actual Dragon processing prove extra-HP carry/removal. Temporary means maximum HP that does not survive Dragon Kill; Fairy has no separate temporary-HP-only reward. Retained Forest HTTP covers current event, POST/CSRF, completion and replay. Evidence: testFairyConfiguredOutcomesCarryAndInvalidState, test_fairy_settings_and_dragon_carry_http, test_module_purchases_post_csrf_replay_and_effects.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### findgem (1.1): PASS

Simple supported Forest reward passes actual GET/no-effect, POST/CSRF, exactly one gem, persisted completion and replay rejection. Active-module/current-event authorization, bound transactional writes and currency bounds apply. No direct mutation, user setting, object preference or serialized state. Optional Cities travel integration is outside this bundled scope.

- Component route result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### findgold (1.1): PASS

Supported Forest reward passes actual GET/no-effect, POST/CSRF, level-scaled historical reward range, persisted completion and no repeat reward. Server settings supply amounts; bound transactional writes reject invalid resulting currency. No player amount authority or serialized state. Optional Cities integration is outside scope; general administrator settings editor remains a separate core blocker.

- Component route result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### foilwench (1.1): PASS

Current Forest event requires POST/CSRF and consumed intent. Real HTTP proves exactly one gem spent and one Dark Arts skill increment, no replay increment, no reward without a gem and malformed operation rejection. Existing specialty hook fixtures cover the bundled skill handlers. Bound player/pref transaction and safe LoGD output; no serialized state.

- Component route result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### gallery (1.2): PASS

Built for the game in maintenance task 31 (`MAINT31-20261220.md`; its component record in
`LICENSING-AND-PROVENANCE.md`), Jim Lunsford's own work for Phoenix 2:33 LLC, on by default, and certified in the
supported bundled scope:

- **Lifecycle.** Install, activate, deactivate, reactivate and reinstall, its six hooks (`village`, `battle-victory`,
  `playerportrait`, `biostat`, and since 1.2 `ownportraits` and `chooseportrait`; 1.1's `bioinfo`, `bioactions` and `superuser` went with
  its editing and its staff page), its four settings round trips, and all 29 active together:
  `ModuleCertificationTest.php::testEveryBundledLifecycleAndMetadataRoundTrip`. A fresh install activates it
  (`FreshInstallTest.php`); an upgraded game gets it from the step `0013-gallery`, equal to a fresh install
  (`UpgradeTest.php::testGalleryStepInstallsAndActivatesTheModuleAsTheFreshInstallDoes`, the release upgrade check).
- **Settings and prices.** The four prices are bounded whole numbers (`levelprice` at most 6628035, so a level 18
  portrait stays within 2147483647) with the decision's defaults, each read at its bounds and refused past them, and a
  stored value the form refuses closes the shop: `testGalleryDeclaresItsHeaderInfoAndBoundedPriceSettings`. A creature
  or master costs its kit level squared times `levelprice`, the kit's level and not the editable tables'; another race
  `raceprice`; the Green Dragon `dragonprice`: `testGalleryPricesEachPortraitFromTheKitAndItsSettings`.
- **Unlocks.** A creature only by the gallery's own record of a won fight but training, PvP and the dragon, and only a
  creature the kit drew; a master by a won training fight, a level this cycle above its own, or a dragon kill; the
  Green Dragon by a dragon kill; a race from the start: `testGalleryUnlocksEachKindOfPortraitByItsDeed`. Recording an
  unlock never changes or refuses a fight: a write the database refuses is logged by `FailureLog` and the foe comes back
  unchanged: `testGalleryNeverStopsAFightWhenItsDataFails`.
- **Buying and hanging.** Each a POST with the form token and a one-use action token (since maintenance task 67 one token a
  page, bound to the account and the prices the page shows, a changed price or a portrait the page did not offer refused), in
  one transaction with the module's row, its settings and the player's preferences locked: bought once and kept, the gold taken
  once; not enough gold, a locked portrait and the locked Green Dragon take nothing; an owned one hangs free; the player's own race
  is free; a failure after the gold is taken rolls back whole; a closed shop or a dead player sells nothing; the
  portrait shown goes through the `playerportrait` hook only while owned:
  `testGalleryBuysAPortraitOnceAndHangsOwnedOnesFree`; on the game's pages, with a replay and no form token:
  `test_web_application.py::test_module_gallery_pages_post_replay_and_portrait` and `test_gallery_pages_http.py` (maintenance
  task 67: each try to pay twice, pay less or buy what the page did not offer).
- **The rolls.** Every title at a kill count below the player's, in their gender, but the one shown; none before a
  dragon kill; 5,000 from gold on hand; a custom title refuses, and a name that would not fit is refused before any gold
  is taken; the title shows until the next dragon kill: `testGalleryRollsSellAnEarlierTitleUntilTheNextDragonKill`.
  `valid_dk_title()` keeps a lower rank's title, so the title editor's rebuild leaves it:
  `testValidDkTitleKeepsALowerRankTitleAndTheRebuildLeavesIt`.
- **The portrait hook and the village.** Anything core cannot resolve shows the race portrait:
  `testThePortraitHookFallsBackToTheRacePortraitForAnythingItCannotResolve`. The shop is on Market Street in the
  capital only, with the hotkey y: `testGalleryLinksFromMarketStreetWithItsOwnHotkey` and the HTTP test above; its
  pages show the gallery's scene (maintenance task 44; `src/Ui/Art.php`;
  `ArtTest.php::testEachMappedModuleShowsItsPlacesScene`) and, since maintenance task 67, stand in frames and rows that fit a
  phone (`test_gallery_pages_http.py`, `test_ui_forms.py`), with no inline style or script.
- **Honors.** Four of them on a player's page, from the game's own records, numbers of the page's since maintenance task 57
  (`resurrection_bio_number()`): `testGalleryHonorsShowWhatTheGameRecords`.
- **The portraits on Edit Your Page (1.2, maintenance task 98).** The gallery gives the ones a player owns by the hook
  `ownportraits` and takes the choice by `chooseportrait`, which looks again at what they own inside the page's own
  transaction: `testTheGalleryGivesThePortraitsOwnedAndTakesAChoice`, `test_players_page_http.py::test_the_portraits_and_the_banners`.
- **What was the gallery's until 1.2 is the core's** (maintenance task 98; `lib/player_page.php`): the motto, the links, their
  level, the page that edits them and the staff's Mottos and Links, each rule as it was (`testTheMottoAndLinkRulesOfAPlayersPage`,
  `testAPlayersPageShowsTheMottoAndTheLinks`, `testEditYourPageSavesOnlyAsTheRulesAllow`,
  `testStaffActionsOnMottosAndLinksPlanTheirWritesAndMailsAndRefuseWhatDoesNotFit`). The upgrade step `0021-a-players-page`
  moves what the module's preferences held: `UpgradeTest.php::testThePlayersPageStepMovesEveryMottoAndLinkOutOfTheGallery`.
  The old address `op=profile` leads to Edit Your Page (`test_gallery_pages_http.py`). A game with 1.0 or 1.1 upgrades to 1.2
  and holds what a fresh install holds, its prices and what each player beat, owns and shows kept:
  `UpgradeTest.php::testGalleryUpgradesFromItsEarlierVersionsToWhatAFreshInstallHolds`.
- Previous certification: PASS at 1.0 (maintenance task 31) and at 1.1 (maintenance task 32).

### game_dice (1.1): PASS

PASS: server-owned wager, roll, attempts and result; positive affordable committed stake; finite bet/pass/keep with at most three player rolls; historical opponent stopping rules and payouts; POST/CSRF, one-use state intent, abandonment, wrong-game and forged-field rejection; real HTTP progression/settlement/rollback/replay and deterministic opponent branches on both targets.

- Component route result: PASS.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### game_fivesix (1.7): PASS

PASS: server-configured bounded cost/daily quota/jackpot, committed stake, server dice/result, unique wager generation, one-use POST/CSRF, locked shared jackpot and atomic player/pref/settings writes; exact payout/cap/reset unit branches, actual HTTP rollback and replay, two actors on two loopback servers with serial-equivalent jackpot/account results, plus actual New Day hook counter reset on both targets. General administrator settings editor remains a separate core merge blocker.

- Component route result: PASS.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### game_stones (1.1): PASS

PASS: account-owned, unique-generation JSON wager envelope; stake debited atomically on bet; exact Stones conservation schema; finite choose/bet/draw/settle; loss/tie/win return 0/1/2 stakes; explicit no-refund abandonment and conflicting-game rejection; full HTTP game, replay, malformed state, all-in unit branch and database settlement-failure rollback on both targets.

- Component route result: PASS.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### glowingstream (1.1): PASS

All ten historical rolls are forced with fixed seeds: death retaining gold/experience, near-death HP/turn loss, full healing plus a turn, gem, turn-only and healing-only results. HP/turn lower bounds and decline are asserted. Retained real Forest HTTP proves current-event authority, POST/CSRF, completion and replay. This module declares no configurable effect values, gold gain/loss or other tunable settings; those generic checklist branches are not applicable. Optional travel remains outside bundled scope. Evidence: testGlowingStreamEveryShippedOutcome and test_module_purchases_post_csrf_replay_and_effects.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### goldmine (1.0): PASS

PASS in supported bundled scope: actual Forest HTTP forces all 20 historical mining rolls, no reward, gold, gems, combined rewards, cave-in death, exact configured gold/gem loss (0/25/50/100 percent across HTTP and retained unit evidence), no mount, tether, auto-tether, mount survival/death/player save, and rescue via all four shipped race hooks. Validated declared settings and mount preferences, current mount record and race rescue settings bind the one-use event intent and are rechecked under transaction locks. GET preserves gameplay state; anonymous/inactive, malformed action, missing/stale mount, malformed preferences/settings, stale form and replay checks pass. Final-account-write failure rolls back account/news/debug writes; failed intent remains consumed and fresh retry succeeds. Story output retains color formatting and escapes HTML. No random distribution test or gameplay rebalance.

- `test_goldmine_deterministic_http_authority`, retained `testGoldmineDeathWithoutMountHasDefinedOutcome`, shared mount/settings editor HTTP tests, and all 24 lifecycle checks.
- Both supported targets: Modern core [34837310102](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34837310102), baseline [34837310095](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34837310095).

### haberdasher (2.6): PASS

Admitted from the module archive in maintenance task 26 (`MAINT26-20261219.md`; its component record in
`LICENSING-AND-PROVENANCE.md`), on by default, and certified in the supported bundled scope:

- **Lifecycle.** Install, activate, deactivate, reactivate and reinstall, its four hooks (`village`, `biostat`,
  `dragonkilltext`, `validateprefs`, priority 50), its six settings and two preferences round trips, and all 25 active
  together: `ModuleCertificationTest.php::testEveryBundledLifecycleAndMetadataRoundTrip`. A fresh install activates it
  (`FreshInstallTest.php`); an upgraded game gets it from the step `0011-haberdasher`, equal to a fresh install
  (`UpgradeTest.php::testHaberdasherStepInstallsAndActivatesTheModuleAsTheFreshInstallDoes`, the release upgrade
  check).
- **Settings.** Every declaration reads in the settings form, with 2.6's labels and defaults; `sizebase` was 2.6's
  `float`, a type the form refuses, and `lowesthat` and `perpage` are bounded from 1; a stored value its declaration
  refuses closes the shop: `testHaberdasherDeclaresItsSettingsSoTheFormReadsAndBoundsThem`, and the settings page opens
  in `test_game_settings_http.py::test_module_settings_are_one_closed_disclosure`.
- **Buying and upgrading.** Each a POST with the form token and a one-use action token, the gold taken and the hat set
  in one transaction: a buy at the starting price, an upgrade by the improve percent, "spend all", 2.6's refusals in the
  story (no gold, more than the player has, below the starting price, below the improve percent), the refusals that
  change nothing (a second hat, an upgrade with no hat, below a raised starting price, past 2147483647 gold, a stored
  value the game cannot read, a closed shop, a dead player) and a failure after the gold is taken rolled back whole:
  `testHaberdasherBuysAndUpgradesInOneTransactionAndChangesNothingOnARefusal`,
  `testHaberdasherTakesWholeNumbersOfGoldOnly`; on the game's pages, with a replay, no form token and amounts that are
  not whole numbers: `test_web_application.py::test_module_haberdasher_pages_post_replay_and_list`.
- **The customer list, the bio line and the village.** Biggest hats first, its pages with bound values, a page past
  the last showing the last, an invalid page refused; the bio's hat size; the shop on Market Street in the capital
  only: `testHaberdasherCustomerListPagesTheBioLineAndTheMarketStreetLink` and the HTTP test above; the list is every
  list of players' rows (`test_ui_forms.py`; until maintenance task 66 a fitted table) and its gold box is labelled. Since maintenance task 44 its pages show the
  haberdashery's scene (`src/Ui/Art.php`; `ArtTest.php::testEachMappedModuleShowsItsPlacesScene`).
- **The dragon kill and the user editor.** With `losepercent` 0 the hat is kept as it was; above 0 it loses that share,
  burnt away at or below the starting price; the user editor gets the size the worth gives, as text:
  `testHaberdasherDragonKillKeepsOrBurnsTheHatAndTheUserEditorGetsText`, and since maintenance task 89 only when its size or its worth
  was changed there: `test_accounts_pages_http.py::test_a_hat_is_measured_again_only_when_its_size_or_its_worth_was_changed`. Since task 26's follow-up the module never
  refuses a kill: settings the game cannot read, or with a loss percent above 0 a worth it cannot read, leave the hat
  exactly as it is, write one failure line with no player value in it (`FailureLog`), and a real kill
  (`resurrection_dragon_complete()` in the player's transaction) completes:
  `testHaberdasherNeverRefusesADragonKillOverSettingsTheGameCannotRead`,
  `testHaberdasherNeverRefusesADragonKillOverAHatWorthTheGameCannotRead`. The shop still closes on those values, and
  the user editor still refuses the save.
- Previous certification: none (not in 1.1.2's distribution).

### lodgebook (1.0): PASS

Built for the game in maintenance task 87 (`MAINT87-20261226.md`; its component record in `LICENSING-AND-PROVENANCE.md`),
Jim Lunsford's own work for Phoenix 2:33 LLC, on by default, and certified in the supported bundled scope:

- **Lifecycle.** Install, activate, deactivate, reactivate and reinstall, its eight hooks (`dragonkill`, `pointsdesc`,
  `boughtweapon`, `boughtarmor`, `boughtmount`, `everyhit-loggedin`, `bio-mount` and `superuser`, priority 50), its seven
  settings round trips (six until maintenance task 87b), and all 29 active together:
  `ModuleCertificationTest.php::testEveryBundledLifecycleAndMetadataRoundTrip`. A fresh install activates it
  (`FreshInstallTest.php`); an upgraded game gets it from the step `0015-lodgebook`, which also pays 25 points for each dragon
  an account has slain, in one transaction and once: `UpgradeTest.php::testLodgebookStepInstallsTheModuleAndPaysEveryKillOnce`,
  the release upgrade check.
- **Settings.** Whole numbers within bounds, with the decision's defaults: `testItsHeaderInfoAndSettings`. A price of 0 takes
  the thing off the shelf, a change's price of 0 makes a change free: `testEveryPriceIsReadAgainAndZeroMeansWhatTheSettingsSay`.
  A stored value the form refuses closes the shelf and leaves the page whole.
- **A name.** What may be in one, 30 characters and 31, accents, other alphabets, stacked marks, spaces, every other ASCII
  character refused, and a word the installed filter knows, whoever asks: `testANameItTakes`, `testANameItCannotTake`,
  `testEveryOtherAsciiCharacterIsRefused`, `testAWordTheFilterKnowsIsRefusedWhoeverAsks`.
- **Colors in a name** (maintenance task 87b). Only the player's own letters with the barman's fourteen marks, 32 characters as
  stored at most, written to the account and kept through every new title; a letter changed, another code and a doubled backtick
  are refused: `testAColoredNameInItsShortestForm`, `testTheLettersAreThePlayersOwn`, `testOnlyTheColorsCanChange`,
  `testThirtyTwoCharactersAsStoredAndNoMore`, `testColorsAreBoughtKeptThroughAKillAndCostAChangeAfter`,
  `testEveryCachedListThatHoldsANameIsCleared` and `test_lodge_colors_http.py`.
- **Paying.** Points only, and never gold; each a POST with the form token and a one-use action token, in one transaction with
  the module's row, its settings and the preferences locked: paid once, at the price the button said, for the name it said;
  a point short, a changed price, a module turned off, an old form, another player's and a GET change nothing; a write that
  fails leaves nothing: `testANameGoesOnTheWeaponAndTheShopsNameIsKept`, `testAWriteThatFailsLeavesNothing` and
  `test_lodge_shop_http.py`.
- **Where a name is.** The weapon's and the armor's in the account, the shop's own name kept beside it, their strength and
  their worth in trade unchanged; the next one bought gets it inside its purchase, which is undone when it cannot:
  `testAPurchaseThatCannotKeepTheNameIsUndone`. The mount's put on its row where the row is loaded, and stored nowhere else:
  `testAMountsNameIsPutOnItsRowAndNowhereElse`. Every page that shows one: `test_lodge_shop_http.py`.
- **A dragon kill.** The points once, in the kill's own transaction, at 25, another number and 0, and none when the kill
  fails: `testAKillPaysOnceInItsOwnTransaction`, `testAKillThatFailsPaysNothing`.
- **Nights at the inn.** Ten at a time, one less for each room, in the room's own transaction: `testNightsAreBoughtByTenAndUsedOneByOne`.
- **The staff's page.** `SU_EDIT_COMMENTS`; Clear asks on a page from the server, gives the shop's name back, mails the
  player and writes the debug log, once: `test_lodge_shop_http.py`. A name's colors the same way, which takes the colors and
  leaves the letters: `test_lodge_colors_http.py`.

### lovers (1.0): PASS

PASS: actual Inn-to-form HTTP preserves seven alternative flirt choices on both NPC paths; married +/- charm/buff, unmarried success/no-effect/loss, bounded choices and forged effect/path rejection, living/current daily eligibility, active/authenticated module, read-only GET, POST/CSRF/state intent, stale/replay rejection, database persistence and subsequent login, actual New Day reset plus marriage attrition/divorce, final-account news/debug/preference rollback and fresh retry, escaped configured text with LoGD formatting. Evidence: test_lovers_alternative_choices_daily_authority_http.

- Both supported targets: Modern core 34841113158, baseline 34841112989 at `72a43cc0cfd4e6e653a943a5377d7adbfc4139db`.
- Previous certification: BLOCKED. No sequential dialogue stages were introduced.

### outhouse (2.0): PASS

Real HTTP deterministically covers paid/free entry, configured cost, paid gold/gem/turn rewards, no reward, free gold reward/no reward, no-wash penalty and currency floor, exhausted daily visits, fresh-form stage bypass, GET/no mutation, CSRF, duplicate/replay, invalid settings/preferences and actual New Day reset/fresh entry. Locked declared settings and strict used/stage values reject malformed state; intents include account/game-day context. The historical nowash comparison (roll >= badmusthit) is retained. Evidence: test_outhouse_configured_outcomes_http and retained paid/free/wash HTTP.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### racedwarf (1.1): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Dwarf creature-gold modifier and no-Cities location semantics remain unchanged.

- Recovery correction: the Markdown row and subsection were stale; JSON and the accepted race-onboarding matrix already recorded PASS. This is reconciliation, not a new promotion.
- Exact metadata and lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

### raceelf (1.0): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Elf defense, PvP/adjuststats and New Day buff formulas remain unchanged.

- Previous certification: BLOCKED. Existing runtime, lifecycle and combined-hook evidence retained.

### racehuman (1.0): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Human daily Forest-fight bonus remains +2 at its historical default.

- Previous certification: BLOCKED. Existing runtime, lifecycle and combined-hook evidence retained.

### racetroll (1.0): PASS

PASS: test_race_onboarding_http_authority follows real rendered POST forms and independently proves active choice display, authenticated/CSRF authority, exact race/main-village persistence, forged race/module/filename/location/stat rejection, stale/inactive/anonymous denial, no selection GET, no automatic inactive fallback, duplicate/reselection/replay rejection, final-account rollback and fresh retry. Cities remains absent. Both supported targets pass at 77c58792f87afad71c0db5fc77042cd39ab418b8, Modern core 34842503298 and Baseline integrity 34842503326. Troll attack, PvP/adjuststats and New Day buff formulas remain unchanged.

- Previous certification: BLOCKED. Existing runtime, lifecycle and combined-hook evidence retained.

### sethsong (1.1): PASS

Actual HTTP forces every one of the 19 song results, plus female charm, HP floor, insufficient gold, zero gems and overfull HP. Configured fixed rewards/losses and visit limits, no-effect result, GET/no mutation, CSRF, replay, exhaustion, a second fresh valid visit and New Day reset pass. Declared ranges, paired reward bounds, nonnegative effect/counter values and locked current settings are checked before mutation. One-use intent includes account/game-day context. Historical song content, odds and effect formulas are retained. Evidence: test_sethsong_all_configured_effects_http and retained Seth HTTP/newday hook fixtures.

- Previous certification: BLOCKED. Current supported bundled scope: PASS.

### specialtydarkarts (1.1): PASS

PASS in supported bundled Dark Arts scope: retained onboarding; levels 1/2/3/5 and exact costs; Forest/Dragon authority; adverse/defeat accounting and duration; SkeletonCompanionState, SpecialtyCombatState and SpecialtyBuffState; New Day after actual use; malformed/stale state and module/file/handler rejection; encounter identity, stored Dragon victory and forged flawless rejection. Accepted companion evidence closes injury/death/removal ordering, healthy/injured carry on player defeat, zero/negative Forest target progression, stale-target rejection, final victory, Dragon exact-zero companion death versus overkill, pending victory/continuation/cleanup, fallback producer and existing-warrior coexistence, real combined casts and natural expiration, terminal ordering, replay, rollback and fresh-form retry. No supported Dark Arts behavior gap remains identified. Evidence: be545112cd8dd7471a3d70e66bc884f211f549b6, Modern core 36306254008 SUCCESS and Baseline integrity 36306254020 SUCCESS; see DARK-ARTS-COMPANION-20260927.md. Earlier continuation fields retain historical checkpoint limits, superseded by this acceptance.

- Final supported bundled module result: PASS; certification 23/0/1.
- Mystical Powers remains BLOCKED; all 24 lifecycle checks remain PASS.

### specialtymysticpower (1.0): PASS

Candidate promotion: retained onboarding, Forest/Dragon authority, exact costs,
malformed/stale rejection, POST/CSRF, replay, rollback, New Day, schema and Dragon
outcome evidence is complemented by six exact HTTP tests closing Earth Fist,
Lifetap and shield progression; regeneration/aura transitions and expiration;
companion ordering, injury and terminal outcomes; all-four-effect natural
expiration; late-write rollback and fresh retry. See the independent
[Mystical Powers evidence](history/phase-3/MYSTICAL-POWERS-20260927.md).

- Final supported bundled candidate result: PASS. Exact-head CI acceptance PENDING.
- 2026-10-15: accepted at descendant `cf6a349` (Modern core 36317455788, Baseline integrity 36317455823), not at the exact candidate. See the reconciliation below.
- The 24/24 candidate milestone does not complete Phase 3 or permit merge/hosting.
- Exact metadata and retained lifecycle evidence remain in the JSON record.

### specialtythiefskills (1.0): PASS

Shared onboarding, Forest and Dragon specialty authority, exact costs, invalid level/use/state rejection, POST/CSRF, replay, persistence, rollback, New Day restoration, buff schemas and retained Dragon-reset hooks have accepted component evidence through `72ab600`. PASS in supported bundled scope. Accepted TS1/TS2/TS3/TS5 target progression and all-four-effect expiration are complemented by exact combined target-transition, final-active-round, terminal rollback and fresh-retry evidence at `2bfe8fc`. See [the independent decision and exact CI evidence](history/phase-3/PHASE3-RECOVERY-20260927.md). Ordinary Forest/general core authority remains a separate merge blocker.

- Final supported bundled module result: PASS.
- Exact metadata, descriptors, hooks, dependencies, database tables and prior lifecycle evidence remain in [the JSON record](BUNDLED-MODULE-CERTIFICATION.json).

## Second Phase 3 continuation evidence

Stones, Dice and Five/Six are promoted after both supported jobs pass the full expanded HTTP, deterministic payout, replay and rollback tests. Modern core 34783935347 and Baseline integrity 34783935406 pass at implementation `1a6cd7340978e68fa43e7b2d015f4ca513d130ec`. Totals: 65 PHPUnit tests / 1612 assertions / 16 Python tests / 300 linted PHP files, zero skips. General settings, object-preference, combat and other core route gates remain independent merge blockers. No other module was promoted or silently declared complete.

## Dag/Drinks continuation evidence (2026-09-14)

Dag and Drinks are individually promoted after their named remaining gates passed on both targets at `d575acfcf7631201b0f195f0fe10be11fe0d63ec`. Counts are **8 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 16 BLOCKED; 24 lifecycle PASS**. The six previously certified modules remain PASS. The JSON includes a concrete next required gate for each BLOCKED module.

Modern core [34792299180](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34792299180) and Baseline integrity [34792299186](https://github.com/jimlunsford/legend-of-the-green-dragon-resurrection/actions/runs/34792299186) pass. Each supported target runs 67 PHPUnit tests, 1,692 assertions and 20 Python tests with zero skips; 302 PHP files lint with zero failures; both PHPStan policies and Composer gates pass. The final documentation commit is rerun and its exact-head result is recorded in PR #1.

Neither promotion certifies the shared administrator configuration/preference editor, all systemmail callers, full PvP core or character deletion. Cedrik's configured prices are closed; its Transmutation persistence and settings-editor gates are still BLOCKED. No other module is promoted by inference from this test count.

## Cedrik / shared editor / Dark Horse continuation

All eight previously certified modules remain PASS. Cedrik and Dark Horse are added only after both supported targets pass. Lifecycle remains 24 PASS. Goldmine gains tested shared preference infrastructure but stays BLOCKED for its configured gameplay outcomes. Other consumers are not automatically certified by a secure shared primitive. See the latest appended checkpoint for all 24 previous/final decisions and remaining gates.


## Remaining effects continuation (2026-09-14)

Five modules promoted individually: Crazy Audrey, Fairy, Glowing Stream, Outhouse and Seth. Goldmine and Lovers remain BLOCKED; all four race and all three specialty onboarding/combat gates remain BLOCKED. The original ten certifications remain intact. Test-only random fixtures are installed solely in disposable test databases and removed afterwards; production random APIs, outcomes and probabilities are unchanged. Current implementation evidence is in the appended closure checkpoint.

Latest supported implementation `77c58792f87afad71c0db5fc77042cd39ab418b8`: 74 PHPUnit tests / 2,231 assertions / 32 Python and HTTP tests / 309 PHP files linted; zero failures or skips on either supported target. Modern core 34842503298 and Baseline integrity 34842503326 SUCCESS. Three specialty certifications remain BLOCKED; this is not Phase 3 completion.

## Specialty onboarding continuation

The shared onboarding implementation and actual HTTP evidence are described in [SPECIALTY-AUTHORITY.md](SPECIALTY-AUTHORITY.md). All three specialties remain BLOCKED until their actual combat boundary is proven. Counts remain **21 PASS / 0 PASS WITH DOCUMENTED LIMITATION / 3 BLOCKED**. Both supported targets PASS at 82bb591d5355ccd0e5a071f1d4fd3efd7033c7ba: 74 PHPUnit tests / 2231 assertions / 33 Python and HTTP tests / 310 PHP files linted; zero failures/skips. Modern core 34886260212 and Baseline integrity 34886260167 SUCCESS. Hook/formula tests do not substitute for HTTP combat certification.


## Dark Arts companion business-state implementation, 2026-09-14 continuation

Starting SHA: `e70429e22d7c0c47570db998e609677c5dcfa2a2`. `SkeletonCompanionState` validates the named skeleton above unchanged ScalarState: exact required fields/text/abilities/ignorelimit, only optional boolean used/suspended, finite positive bounded statistics, current HP at most max HP, and attack/defense/max HP consistent with the historical creation formula. Creation level is recovered from max HP, preserving companions across later player training. No lifetime counter, death immunity, extra modifier, arbitrary ability or nested extension is accepted. Half-point combat statistics remain unchanged. Other named companion arrays are NOT thereby business-certified.

Common hydration rejects malformed encoded maps and skeleton state with a controlled 409 before route gameplay. It preserves the stored blob for explicit repair, with no silent deletion or normalization. The apply_companion producer/fallback also validates skeleton state. Runtime death/removal, combat victory retention, New Day retention and Dragon clearing retain their historical implementation; complete HTTP lifecycle/rollback/replay authority is still pending.

Added SkeletonCompanionStateTest and test_darkarts_companion_business_state_http. The HTTP fixture creates a real skeleton through the existing historical Forest action and checks exact cost 1 (5 to 4), formula statistics, used flag, subsequent login/read, injured/suspended states, malformed stored matrices and unchanged game state on rejected GET/POST. This does NOT certify the historical GET action, stale-form protection, general combat state, or transactional specialty use. CI acceptance pending at this implementation checkpoint. All three specialties remain BLOCKED; **21 PASS / 0 PASS WITH DOCUMENTED LIMITATION / 3 BLOCKED**. Phase 3 incomplete, merge NO, hosting NO.


## Forest specialty transaction implementation

The next implementation adds `forest.php?op=specialty`, shared by DA/MP/TS. GET renders forms, while legacy Forest `skill`/`l` URLs reject before a round. POST requires CSRF and the existing one-use intent bound to player/combat/buff/companion/specialty preference state. The transaction rechecks installed active bundled module, selected identity, strict stored skill/uses, supported level 1/2/3/5 and live Forest state; the request supplies only the level. Existing effect hooks receive the server-resolved identity. Forest round and victory/defeat processing share the existing player transaction. Defeat gains an optional non-flushing mode so the callback can commit before page_footer. Terminal state is cleared inside this specialty transaction. Failed consumed intents require a new form.

`SpecialtyCombatState` is a narrow Forest specialty validator, NOT the general combat schema. It checks exact root/options/enemy key vocabularies, creature identity/name/weapon, bounded HP/attack/defense/level/rewards/player-start HP, finite flags, supported target and reward-map structure. It currently rejects encounters containing dead enemies, rather than claiming multi-target progression certification. Other core combat routes still need their real consumer schemas. No new field/formula/reward value is introduced.

HTTP tests added for all twelve Forest specialty actions: exact use cost and persisted combat/account read, duplicate/replay, late account-write failure after uses and fresh retry; plus stored preference, selected/inactive specialty, level, injected effects, CSRF, combat/target/stale state, anonymous and GET matrices. Exact effect/companion lifecycle/New Day after use and Dragon/other eligible route closure remain incomplete. No specialty promotion. CI pending for this implementation; retained earlier evidence is not represented as acceptance of this new tree. Phase 3 INCOMPLETE, module counts 21/0/3, merge NO, hosting NO.


Accepted Forest component at 353ba60ee0fad71fdc46669009c8a349dc4f0ecc: both supported targets, 80 PHPUnit tests / 2,350 assertions / 35 Python-HTTP tests / 315 lint files, zero failures/skips. Modern core 34892412719 and Baseline integrity 34892412674 SUCCESS. The detailed appended Phase 3 checkpoint separates verified Forest authority/cost/effect-parameter/replay/rollback/New Day evidence from remaining module and general-core gates. Final additional tests cover direct battle include rejection, seeded companion death/removal and actual Dragon win/reset clearing; exact-head acceptance is recorded in PR #1. Module counts remain 21/0/3, with 24 lifecycle PASS; Phase 3 incomplete, merge NO, hosting NO.


## 2026-09-14: consumed effects and independent authority continuation

Implementation `426a36deaaebfb6c4f1c8a59f02ae4d92ac7202d` adds six actual HTTP tests and retains onboarding, twelve Forest actions, rollback/New Day, direct battle entry and companion lifecycle regression. [Specialty combat accounting](SPECIALTY-COMBAT-ACCOUNTING.md) records exact gameplay results, authority matrices, active callers and limits.

All twelve paths independently reject wrong/no/inactive specialty, skill/use failures, malformed/stale/terminal combat and invalid CSRF/levels. All twelve reject uninstalled/inactive modules, missing files and invalid/missing/conditional handlers, including forms issued before availability changed. The dispatcher requires and locks the exact unconditional selected handler. Training and graveyard never expose specialties and now reject forged GET/POST skill/l before bootstrap.

New evidence includes actual modifiers, Lifetap hit/riposte healing, shield reflection, Voodoo zero/below-zero victory, skeleton contribution/death, fallback minions, regeneration/aura/caps/expiration, two-live-target Earth Fist, stale target selection and exact terminal rewards/replay. Remaining adverse-effect/lifetime combinations, Dragon authority, dead-target progression, defeat and specialty buff schemas remain open.

**21 PASS / 0 PASS WITH DOCUMENTED LIMITATION / 3 BLOCKED; 24 lifecycle PASS.** No promotion. General combat BLOCKED; Phase 3 incomplete; merge NO; hosting NO.

Implementation CI: Modern core 34898989358 hit the 15-minute job deadline on both targets (cancelled, no assertion failure in completed tests); full HTTP acceptance was not reached. Both passed 80 PHPUnit tests / 2,350 assertions / 315 lint files, Composer and both PHPStan gates. Baseline integrity 34898989352 SUCCESS. Final publication raises the job limit to 25 minutes without dropping checks; new exact-head acceptance is required. Final publication acceptance uses new exact-head runs recorded in PR #1.


## 2026-09-15: adverse specialty accounting and buff business schema

Continuation from `37bc7d2af907d8ae3b512d51fc0d583e17d627a3`.
`SpecialtyBuffState` validates the finite DA/MP/TS identifiers, exact producer
messages/modifiers/schema, numeric creation fields, positive remaining duration,
and actual engine flags. Authoritative hydration rejects malformed collections
with HTTP 409 before route gameplay, preserving the stored blob for explicit
repair. Buff application and field calculation validate specialty shapes too.
Other named array buffs remain uncertified; this is not the general buff schema.
`ScalarState::read()`, `SkeletonCompanionState` and `SpecialtyCombatState` are unchanged.
No new serialization reader or writer: 89 sites / 44 files / 32 writers-checks /
56 ScalarState reads / one centralized unserialize remains the inventory.

New deterministic HTTP tests cover lethal riposte/retaliation, exact Forest
defeat settlement, shield simultaneous-lethal victory and mushroom recovery,
failed Lifetap, all persistent five-round specialty effects, terminal activation
phase boundaries, and malformed-buff rejection before specialty/ordinary rounds.
Historical costs, formulas, messages and death/victory behavior are unchanged.
See [adverse accounting and limits](history/phase-3/SPECIALTY-ADVERSE-ACCOUNTING-20260915.md).

All three specialties remain BLOCKED: **21 PASS / 0 limitation / 3 BLOCKED**.
Dragon/prologue GET authority, dead-target progression, full multi-target terminal
semantics and remaining companion/area interactions are not closed. Ordinary
Forest mutation authority, general combat/rewards/defeat/recovery and the other
Phase 3 core gates remain BLOCKED. No 24/24 milestone, merge, hosting or Phase 4.
Exact-head CI acceptance is recorded in PR #1 after publication.

### Retained Transmutation error contract

Full run 34961216418 completed all 46 tests on both targets but failed the
existing Transmutation malformed-state assertion (expected 400, got 409).
All five new specialty HTTP tests passed. Hydration now calls the existing
TransmutationState validator before the shared collection check, preserving
its controlled 400 response for null/malformed potion entries. Specialty
corruption remains 409. Neither validator nor the retained test is weakened.
Local recheck passes 83 PHPUnit tests/2398 assertions and authentication,
Transmutation persistence/failure, and the specialty corruption matrix.
New final-head acceptance is required and recorded in PR #1.


## 2026-09-26: Dragon authority and initial defeated-target closure

See [the Dragon execution record](history/phase-3/DRAGON-AUTHORITY-20260926.md) for the route inventory, tests, state contracts and independent certification decisions. Dragon now owns POST/CSRF/state-bound transactional combat and stored-outcome continuation; the historical reset preserves modern login generations. The narrow Forest validator accepts consistent dead-A/live-B history, with focused TS2 progression/settlement tests. Remaining Dark Arts companion/fallback, Mystical Powers aura/area/combined ordering, and TS1/3/5 progression/combined-modifier cases prevent promotion. Counts remain **21 PASS / 0 limitation / 3 BLOCKED**. Final exact-head CI evidence is recorded in PR #1; earlier accepted workflow IDs do not validate this new tree.


## 2026-09-26 recovery and Thieving Skills continuation

Recovered exact SHA `4bd0569e43567f29908434826c9d5dc23ad47460` is accepted by Modern core **36271747607** and Baseline integrity **36271747672**, both completed SUCCESS. Both supported targets passed PHPUnit **88 tests / 2,462 assertions**, Python/HTTP **50 tests**, lint **321 PHP files**, both PHPStan gates and all Composer gates, with zero failures/skips. All 24 lifecycle checks and the retained potion Dragon-reset test pass. The earlier cancelled/failed candidates remain history.

The continuation adds twelve TS1/TS3/TS5 zero/negative-target and victory/defeat scenarios, plus the naturally combined Insult, Backstab, Poison Attack and Hidden Attack sequence through expiration in both Forest and Dragon. These are test obligations until the separate ending-SHA acceptance in PR #1; the recovered parent result does not accept new tests. Defense-only activation, exact use budgets, dead-A immutability, B arithmetic, stale/replay rejection and settlement are asserted. Application source and formulas are unchanged.

Counts remain **21 PASS / 0 limitation / 3 BLOCKED**. Thieving Skills still requires the combined-effects-across-targets and final-active-round/terminal/rollback boundary. Dark Arts and Mystical Powers retain their independently listed companion, area, progression and combination gaps. No 24/24 claim or general-combat closure.


## 2026-09-27: recovery verified from published history

See [the recovery record](history/phase-3/PHASE3-RECOVERY-20260927.md). Exact SHA `72ab600fdc8c959ec3240bdc5abaa72f39bd178e` is ACCEPTED by Modern core 36273713605 and Baseline integrity 36273713736. Both supported targets passed 88 PHPUnit tests / 2,462 assertions, 52 Python/tooling and HTTP tests, 321 PHP lint files, both PHPStan and all Composer gates, with no runtime-matrix failures or skips. The baseline-only job separately skips the database-dependent HTTP class. The Transmutation and authversion regressions remain accepted; Dwarf documentation agrees with JSON. All six recovered commits are retained. New specialty test candidate acceptance is recorded separately; no parent result is substituted for it.


### Accepted specialty continuation and independent decision

Exact candidate `2bfe8fc3c7cee4a8a8ac0c3647571a318d243634` passes Modern core **36285456622** and Baseline integrity **36285456697**. Both supported targets: 88 PHPUnit tests / 2,462 assertions, **55** Python/tooling and HTTP tests, 321 lint files, zero runtime-matrix failures/skips, all Composer and both PHPStan gates. All three new regression matrices pass. **Thieving Skills is PASS; totals are 22 PASS / 0 limitation / 2 BLOCKED, with 24 lifecycle PASS.** Dark Arts retains companion combat/fallback transition gaps; Mystical Powers retains area-effect progression and aura/companion gaps. Full independent reasoning and exact boundaries are in [the recovery record](history/phase-3/PHASE3-RECOVERY-20260927.md). Application source, workflows and serialized readers/writers are unchanged. The 24/24 gate remains open; general combat development has not begun. Phase 3 incomplete, merge NO, hosting NO, PR #1 draft. The final documentation commit requires its own terminal exact-head acceptance recorded in PR #1.


## Accepted Dark Arts certification, 2026-09-27

Engineering candidate `be545112cd8dd7471a3d70e66bc884f211f549b6` is accepted.
Modern core **36306254008** and Baseline integrity **36306254020** are terminal
**SUCCESS**, inspected once without redispatch. Actual matrix job logs establish:

| Job | PHP | Database | PHPUnit | Assertions | Python/tooling/HTTP | PHP lint |
|---|---|---|---|---|---|---|
| 108583392551 | 8.4.26 | MariaDB 11.4.13 | 88 | 2,462 | 60 | 321 |
| 108583392420 | 8.5.11 | MySQL 8.4.11 | 88 | 2,462 | 60 | 321 |

Each target has zero failures and zero skips. Both legacy and infrastructure
PHPStan pass. Composer strict validation, locked install and security audit pass
with no vulnerability advisories. All 24 bundled lifecycle checks remain PASS.
The 60 Python tests comprise 51 HTTP and nine tooling tests.

**specialtydarkarts: PASS. Certification: 23 PASS / 0 PASS WITH DOCUMENTED
LIMITATION / 1 BLOCKED. specialtymysticpower is the sole blocked bundled module.**
The retained onboarding, all four levels/costs, Forest/Dragon authority, schemas,
adverse/defeat accounting, duration, New Day, malformed/stale state, unavailable
module/file/handler, encounter identity, stored victory and forged flawless
rejection evidence remains accepted. The five companion methods and retained
injured-carry/business-state cases pass on both targets, closing injury/death,
healthy/injured companion player-defeat carry, target progression/stale target,
final settlement, exact-zero Dragon companion death versus overkill, pending
victory/continuation/cleanup, fallback producer/coexistence, real combined effects,
natural expiration, terminal ordering, replay, rollback and fresh retry.
No supported Dark Arts behavior gap remains identified. See
[DARK-ARTS-COMPANION-20260927.md](history/phase-3/DARK-ARTS-COMPANION-20260927.md) for exact tests and
historical ordering. This acceptance supersedes its pending-CI decision and the
earlier Dark Arts blocked checkpoint entries; prior checkpoint history is retained.

This closeout changes documentation only. Serialization inventory and trust-boundary
implementation are unchanged, so SERIALIZED-STATE-AUDIT.md requires no update.
Historical integrity PASS: annotated tag `historical-source-1.1.2` object
`51cab4fbe58a234651a3177a56289b18bc152b4d`, source
`bdc29df9bc344774b41e0ad7cae7f6ed2f7512e2`, tree
`4013a0ccc5227e87cd7a22de00b7c322d7aa237c`, 417 files, 11 preservation commits.
Historical repositories are unchanged. Main remains
`999cec6f9c655a840320d982d673bb863c68c2b2`.

Phase 3 **INCOMPLETE**; modern-core merge **NO**; public hosting **NO**.
PR #1 stays OPEN, DRAFT, NOT READY, NOT MERGED. No Mystical Powers development,
general combat, other subsystem, Phase 4, VPS, deployment, release or tag work.
Documentation-head SHA and its one-time workflow inspection are recorded in PR #1;
engineering acceptance stays tied to the candidate above. Stop after publication.
Next engineering task, in a separate execution: close Mystical Powers' remaining
Earth Fist/Lifetap/shield target progression and expiration, and aura/companion
ordering, then independently reassess its bundled certification.

## Mystical Powers candidate milestone, 2026-09-27

24 PASS / 0 limitations / 0 BLOCKED in this candidate; all 24 lifecycle PASS.
Exact-candidate CI acceptance is pending, so last accepted counts remain 23/0/1.
The [new evidence](history/phase-3/MYSTICAL-POWERS-20260927.md) supersedes earlier MP blockers
without rewriting their history. Phase 3 INCOMPLETE; merge NO; hosting NO.

## Mystical Powers acceptance reconciliation, 2026-10-15

The candidate milestone above was never accepted at its own head. Candidate
`0944188301c588ff7d0ff447983b63e6b7f58049` (parent `816e709`) ran Modern core
36313854531, which ended **cancelled** on both engineering jobs during the Python
step when `bc94205` superseded it; its Baseline integrity 36313854438 succeeded.
`bc94205` was cancelled the same way (36315549242).

The first accepted descendant is `cf6a349a0e3b8f7260f5dce1f5f0bb04255af567`: Modern
core **36317455788 SUCCESS** on PHP 8.4 / MariaDB 11.4 and PHP 8.5 / MySQL 8.4, and
Baseline integrity **36317455823 SUCCESS**. The six Mystical Powers HTTP tests are
present and byte-identical at `0944188`, `cf6a349`, `4478c06` and `ef97952`, and
`modules/specialtymysticpower.php` is unchanged from the candidate through
`ef97952`. Shared combat code did change between the candidate and `cf6a349`, so
**acceptance is recorded at the descendant `cf6a349`, not at the original
candidate.** Later accepted heads `4478c06` (Modern core 38712609964) and `ef97952`
(38722109813) run the same tests.

**specialtymysticpower: PASS. Accepted counts: 24 PASS / 0 limitations / 0
BLOCKED; all 24 lifecycle PASS.** Totals are not restated here because CI job logs
were not readable; conclusions come from the GitHub Actions run and job API. Phase
3 INCOMPLETE; merge NO; hosting NO.

## Maintenance task 16: the race modules' place hooks, 2026-12-03

`racehuman` answers `stablelocs` and `racedwarf` answers `camplocs` only while the Cities module is active, as both
already answered `validlocation` and `moderate`; without Cities (the supported scope: Cities is not imported) their
villages are not places, and the mount and companion editors no longer offer them under Availability. The hooks each
module registers, its settings, its onboarding and its other location semantics are unchanged, and a mount or
companion already stored with such a place keeps it (shown in the editors as available nowhere). Record:
`MAINT16-20261203.md`; evidence: `test_world_admin_http.py::test_no_editor_offers_a_place_the_game_lacks_and_a_stored_one_shows_as_available_nowhere`.
The certification status of both modules is unchanged (PASS).

## Maintenance task 26: Deimos' Haberdashery, the first module from the archive, 2026-12-19

On Jim's decisions of 2026-12-18 and 2026-12-19 (`MODULE-POLICY.md`), Deimos' Haberdashery 2.6 by Red Yates is
admitted from `jimlunsford/lotgd-modules` at `ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`, ported to the module author
guide's rules and certified as the 24 were (its section above). The counts are 25 PASS, 0 PASS WITH DOCUMENTED
LIMITATION, 0 BLOCKED, lifecycle 25 PASS. The 24 are unchanged. Record: `MAINT26-20261219.md`; acceptance is CI on the
task's pull request (all 21 Modern core jobs and Baseline integrity).

Task 26's follow-up (`MAINT26-20261219.md`, section 9), on the same pull request: the module's Dragon kill hook no
longer refuses a kill over values the game cannot read (it leaves the hat as it is, logs the failure and lets the kill
go on), and its pages show the village scene. The counts are unchanged.

## Maintenance task 28: Multiple Cities, the second module from the archive, 2026-12-20

On Jim's decisions of 2026-12-19 and 2026-12-20 (`MODULE-POLICY.md`), Multiple Cities 1.0 by Eric Stevens is admitted
from `jimlunsford/lotgd-modules` at `ef92e2df4e27ff29eb596b2b27ce3c9ab2c15187`, ported to the module author guide's
rules and certified as the 25 were (its section above). It is bundled and installed off by default, as `game_fivesix`
is. The counts are 26 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED, lifecycle 26 PASS. The 25 are unchanged.
Record: `MAINT28-20261220.md`; acceptance is CI on the task's pull request (all 21 Modern core jobs and Baseline
integrity).

## Maintenance task 31: Thornquill's Gallery, Resurrection's own module, 2026-12-20

On Jim's decision for maintenance task 31 (`MODULE-POLICY.md`, "Jim Lunsford's own modules"), Thornquill's Gallery
1.0, by Jim Lunsford for Phoenix 2:33 LLC, is built for the game and certified as the 26 were (its section above). It
is bundled and on by default. The counts are 27 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED, lifecycle 27 PASS.
The 26 are unchanged. Record: `MAINT31-20261220.md`; acceptance is CI on the task's pull request (all 21 Modern core
jobs and Baseline integrity).

## Maintenance task 32: the gallery's profile page, 2026-12-20

On Jim's decisions for maintenance task 32, Thornquill's Gallery is 1.1: it adds the profile page (honors, the motto and
links, the staff's Profiles page; its section above) and is certified again as it was at 1.0. The counts are unchanged:
27 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED, lifecycle 27 PASS. Record: `MAINT32-20261220.md`; acceptance is CI
on the task's pull request (all 21 Modern core jobs and Baseline integrity).

## Maintenance task 39: The Crier's Board, part 1, 2026-12-21

On Jim's decisions for maintenance task 39 (`MODULE-POLICY.md`, "Jim Lunsford's own modules"), The Crier's Board 1.0, by
Jim Lunsford for Phoenix 2:33 LLC, built from Bonumark Stream, is built for the game and certified as the 27 were (its
section above). It is bundled and installed off by default. The counts are 28 PASS, 0 PASS WITH DOCUMENTED LIMITATION,
0 BLOCKED, lifecycle 28 PASS. The 27 are unchanged. Record: `MAINT39-20261221.md`; acceptance is CI on the task's pull
request (all 21 Modern core jobs and Baseline integrity).

## Maintenance task 40: The Crier's Board, part 2, 2026-12-21

The Crier's Board stays 1.0 (nothing is released between tasks 39 and 41). It gains follows with the Following page, the
page of replies to a player's notices, and the limit counted from what was pinned, with two more tables of its own
(`criersboard_follows` and `criersboard_pins`) and one preference (`repliesseen`), and is certified again as it was (its
section above). The counts are unchanged: 28 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED, lifecycle 28 PASS.
Record: `MAINT40-20261221.md`; acceptance is CI on the task's pull request (all 21 Modern core jobs and Baseline
integrity).

## Maintenance task 41: The Crier's Board, part 3, 2026-12-21

The Crier's Board stays 1.0 (nothing is released between tasks 39 and 41). It gains reports, blocks and removal by staff
with its audit, with three more tables of its own (`criersboard_blocks`, `criersboard_reports` and `criersboard_audit`),
one more column (`removed`) and one more hook (`moderatepages`), and is certified again as it was (its section above). The
counts are unchanged: 28 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED, lifecycle 28 PASS. Record:
`MAINT41-20261221.md`; acceptance is CI on the task's pull request (all 21 Modern core jobs and Baseline integrity).

## Maintenance task 87: The Lodge's Book, 2026-12-26

On Jim's decisions for maintenance task 87 (`MODULE-POLICY.md`, "Jim Lunsford's own modules"), The Lodge's Book 1.0, by Jim
Lunsford for Phoenix 2:33 LLC, is built for the game and certified as the 28 were (its section above). It is bundled and on by
default. The counts are 29 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED, lifecycle 29 PASS. The 28 are unchanged; the
gallery's question to the word filter is now `resurrection_filter_changes()` in `lib/censor.php`, which both ask. Record:
`MAINT87-20261226.md`; acceptance is CI on the branch's pull request (all 21 Modern core jobs and Baseline integrity).

## Maintenance task 87b: colors in a name, 2026-12-27

The Lodge's Book, still 1.0 (no release has it), also sells colors in the player's name (`MAINT87B-20261227.md`), with one
setting more, `colorprice`, and two preferences, `colorpaid` and `colorname`. Its certification above and its counts are
unchanged; acceptance is CI on the branch's pull request.

## Maintenance task 67: the gallery's pages, 2026-12-27

Thornquill's Gallery, still 1.1 (no release has it), gets its new pages: `bioactions` takes the place of `biotop`, and its
purchases take what their page showed. No setting, table or preference changes. Its certification above and its counts are
unchanged. Record: `MAINT67-20261227.md`; acceptance is CI on the branch's pull request.

## Maintenance task 69: The Crier's Board, redrawn, 2026-12-27

The Crier's Board stays 1.0 (no release has it). Its players' pages are redrawn: four tabs, each notice with its replies and
its buttons, a press that follows, Take Down asked on a page from the server, a refused box kept with what was typed, and no
menu; a line break typed becomes a space. Its hooks, settings, tables and every rule and number are unchanged, and it is
certified again as it was (its section above). The counts are unchanged: 29 PASS, 0 PASS WITH DOCUMENTED LIMITATION,
0 BLOCKED, lifecycle 29 PASS. Record: `MAINT69-20261227.md`; acceptance is CI on the group's pull request (all 21 Modern
core jobs and Baseline integrity).

## Maintenance task 98: a player's page, 2027-01-01

Thornquill's Gallery is 1.2 (1.1 was in the test build `1.2.0-rc.1` and in no release). It sells titles and portraits and gives its honors; its editing page, its staff page
and its setting `linklevel` are the core's now, and it gives Edit Your Page the portraits a player owns by two new hooks. Its header
and terms are unchanged. It is certified again (its section above). The Crier's Board stays 1.0: its links to a player's page have the page's new
address, and nothing else of it changed. The counts are unchanged: 29 PASS, 0 PASS WITH DOCUMENTED LIMITATION, 0 BLOCKED, lifecycle 29 PASS.
Record: `MAINT98-20270101.md`; acceptance is CI on the branch's pull request.
