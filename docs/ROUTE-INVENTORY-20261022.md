# Route inventory, 2026-10-22

The backbone of the final rescan: every request entry point the shipped code serves, who can reach it, whether it
changes state, and its status. Built at `c00f2d1` and updated by the candidate that adds this file (final rescan task 1);
final rescan task 2 updated the admin rows and `bio.php` (`RESCAN-TASK2-20261022.md`).

Several route families (the mercenary camp, the MOTD, the news delete link) turned up only by accident late in Phase 3.
A sweep for unbound SQL alone would not have found all of them, so this list starts from the routes, not from the SQL.

## How the list is built and kept

- Every top-level `*.php` file (69 since maintenance task 97, including the two internal files), every `op` and `subop` a page compares, chooses, switches on or links to (in any
  shipped file), the `lib/about` and `lib/petition` files a page includes by op, and every `op` and `subop` of the 24
  bundled modules (their run function, their events, and every `runmodule.php?module=` link).
- `tests/tooling/test_route_inventory.py` scans the source the same way and fails unless the tables below list exactly
  those pages, ops, subops and modules: a new page, op or module cannot appear without an entry, and a removed one cannot
  stay listed. It also checks every row's status and the counts.
- Other request parameters (for example `act`, `what`, `type`, `id`) are covered by the row of the op that reads them.
  The exception is a key that opens a separate entry point while `op` is empty: `pvp.php`'s `act=attack` has its own
  row, and the test lists such keys (`ENTRY_KEYS`) and checks their values the same way.

## Statuses

- **CLOSED**: the state change is authenticated and authorized by the server, a POST with CSRF and, where it can be
  repeated, a one-use intent bound to the state it was shown for; checked under lock in one transaction; SQL bound;
  output escaped. The evidence names the authority document and the HTTP test.
- **DISABLED**: refused before the game starts (410 for disabled features; 404 or 403 where noted). Never re-enabled.
  The 410 endpoints themselves were removed on 2026-10-24 (see the last section).
- **READ-ONLY**: changes no game state; its queries that take request input are bound and its output escaped.
- **OPEN**: something is missing, as stated. Every OPEN entry is a line on the `ROADMAP.md` Final rescan list.

"Player" means a signed-in, living or dead character as the page allows; "admin" names the superuser flag the page checks
with `check_su_access()`. Short names in the evidence column: `CRS` is `CORE-ROUTE-SECURITY.md`, `BMC` is
`BUNDLED-MODULE-CERTIFICATION.md`, tests are in `tests/tooling/test_web_application.py` unless named otherwise.

## Counts

| Status | Entries |
|---|---|
| CLOSED | 119 |
| DISABLED | 3 |
| READ-ONLY | 80 |
| OPEN | 0 |
| Total | 202 |

## Top-level pages

| Entry | Who | Changes state | Status | Evidence or gap |
|---|---|---|---|---|
| `about.php` | anyone | no | READ-ONLY | No query takes request input. Maintenance task 72 (`MAINT72-20261227.md`): none of its pages writes a setting's row, as `getsetting()` did for one that was missing; `test_help_and_about_http.py::test_every_setting_at_its_default_with_nothing_stored`. |
| `about.php?op=license\|listmodules\|setup` | anyone | no | READ-ONLY | One file per op (`lib/about/about_<op>.php`); the module list query takes no request input. |
| `account.php` | anyone | no | READ-ONLY | Account mail's page (`PHASE6-TASK13A-20261112.md`). With no op or any op but `forgot`, `open`, `reset`, `resend` and `confirm`, and for every refused token or missing grant, one fixed page, status 400 ("This link has expired or was already used"); every response `Referrer-Policy: no-referrer`, `Cache-Control: no-store`, `X-Robots-Tag: noindex`; no referer record, no kept page; `tests/tooling/test_account_mail_http.py::test_every_unusable_link_gets_the_same_page`. |
| `account.php?op=forgot` | anyone | the requester's `account_mail_log` count; for an eligible account, a recovery token (replacing a live one) and one mail | CLOSED | Task 13b (`PHASE6-TASK13B-20261112.md`). GET: the form (one field, login or email address) while account mail is on, one line while it is off. POST with CSRF (else 403): the same page, status, headers and cookies whatever it matched, held to 1.5 seconds where the server cannot finish a response early; the work after the page: counted for the requester (10 an hour), then the lookup (a login, or an address verified for up to 5 accounts), eligibility (verified, not locked, banned or pending, staff only while `account_mail_staff` is on), the per-account, per-address and global limits, the 5-minute rule; `test_account_recovery_http.py::test_recovery_request_answers_the_same_for_every_account_state`, `MailRecoveryTest`. |
| `account.php?op=open` | anyone with a link from an account mail | the token's open count, a session grant (in a new session id), `account_mail_log` | CLOSED | GET only. The token (query `t`) is taken out of the request before `common.php`; counted for the requester (30 an hour), then the shape, the hash, unused, unexpired, opened fewer than 5 times and the account's authversion unchanged; exchanged for a 15-minute grant holding its hash, and a 303 to `account.php?op=confirm` with no body (`PHASE6-TASK13A-20261112.md`); since task 13b a recovery link too, only while account mail is on, with a 303 to `account.php?op=reset`; opening never uses the token up (`PHASE6-TASK13B-20261112.md`); since task 13c a verify or email change link too, only while account mail is on, with a 303 to `account.php?op=confirm` (`PHASE6-TASK13C-20261113.md`); `test_test_mail_round_trip_turns_account_mail_on`, `test_every_unusable_link_gets_the_same_page`, `test_recovery_link_opens_resets_and_leaves_no_secret`. |
| `account.php?op=confirm` | the session holding the grant | test mail confirmed: `account_mail_proof`, the account's `emailverified`, the token used; since 13c an address verified or changed | CLOSED | GET shows what Confirm does; POST with CSRF acts on the token in one transaction (locked, rechecked: live, the account's address the one mailed, the pending test mail, the serverurl and sender unchanged) and rotates the session. Only the `mailtest` purpose in 13a (`PHASE6-TASK13A-20261112.md`); `test_test_mail_round_trip_turns_account_mail_on`.. Task 13c (`PHASE6-TASK13C-20261113.md`): a verify grant sets `emailverified` to the address and clears the pending sign-up marker, in one transaction on the address and authversion conditions; an email change grant also needs its companion row live and the account still at the old address, rechecks blockdupeemail and changes the address on the same conditions (one row or nothing); then the notice to the old verified address after the page. A visitor signed in as another account gets "Sign out first"; `test_account_verification_http.py::test_signup_verification_and_resend`, `test_email_change_needs_password_and_confirmation`, `MailVerificationTest`, `MailEmailChangeTest`. |
| `account.php?op=resend` | the session holding a resend grant from a correct sign-in of a pending sign-up | `account_mail_log`; a verify token (replacing a live one) and one mail | CLOSED | Task 13c (`PHASE6-TASK13C-20261113.md`). `login.php` grants it (10 minutes, in a new session id) only after the correct password of an account whose address is not yet confirmed while account mail is on. GET: "Confirm your email address first" and the button; without a live grant, the expired page. POST with CSRF: the verify mail within the per-account, per-address and global limits; `test_account_verification_http.py::test_signup_verification_and_resend`, `MailVerificationTest::testPendingSignupCannotSignInWhileAccountMailIsOn`. |
| `account.php?op=reset` | the session holding a recovery grant | the account's password, `authversion` and `loggedin`; every recovery token of the account used | CLOSED | Task 13b (`PHASE6-TASK13B-20261112.md`). GET: with a live grant whose token is still live, the form (two password fields); else the expired page. A visitor signed in as another account gets "Sign out first" and nothing changes. POST with CSRF, in one transaction: the token and the account locked and rechecked (live, unlocked, the address the mail went to, staff only while allowed), the update on the authversion condition, every live recovery token used; then the session rotated, a game log line, the notice mail after the page, and after a staff reset a game mail to every other megauser. The player is not signed in; `test_recovery_link_opens_resets_and_leaves_no_secret`, `test_two_resets_at_once_one_wins`, `test_a_visitor_signed_in_as_another_account_must_sign_out_first`, `test_staff_recovery_sends_notices_and_the_switch_excludes_staff`. |
| `armor.php` | player | no | READ-ONLY | Listing bound (`EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`). |
| `armor.php?op=buy` | player | gold, armor | CLOSED | `EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`; `test_weapon_and_armor_purchase_authority_http`. |
| `armoreditor.php` | admin SU_EDIT_EQUIPMENT | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the dragon kill links are its filter, at the same `level=` addresses; `test_world_admin_http.py::test_the_weapon_and_armor_filters_by_dragon_kills_keep_their_addresses`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/equipment_pages.php`): the choice of a set, a POST that changes nothing, answered by a 303 to the set's `level=` address; `test_world_editors_http.py::test_the_lists_of_masters_weapons_and_armor`. |
| `armoreditor.php?op=add\|edit\|save\|del` | admin SU_EDIT_EQUIPMENT | armor rows | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_weapon_and_armor_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/editor_pages.php`): a save writes only the boxes that hold something else than the locked row, its price with its number; the set can be changed; it ends in a 303 to the list. Refused: 400, the form with what was typed, its token good; 409, the same with a fresh token when the row changed since; the small page for every other. `test_world_editors_http.py::test_a_price_goes_with_the_number_and_a_hosts_own_stays`, `test_world_editors_http.py::test_a_thing_changed_meanwhile_keeps_what_was_typed`. |
| `badnav.php` | player | navigation only | READ-ONLY | Rebuilds the allowed navigation from the stored page; the query takes no request input. Maintenance task 70 (`MAINT70-20261227.md`): Mail's count and the MoTD's dot on it are the moment's; a page with a part that is the player's alone, the answer to a GET, is opened again by its own address (from the session, allowed for that one opening), once; `test_papers_http.py::test_a_page_with_a_part_of_the_players_own_is_opened_again`, `test_papers_http.py::test_the_answer_to_a_post_and_a_refused_address_show_the_copy`. |
| `badword.php` | admin SU_EDIT_COMMENTS | no | READ-ONLY | The word lists; no request input in SQL. Maintenance task 16 (`MAINT16-20261203.md`): titled Nasty words; each list closed, naming its count, and opens without script; the note names the setting by its Settings label and links to it for SU_EDIT_CONFIG; `test_world_admin_http.py::test_rude_words_keeps_its_lists_closed_and_finds_a_word_without_script`. Maintenance task 82 (`MAINT82-20261229.md`, `lib/word_pages.php`): titled Rude Words; whether the filter is on, and the stored words it can't use; an op there is not is a 400 on the small page; `test_words_editors_http.py::test_rude_words_as_it_opens`. |
| `badword.php?op=test` | admin SU_EDIT_COMMENTS | no | READ-ONLY | Shows the censor's result for a posted word; writes nothing; a POST with CSRF since rescan task 2 (`RESCAN-TASK2-20261022.md`). Maintenance task 82 (`MAINT82-20261229.md`): "Try": what a player reads, for a moderator and with the filter off too; `test_words_editors_http.py::test_try_says_what_a_player_reads_and_writes_nothing`. |
| `badword.php?op=find` | admin SU_EDIT_COMMENTS | no | READ-ONLY | Maintenance task 16 (`MAINT16-20261203.md`): Find a word in the lists: shows the words of both lists that hold a posted text (at most 255 characters; the first 120 of it since maintenance task 82), the lists open; writes nothing; a POST with CSRF, as Test is; `test_world_admin_http.py::test_rude_words_keeps_its_lists_closed_and_finds_a_word_without_script`, `test_words_editors_http.py::test_find_looks_in_both_lists`. |
| `badword.php?op=add\|remove\|addgood\|removegood` | admin SU_EDIT_COMMENTS | nastywords | CLOSED | `RESCAN-TASK2-20261022.md`: POST with CSRF and a one-use intent bound to the list as shown; locked, checked and rewritten in one transaction, bound; 1.1.2's stored word format; `test_badword_editor_authority_http`. Maintenance task 82 (`MAINT82-20261229.md`): the intent is one for each list, for "Add" and "Remove", and not bound to the list as shown: one word goes in or out of the list as it is then, under its lock. A done one ends in a 303; a word that can't go in or out is a 400 on the page with what was typed, its token good; the small page for every other refusal. `test_words_editors_http.py::test_add_and_remove_in_every_case`, `test_words_editors_http.py::test_two_staff_members_at_once_and_a_list_changed_meanwhile`, `test_words_editors_http.py::test_a_word_that_is_no_pattern_is_refused_and_a_stored_one_is_named`. |
| `bank.php` | player | no | READ-ONLY | `BANK-AUTHORITY-20261015.md`. |
| `bank.php?op=deposit\|depositfinish\|depositall\|withdraw\|withdrawfinish\|borrow\|transfer\|transfer2\|transfer3` | player | gold, bank, transfers | CLOSED | `BANK-AUTHORITY-20261015.md`; `test_bank_deposit_withdraw_and_borrow_authority_http`, `test_bank_transfer_authority_http`. |
| `battle.php` | none | no | CLOSED | A direct request is refused (404); combat is a caller-owned include (`CRS`, "Direct battle.php include bypass blocked"); `test_forest_specialty_post_authority_and_rollback`. |
| `battle.php?op=fight\|run\|newtarget` | none (through Forest, PvP, training, graveyard, Dragon) | combat | CLOSED | Each caller's own route: `ORDINARY-FOREST-COMBAT-20260927.md`, `PVP-COMBAT-AUTHORITY-20260927.md`, `TRAINING-MASTER-AUTHORITY-20260927.md`, `GRAVEYARD-COMBAT-AUTHORITY-20260927.md`, `DRAGON-AUTHORITY-20260926.md`. |
| `bio.php` | player | the presses on a post and on the page (one's own likes, replies, follows, blocks and reports, the pin, and what one takes down); for a moderator a deleted line; by a door, one address more among the allowed links | CLOSED | A player's page, a paper from everywhere since maintenance task 98 (`MAINT98-20270101.md`; until then a page of the game's with the page it came back to in its address, `ret`, which does nothing now). `char` (an account's number, or its login), `tab`, `page` and `from` (`feed`, `motd`) are read by fixed shapes and bound. A visitor is sent to the login; the page is sent with `no-store` and kept nowhere. Every change is a POST to `bio.php` with CSRF, a reply with a one-use token, taken by the talk's own code (`addcommentary()`, `lib/commentary.php`; `lib/posts.php`) and answered by a redirect to the page. Two presses lead into the game, `clan:N` and `edituser:N` (the latter SU_EDIT_USERS): each asks again whether the page that was left allows the village, the clans or Staff Home and no fight or event is on, allows its one address and goes there by a 303, else 409. `reportpage:N` asks for a reason and stores one open report to a reporter and a page (`account_page_reports`). `test_bio_return_link_stays_on_known_pages_http`, `test_players_page_http.py`, `test_players_page_links.py`, `test_player_pages_http.py`, `test_feed_http.py::test_a_players_page_from_the_feed`, `test_same_post_http.py::test_a_blocked_players_page`. Before: `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`, `RESCAN-TASK2-20261022.md`, `MAINT57-20261225.md`, `MAINT96-20270101.md`, `MAINT97-20270101.md`. |
| `bio.php?op=edit` | player | one's own portrait, banner, motto, words and links (`account_pages`, `accounts.bio`, a module's preferences through `chooseportrait`) | CLOSED | Edit Your Page (`MAINT98-20270101.md`), a paper. One POST with CSRF and a one-use action token, in one transaction with the account locked (`resurrection_player_mutation()`): only what changed is written; a field the page lacks 400, a motto, a link or words the rules refuse 400, and a portrait not owned, a banner not earned, a blocked motto or words, links below their level and a used form 409, each with its reason under its own box, everything typed kept and nothing changed. `test_players_page_http.py`, `test_gallery_pages_http.py`, `test_preferences_http.py`, `ModuleCertificationTest` (PHPUnit). |
| `bios.php` | admin SU_EDIT_COMMENTS | no | READ-ONLY | Leads to Players' Pages, `moderate.php?op=pages`, by a 303, whatever was asked of it, and does nothing else since maintenance task 99 (`MAINT99-20270101.md`): `test_moderation_pages_http.py::test_the_addresses_of_the_two_old_pages_lead_to_the_one`. Until then the bios with `op=block\|unblock`, and since task 98 the mottos and links with `op=mottos\|blockmotto\|unblockmotto\|clearlinks`. Before: `BIO-DONATION-ADMIN-AUTHORITY-20261016.md`, `MAINT15-20261203.md`, `MAINT20-20261204.md`, `MAINT76-20261228.md`, `MAINT98-20270101.md`. |
| `chatfeed.php` | player, for a section the page showed | one's own like, by POST (else the session's time of its last answer) | CLOSED | The chat feed (`MAINT37-20261221.md`): GET `section` and `after`, JSON: the section's newer posts, whether there are more, and since maintenance task 55 the server's time (`MAINT55-20261224.md`). Since maintenance task 96 (`MAINT96-20270101.md`) also `posts` and `open`, the numbers of the posts the page shows and of those shown with every reply, at most 100 each: how each is now, and which this player doesn't see any more; and `all`, one post's every reply. Each is looked for at that section alone, by the one rule. POST `press` (`like:N`, `unlike:N`) with CSRF: whether it is liked and how many like it; 404 for a line the player doesn't see. Not a hit (`RESURRECTION_FEED_HIT`: no last hit, counter or restore page), no `saveuser()`, outside forced navigation; a signed-out or timed-out session gets the redirect every page gives. 405 but GET and POST, 400 for a bad section or after, 403 without the grant of the section's newest page in the last `LOGINTIMEOUT` seconds for the same clan, rank and staff flags, for `__all__` and a blocked section, 429 with Retry-After within 10 seconds of the last answer; the section's query bound; `LiveChatFeedTest`, `test_live_chat_http.py`, `test_same_post_http.py`. Since maintenance task 97 (`MAINT97-20270101.md`) also `told`, what the page was told each post is like: one that is still so is left out. POST `feed`, a tab, with CSRF and the same fields is the feed's question (`lib/feed.php`, `resurrection_feed_answer()`): the same grant, limit and stops, and every line looked for among the public places, by the one rule and the tab; `test_feed_http.py`. |
| `clan.php` | player | clan housekeeping | CLOSED | `CLAN-MEMBERSHIP-AUTHORITY-20261015.md`, `CLAN-TEXT-MODERATION-AUTHORITY-20261015.md`; `test_clan_housekeeping_on_view_http`, `test_clan_detail_rename_and_block_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): a staff member's Save & Block public description on a clan's page (`clan.php?detail=N`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_moderation_blocks_ask_on_a_page_from_the_server`. Maintenance task 21 (`MAINT21-20261204.md`): the clan page's title shows the short name as text, and "Updating clan names" only when a name changed; `test_player_questions_http.py::test_the_clan_page_title_is_its_name_and_says_updating_only_on_a_change`. Maintenance task 68 (`MAINT68-20261227.md`): the title is the clan's name; a player in no clan has "Ask to Join" there (the apply press, below); a form of these pages used last and sent again gets the page its first press gave, with 409; `test_clan_pages_http.py`. Maintenance task 76 (`MAINT76-20261228.md`): the moderator's form there opens with no script; `block` and `unblock` send 1; `test_clan_pages_http.py::test_the_clans_and_one_clan`. |
| `clan.php?op=list\|waiting\|apply\|new\|withdraw\|withdrawconfirm\|membership\|motd` | player | clan membership and text | CLOSED | Same documents; `test_clan_creation_application_and_withdrawal_http`, `test_clan_rank_and_removal_authority_http`, `test_clan_motd_description_and_say_authority_http`. Maintenance task 21 (`MAINT21-20261204.md`): `membership` with `clanaction=remove`: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), naming the member, which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; Promote, Demote and Step down act on the press, as before; `test_player_questions_http.py::test_removing_a_member_from_your_clan_asks_on_a_page_from_the_server`. Maintenance task 68 (`MAINT68-20261227.md`): `apply&to=N` is one press of a page's one token, bound to the player and the clans the page offered (a GET shows the lobby); `withdraw` takes back an application in one press; leaving a clan is asked first (`withdrawconfirm` or a POST without `confirmed=1` only asks), bound to the player and to whether the lead passes on or the clan ends; `motd` keeps what was typed when it refuses (400 for a text over 4,096 characters, 409 when another officer saved meanwhile; nothing written); every one of these sent again gets the page its first press gave, with 409; `test_clan_pages_http.py`. |
| `common.php` | none | no | READ-ONLY | The bootstrap include; a direct request only meets its sign-in and navigation checks. |
| `companions.php` | admin SU_EDIT_MOUNTS | no | READ-ONLY | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; Availability offers only the places the game has, and a stored place it lacks shows as available nowhere and is kept by a save; the active row says to deactivate first; `test_world_admin_http.py::test_no_editor_offers_a_place_the_game_lacks_and_a_stored_one_shows_as_available_nowhere`. Maintenance task 81 (`MAINT81-20261229.md`, `lib/companion_pages.php`): rows by kind, each the way in; `test_mounts_companions_drinks_http.py::test_what_the_lists_say`. |
| `companions.php?op=add\|edit\|save\|del\|take\|activate\|deactivate&subop=module` | admin SU_EDIT_MOUNTS | companion rows, players' companions, module preferences | CLOSED | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`; `test_mount_and_companion_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 81 (`MAINT81-20261229.md`, `lib/companion_pages.php`, `lib/editor_pages.php`): a save writes only the boxes that hold something else than the locked row, and with them the modules' settings that were changed, all in one transaction under the locks of the actor, the modules, the row and its settings, or nothing; it ends in a 303 to the list, as every press does. Refused: 400, the form with what was typed, its token good; 409, the same with a fresh token when the row or a setting changed since; the small page for every other. `open=` names the module whose line stands open. `subop=module`, the settings' old address: a GET leads to that line (303); a POST is refused, 409, and writes nothing. `test_mounts_companions_drinks_http.py::test_a_companions_box_writes_its_own_column_and_of_its_abilities_its_own`, `test_mounts_companions_drinks_http.py::test_take_it_along_says_who_comes`, `test_mounts_companions_drinks_http.py::test_who_may_open_and_press_what`. |
| `configuration.php` | admin SU_EDIT_CONFIG | no | READ-ONLY | Typed editor (`CRS`, configuration row). Maintenance task 78 (`MAINT78-20261228.md`): Settings, its ten groups' pages (`group=`, with `set=` for one setting's place) and what a find found (`find=`); `test_game_settings_http.py`. |
| `configuration.php?op=find` | admin SU_EDIT_CONFIG | no | READ-ONLY | Maintenance task 78 (`MAINT78-20261228.md`): the find's POST, with CSRF: it writes nothing and answers with a 303 to `configuration.php?find=`, which has the words; `test_game_settings_http.py::test_the_find`. |
| `configuration.php?op=accountmail` | admin SU_EDIT_CONFIG | no | READ-ONLY | Account mail's status: the switch and whether it is in effect, the transport, serverurl and the sender with whether each is usable, the administrator's own address, the last and the confirmed test mail, the last 24 hours' counts and the hourly limit; the conditions that are not met (`PHASE6-TASK13A-20261112.md`); `test_test_mail_round_trip_turns_account_mail_on`. |
| `configuration.php?op=accountmail_test\|accountmail_on\|accountmail_off` | admin SU_EDIT_CONFIG | a test mail to the signed-in administrator's own address (a token, `account_mail_pending`, `account_mail_log`), the `account_mail` switch | CLOSED | POST with CSRF and a one-use action token bound to the account and the switch's state; the test mail at most 5 an hour; on only while every condition holds, off always; each change in the game log (`PHASE6-TASK13A-20261112.md`); `test_test_mail_round_trip_turns_account_mail_on`, `test_forged_host_never_reaches_a_mail`. |
| `configuration.php?op=accountmail_staff_on\|accountmail_staff_off` | admin SU_EDIT_CONFIG | the `account_mail_staff` setting | CLOSED | Task 13b, decision 3 (`PHASE6-TASK13B-20261112.md`). POST with CSRF and a one-use action token bound to the account, the switch and the staff switch's state; whether staff accounts may recover their password by mail; each change in the game log; `test_staff_recovery_sends_notices_and_the_switch_excludes_staff`. |
| `configuration.php?op=confirm` | admin SU_EDIT_CONFIG | settings | CLOSED | Maintenance task 11 (`MAINT11-20261202.md`): the answer to Game Settings' confirmation page, shown when a save changes a setting marked Asks first. POST with CSRF and a one-use action token (`settings-core-confirm`) bound to the form the save was made from and exactly the changes the page carries; Cancel saves nothing and shows the form with those values, Confirm saves them and logs each change as a save does; a changed or replayed confirmation is refused with 409 and changes nothing; `test_game_settings_http.py::test_each_dangerous_setting_asks_first`. Since maintenance task 12 (`MAINT12-20261202.md`) the form is what it showed, kept in the session, and the page carries only the save's changes, so Confirm saves nothing else; `test_game_settings_http.py::test_the_question_lists_and_saves_only_the_changes`. Maintenance task 78 (`MAINT78-20261228.md`): one form a group (`&group=`); the token (`settings-<group>-confirm`) is bound to that group's form and exactly the changes; `test_game_settings_http.py::test_each_dangerous_setting_asks_first`, `test_game_settings_http.py::test_a_pair_broken_while_the_question_stood`. |
| `configuration.php?op=save\|modulesettings` | admin SU_EDIT_CONFIG | settings | CLOSED | `CRS`; `test_shared_typed_settings_http`. Since maintenance task 11 a save of Game Settings that changes a setting marked Asks first saves nothing and answers with the confirmation page (`op=confirm`); `test_game_settings_http.py::test_an_ordinary_change_saves_and_logs`, `test_game_settings_http.py::test_each_dangerous_setting_asks_first`. Since maintenance task 12 (`MAINT12-20261202.md`) a save of Game Settings stores and logs only the settings changed from what the form showed, which the session keeps with the form's one-use action token, and one the game cannot take is refused on the form with 400 and changes nothing; `test_game_settings_http.py::test_a_save_stores_and_logs_only_what_changed`. Maintenance task 78 (`MAINT78-20261228.md`): a save of Settings is one group's (`&group=`), its token (`settings-<group>`) bound to what that group's form showed, and answers with a 303; another group's key is refused whole with 400; every kind of value is refused on the form; `test_game_settings_http.py::test_a_group_takes_its_own_settings_and_no_other`, `test_game_settings_http.py::test_every_kind_of_refusal_beside_its_box`, `test_game_settings_http.py::test_two_groups_in_two_tabs_both_save`. Maintenance task 78b (`MAINT78B-20261228.md`): a module's settings (`lib/module_settings_page.php`) are saved the same way, their token (`settings-module-<name>`) bound to what that form showed: only what was changed is stored, logged and told; refused on the form with 400; a module turned off opens for `SU_MANAGE_MODULES` alone (403); the list of Modules the page was opened from (`cat`, `show`, `sortby`, `order`, `sorting`) rides along; `test_modules_and_mail_http.py::test_a_save_stores_only_what_was_changed_whatever_else_changed_meanwhile`, `test_modules_and_mail_http.py::test_every_refusal_is_said_beside_its_box`. |
| `configuration.php?op=webcron` | admin SU_EDIT_CONFIG | no | READ-ONLY | Web maintenance's status: whether it is on, when the address was made and last used, and the last maintenance result; never the address (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`); `test_webcron_rotation_stops_the_old_address`. |
| `configuration.php?op=webcron_on\|webcron_off\|webcron_new` | admin SU_EDIT_CONFIG | web maintenance settings (a new secret's hash, or none) | CLOSED | POST with CSRF; the new address is shown once, on the page that made it; a new address or off stops the old one at once; each change in the game log (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`); `test_webcron_rotation_stops_the_old_address`. Maintenance task 20 (`MAINT20-20261204.md`): `webcron_new` and `webcron_off`: the first press (the same POST, its CSRF checked) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), with a fresh CSRF token; only its answer (`confirmed=1`, any other value 400) acts; `webcron_on` asks nothing; `test_staff_questions_http.py::test_web_maintenance_new_address_and_turn_off_ask`. Maintenance task 78b (`MAINT78B-20261228.md`, `lib/webcron_page.php`): each press and each answer carries a one-use token bound to whether it is on and when its address was made; the page with the address read again, and turning on what is on, answer 409 and make no other; `webcron_off` ends in a 303; `test_modules_and_mail_http.py::test_the_address_is_shown_once_and_is_nowhere_else`. |
| `create.php` | anonymous | no | READ-ONLY | The account form. |
| `create.php?op=create` | anonymous | account; `account_mail_log` | CLOSED | POST + CSRF, bound (`MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`); `test_create_login_rotate_render_logout`. Since task 13c, while `requirevalidemail` is effectively on (only while account mail is on): the address is required and valid, sign-ups are counted per requester (5 an hour), the account is made pending and the verify mail goes after the page; `test_account_verification_http.py::test_signup_verification_and_resend`. Maintenance task 84 (`MAINT84-20261224.md`): the sign-up limit, which holds in every mode, is asked first, once the form is in order, and every sign-up from there leaves one row; `test_sign_up_http.py`. |
| `create.php?op=val` | anonymous | no | DISABLED | 410: 1.1.2's email validation link stays disabled (since task 13c addresses are confirmed through `account.php`). `op=forgot` (legacy recovery) is removed since 2026-10-24 and is refused as an unknown op (400); `test_create_login_rotate_render_logout`. |
| `creatures.php` | admin SU_EDIT_CREATURES | no | READ-ONLY | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the levels are its filter, each with its count, at the same `level=` addresses; `test_world_admin_http.py::test_the_creature_level_filter_counts_and_filters_and_keeps_its_addresses`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/creature_pages.php`): `level=` (`all` for every one), `q=` and `page=`, fifty to a page; what is looked for is bound, its `%` and `_` escaped; `test_world_editors_http.py::test_every_level_and_every_creature`, `test_world_editors_http.py::test_what_is_typed_is_found_where_it_was_and_stands_for_itself`. |
| `creatures.php?op=search\|add\|edit\|save\|del&subop=module` | admin SU_EDIT_CREATURES | creature rows, module preferences | CLOSED | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`; `test_creature_and_master_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/editor_pages.php`): `op=search` changes nothing and answers a POST with a 303 to the list's address; `op=add&from=` fills a new one in from another; a save writes only the boxes that hold something else than the locked row, the five numbers with the level; the way of fighting is one of two, from staff with `SU_MEGAUSER` or `SU_RAW_SQL` alone, and none but the usual one in the graveyard; it ends in a 303. Refused as the two equipment editors; the module preferences are as before. `test_world_editors_http.py::test_every_shipped_thing_opens_and_an_unchanged_save_writes_nothing`, `test_world_editors_http.py::test_no_creature_with_a_way_of_its_own_gets_to_the_graveyard`, `test_world_editors_http.py::test_who_may_open_and_press_what`. |
| `cron.php` | CLI only | maintenance | DISABLED | A web request gets 404 (`COMPLETION-REPORTING-20261017.md`); `test_disabled_endpoints.py::test_web_cron_rejected_on_repeated_requests`. |
| `donators.php` | admin SU_EDIT_DONATIONS | no | READ-ONLY | `BIO-DONATION-ADMIN-AUTHORITY-20261016.md`. Maintenance task 77 (`MAINT77-20261228.md`): the form with who has points under it; `test_petitions_and_bans_http.py`. |
| `donators.php?op=add1\|add2` | admin SU_EDIT_DONATIONS | donation points | CLOSED | `BIO-DONATION-ADMIN-AUTHORITY-20261016.md`; `test_donation_admin_authority_http`. Maintenance task 77 (`MAINT77-20261228.md`): `add1` shows who the name fits on a POST only and refuses with the form again, 400; a GET of it, as an account's and a petition's page link it, fills in the name and refuses nothing; `add2` answers with a 303 to the page; `test_petitions_and_bans_http.py`. |
| `dragon.php` | player | combat, rewards | CLOSED | `DRAGON-AUTHORITY-20260926.md`; `test_dragon_transitions_rewards_and_rollback`. |
| `dragon.php?op=begin` | player | combat | CLOSED | `DRAGON-AUTHORITY-20260926.md`; `test_dragon_transitions_rewards_and_rollback`. Maintenance task 63 (`MAINT63-20261226.md`): the cave's "Enter the Cave" posts here with CSRF and a one-use intent bound to the player as the forest's page saves them; a GET shows the cave's inside; `test_dragon_pages_http.py::test_the_cave_entered_fled_and_reloaded`, `test_dragon_pages_http.py::test_two_presses_at_once_act_once`. |
| `dragon.php?op=prologue1` | player | Dragon kill outcome | CLOSED | `DRAGON-AUTHORITY-20260926.md`; `test_dragon_transitions_rewards_and_rollback`. |
| `feed.php` | player | a post; the presses of a post; what a moderator deletes | CLOSED | Everyone, and the address every form of the feed goes to, whichever tab it was on; as the row below, `test_feed_http.py`. |
| `feed.php?op=following\|replies\|yours\|blocked` | player | a post; the presses of a post (one's own likes, replies, follows, blocks, reports, and what one takes down); for a moderator a deleted line; on Replies' first page the last reply seen (`account_feed`) | CLOSED | The feed (`MAINT97-20270101.md`), a paper: a visitor gets 403 and the way to the login. With no op or one it has not, Everyone. Every change is a POST to `feed.php` with CSRF, a post and a reply with a one-use token, taken by the talk's own code (`addcommentary()`, `lib/commentary.php`; `lib/posts.php`) and answered by a redirect whose address names no post and no player; a line of a closed place is refused as one that isn't there; a post goes only to a public place (409 else), by the living. Every list and count goes by the one rule and the public places; `page` and `players` bound. `test_feed_http.py`. |
| `forest.php` | player | events | CLOSED | `ORDINARY-FOREST-COMBAT-20260927.md`; `test_ordinary_forest_search_escape_and_event_handoff`. Maintenance task 53 (`MAINT53-20261224.md`): the page has the searches themselves, each its POST with CSRF and a one-use intent bound to the player as the page saves them, for a player who can search and for no other; a GET that finds a new day due, with no fight stored and no event open, begins it first (`resurrection_checkday_on_rollover()`: a redirect to the page that asks); `test_forest_page_http.py::test_who_gets_no_search`, `test_forest_page_http.py::test_the_forests_page_begins_the_day_that_is_due`, `test_forest_page_http.py::test_a_page_whose_hooks_change_the_player_still_has_searches_that_work`. Maintenance task 64 (`MAINT64-20261226.md`): a search that meets an event leads to it, gold and a gem are paid by the search, a GET draws a waiting event and pays nothing, and its choices share one intent; `test_event_pages_http.py`. |
| `forest.php?op=search\|fight\|run\|newtarget\|dragon\|specialty` | player | combat | CLOSED | `ORDINARY-FOREST-COMBAT-20260927.md`, `SERIALIZED-SCHEMAS-PART4-20261022.md`; `test_ordinary_forest_http_authority_and_context`, `test_forest_specialty_post_authority_and_rollback`. Maintenance task 52 (`MAINT52-20261223.md`): `newtarget` is a POST with CSRF, its own one-use intent bound to the stored fight and one field, the foe's place; under the lock the context is compared again and the place must name a foe that stands and may be a target; only that flag is written, with no round, roll or turn; a GET shows the fight, as before; `test_fight_page_http.py::test_a_target_turns_you_and_does_nothing_else`, `test_fight_page_http.py::test_a_target_that_is_not_one_is_refused`, `test_fight_page_http.py::test_two_tabs_that_choose`. Maintenance task 53 (`MAINT53-20261224.md`): a GET of `op=search`, with any of its types, and of `op=dragon` shows the forest's page with every search the player has, and spends and changes nothing (before: a page with that one form); a stored fight, a new day that is due and no forest fights left answer as before; a search or the Dragon's button posted after the game day rolled over is a 409 before its intent is used, whose one way on begins the day; `test_forest_page_http.py::test_the_old_addresses_show_the_forests_page`, `test_forest_page_http.py::test_each_search_from_the_forests_page_is_one_press`, `test_forest_page_http.py::test_a_button_from_the_day_before`. |
| `gamelog.php` | admin SU_EDIT_CONFIG | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: `cat` and `start` checked and bound; the category links encoded and escaped; `test_gamelog_and_referers_authority_http`. Maintenance task 17 (`MAINT17-20261203.md`): the categories are a filter on the page, with a find (`q`) and a date range (`from`, `to`), all GET and checked (400 otherwise), bound, paged; outside forced navigation as `untranslated.php` is, so any address of it can be linked or bookmarked; `test_records_admin_http.py`. Maintenance task 89 (`MAINT89-20261230.md`): with a fight or an event open, a 303 to `badnav.php`, once the flag is checked; `test_staff_records_http.py::test_the_two_pages_that_open_from_anywhere_wait_for_a_fight_and_an_event`. |
| `gardens.php` | player | commentary | CLOSED | Commentary through the shared helper (`MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`); `SecurityIntegrationTest::testCommentaryAuthorizationAndRawStorage`. No bundled gardens event. |
| `graveyard.php` | player (dead) | no | READ-ONLY | `GRAVEYARD-COMBAT-AUTHORITY-20260927.md`. With a pending event (no bundled module has a Graveyard event) or a developer's `eventhandler`, the page renders the header and the Drinks reset below. |
| `graveyard.php?op=search\|fight\|run` | player (dead) | torment combat | CLOSED | `GRAVEYARD-COMBAT-AUTHORITY-20260927.md`; `test_graveyard_search_round_authority_and_replay`, `test_graveyard_victory_defeat_and_late_rollback`. |
| `graveyard.php?op=enter` | player (dead) | drunkenness reset on view (1.1.2, kept) | READ-ONLY | The mausoleum; no query takes request input. The page header runs the bundled Drinks `header-graveyard` hook, which sets `drunkeness` to 0 as 1.1.2 did on every Graveyard page: one bound write of a fixed value, kept as 1.1.2 behavior (`PHASE3-MERGE-GATE-20261023.md`, merge gate findings). Reached only through an issued link; a living player is sent to `badnav.php` first. |
| `graveyard.php?op=question` | player (dead) | drunkenness reset on view | READ-ONLY | Since maintenance task 62 the same page as `op=enter`, with its header hook (until then Ramius's question, without it). No query takes request input. |
| `graveyard.php?op=haunt\|haunt2\|haunt3` | player (dead) | favor, haunt; drunkenness reset on view (1.1.2, kept) | CLOSED | `HAUNT-AUTHORITY-20261016.md`; `test_graveyard_haunt_authority_http`. The view's Drinks reset is kept 1.1.2 behavior, as on `op=enter`. Every haunt is one POST from a form bound to its target; with less than 25 favor the addresses show the mausoleum (maintenance task 62). |
| `graveyard.php?op=restore` | player (dead) | favor, soul; drunkenness reset on view (1.1.2, kept) | CLOSED | `RESTORE-PREFS-AUTHORITY-20261016.md`; `test_graveyard_restore_authority_http`. The view's Drinks reset is kept 1.1.2 behavior, as on `op=enter`. |
| `graveyard.php?op=resurrection` | player (dead) | drunkenness reset on view | CLOSED | A GET shows the mausoleum, whose form POSTs to `newday.php?resurrection=true` (maintenance task 62). `RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md`; `test_ramius_strict_transport_replay_and_multiple_forms`. |
| `gypsy.php` | player | no | READ-ONLY | The price; closes a paid seance (this task). |
| `gypsy.php?op=pay` | player | gold | CLOSED | This task: GET asks (since maintenance task 66, the tent with its button); POST + CSRF + intent bound to the price and purse; server price; locked transaction (`CRS`, 2026-10-22 paid services); `test_gypsy_seance_authority_http`. |
| `gypsy.php?op=talk` | player who paid, or SU_EDIT_COMMENTS | commentary | CLOSED | This task: open only after a paid seance in this session, until the player snaps out of it, or to comment moderators; `test_gypsy_seance_authority_http`. |
| `healer.php` | player | hit points clamp | CLOSED | This task. As in 1.1.2, hit points above the maximum are set back to it for free (no request input). The return target is `''` or `village.php`; `test_healer_potion_and_companion_authority_http`. Maintenance task 54 (`MAINT54-20261224.md`): the page has the potions and the companions' healing themselves, each its POST with CSRF and a one-use intent bound to the player as the page saves them; a GET sells nothing, and begins a new day that is due first; `test_healer_page_http.py::test_the_healers_page`, `test_healer_page_http.py::test_with_nothing_to_heal`, `test_healer_page_http.py::test_a_new_day_that_is_due_begins_first`. |
| `healer.php?op=buy\|companion` | player | gold, hit points, companion | CLOSED | This task: GET asks; POST + CSRF + intent; potion size from a fixed list; server price (the URL's `compcost` is ignored); locked transaction; `test_healer_potion_and_companion_authority_http`. Maintenance task 54 (`MAINT54-20261224.md`): a GET is the healer's page and sells nothing; a size, a return target or a companion it refused is refused still, with the same status. A potion's intent is bound to what it was and to the two figures its button says, a companion's has a scope of its own by its key, and a form sent again after it was used gets the page its first press gave, with the same 409, and is charged once; `test_healer_page_http.py::test_the_old_addresses_sell_nothing`, `test_healer_page_http.py::test_a_form_sent_twice_is_charged_once`, `test_healer_page_http.py::test_an_old_pages_form_after_the_player_changed`. |
| `hof.php` | player | no | READ-ONLY | This task: `op`, `subop` and `page` checked; the page LIMIT bound; `test_list_hall_of_fame_and_news_bound_requests_http`. |
| `hof.php?op=kills\|money\|gems\|charm\|tough\|resurrects\|days&subop=most\|least` | player | no | READ-ONLY | Same; the order and comparison come from the fixed `subop`. |
| `home.php` | anonymous | no | READ-ONLY | The online count is cached from server values. Until Phase 5 task 15 a skin choice (POST + CSRF) set the visitor's own `template` cookie; the chooser is removed and a posted `template` field is ignored (`PHASE5-TASK15-REMOVE-SKINS-20261105.md`). |
| `home.php?op=timeout` | anonymous | no | READ-ONLY | The timeout notice. |
| `index.php` | anyone | no | READ-ONLY | Home itself, at the game's folder and at `index.php`: it runs `home.php` (maintenance task 88, `MAINT88-20261228.md`; `test_public_pages_http.py::test_the_front_is_home_with_its_hooks_and_what_it_saves`). For any other address a server hands to it, it redirects to `home.php` with the same query. Since maintenance task 89 that is the game's own folder's `home.php`, whatever path stands after `index.php` (`MAINT89-20261230.md`); `test_public_pages_http.py::test_any_other_address_a_server_hands_to_index_php_gets_the_redirect`. |
| `index.php?op=timeout` | anyone | no | READ-ONLY | Same: the timeout notice. |
| `inn.php` | player | commentary, events | CLOSED | `INN-ECONOMY-AUTHORITY-20261015.md`; commentary through the shared helper; `test_inn_room_and_dragon_flee_authority_http`. |
| `inn.php?op=bartender` | player | gold, gems, specialty | CLOSED | `INN-ECONOMY-AUTHORITY-20261015.md`; `test_inn_bartender_bribe_and_specialty_authority_http`. |
| `inn.php?op=room\|fleedragon` | player | gold, logout, Dragon flee | CLOSED | `INN-ECONOMY-AUTHORITY-20261015.md`; `test_inn_room_and_dragon_flee_authority_http`. Since maintenance task 87 a night paid for at the lodge is a third way to pay (`pay=3`, only while The Lodge's Book is on): `test_lodge_shop_http.py`. |
| `inn.php?op=converse\|strolldown` | player | commentary | CLOSED | Commentary through the shared helper; Seth's song hooks here (`runmodule.php?module=sethsong` row). |
| `installer.php` | none | no | DISABLED | 403: installation is a CLI action (`MODERN-INSTALLATION.md`); the web installer test checks it. |
| `list.php` | anyone | no | READ-ONLY | This task: `op` and `page` checked, paging bound; `test_list_hall_of_fame_and_news_bound_requests_http`. |
| `list.php?op=search\|clan` | anyone / player | no | READ-ONLY | This task: the search is bound (1.1.2 pasted it with `addslashes()`), split by character so the pattern stays UTF-8, at most 255 bytes; the clan list bound. |
| `lodge.php` | player | commentary | CLOSED | Core spends no points: the `lodge` hook has no bundled consumer. Commentary through the shared helper, for members only. Since maintenance task 87 the page shows The Lodge's Book's shelf, whose purchases are that module's own page (`runmodule.php?module=lodgebook` rows). |
| `lodge.php?op=points` | player | no | READ-ONLY | The points (since maintenance task 66, the two lists, or the door for a player with none); no query. |
| `login.php` | anonymous | session | CLOSED | POST + CSRF, rotation (`MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`); `test_create_login_rotate_render_logout`. Since task 13c a pending sign-up is refused after its correct password while account mail is on (303 to `account.php?op=resend`), and signs in while it is off; `test_account_verification_http.py`. Since maintenance task 79 a character with any stored part that can't be read is not signed in: 409, and a page that names the part; `test_game_down_http.py`. |
| `login.php?op=logout` | player | session | CLOSED | Same. |
| `mail.php` | player | no | READ-ONLY | The inbox (`MAIL-AUTHORITY-20261004.md`). |
| `mail.php?op=address\|write\|send\|read\|pick\|del\|unread\|process` | player | mail | CLOSED | `MAIL-AUTHORITY-20261004.md`; `test_player_mail_send_transport_search_and_bounds`, `test_player_mail_reply_ownership_staleness_and_rendering`. This task binds the read page's previous/next lookups. Maintenance task 70 (`MAINT70-20261227.md`): `pick` only lists the player's own letters, 100 to a page; `del` asks on a page from the server and acts on the answer (`confirmed=1`, any other value 400); `write` also takes a Game Master's other name (`from`) by GET, checked as by POST; `test_papers_http.py::test_deleting_asks`, `test_papers_http.py::test_picking_letters_to_delete`, `test_papers_http.py::test_a_game_masters_other_name_goes_along_and_never_becomes_their_own`. |
| `masters.php` | admin SU_EDIT_CREATURES | no | READ-ONLY | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the speech help names each pronoun code by what `lib/substitute.php` gives; `test_world_admin_http.py::test_the_pronoun_help_names_each_code_by_what_substitute_gives`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/master_pages.php`): rows, and the levels without a master named; the help is on a master's page, on a line that opens. |
| `masters.php?op=edit\|save\|del` | admin SU_EDIT_CREATURES | master rows | CLOSED | `CONTENT-EDITORS-PART2-AUTHORITY-20261016.md`; `test_creature_and_master_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/editor_pages.php`): a save writes only the boxes that hold something else than the locked row, the three numbers with the level, 1 to 14; it ends in a 303. Refused as the other three editors. `test_world_editors_http.py::test_a_masters_numbers_go_with_the_level_alone`. |
| `mercenarycamp.php` | player | no | READ-ONLY | This task: the listing query is bound (1.1.2 pasted the location and dragon kills); `test_mercenary_camp_hire_and_heal_authority_http`. |
| `mercenarycamp.php?op=buy\|heal` | player | gold, gems, companions | CLOSED | This task: a GET changes nothing (since maintenance task 58 it shows the camp; until then it asked on a page of its own); POST + CSRF + intent bound to the offer, the price and the player; the offer and price re-checked under lock; healing priced by the server (the URL's `cost` is never read); `test_mercenary_camp_hire_and_heal_authority_http`. |
| `moderate.php` | admin SU_EDIT_COMMENTS | no | READ-ONLY | Reported, the first of Moderation's four tabs (`MAINT99-20270101.md`): the lines and the players' pages with an open report, 25 to a page (`page`, a whole number from 1, else 400), of the places this staff member may moderate (`resurrection_comment_theirs()`). `area` or `comscroll` in the address, and a POST with `area`, which were the page's until maintenance task 99, lead to Everything Said by a 303, after the same checks. `test_staffs_side_http.py`, `test_moderation_pages_http.py`. |
| `moderate.php?op=said` | admin SU_EDIT_COMMENTS | what the staff member says, in the place chosen for it | CLOSED | Everything Said, which was `moderate.php` until maintenance task 99: one list in the order it was said, 25 a page, and under it the box of "Say Something as Staff" (`comment=1`, a POST with CSRF, in `addcommentary()` as on every page with a talk); a place is chosen by a POST, answered with a 303 to its address; the page shows only the places it offers this staff member, any other 403 on the small page, by the choice or by the address; a clan hall is named by its clan; the clan halls' and the petitions' lines are left out of every place's list; `test_moderation_pages_http.py`, `test_staff_questions_http.py::test_moderation_names_each_clan_hall_by_its_clan`, `test_player_questions_http.py::test_the_moderation_overview_lists_a_full_page_and_says_where_clan_comments_are`. Before: `MAINT15-20261203.md`, `MAINT16-20261203.md`, `MAINT20-20261204.md`, `MAINT21-20261204.md`, `MAINT76-20261228.md`. |
| `moderate.php?op=pages` | admin SU_EDIT_COMMENTS | no | READ-ONLY | Players' Pages (`MAINT99-20270101.md`): what players put on their own page, a row a player, at most 100, and whom staff stopped from writing there; `test_moderation_pages_http.py`, `test_staffs_side_http.py`. |
| `moderate.php?op=audit` | admin SU_AUDIT_MODERATION | no | READ-ONLY | The Record, for its own flag alone since maintenance task 89 (`MAINT89-20261230.md`): lines and parts of pages since task 99, at most 75; `moderator`, a whole number, and the choice "Show", a POST whose value has to be one of the page's own, else 400; `test_moderation_pages_http.py::test_the_record_shows_who_took_what_down_and_when`, `test_moderation_pages_http.py::test_the_record_for_its_own_flag_alone`. |
| `moderate.php?op=takedown\|keep\|write` | admin SU_EDIT_COMMENTS (a ban: SU_EDIT_USERS too) | comments, a player's motto, words and links, reports, bans, the record, the player's mail, the debug log | CLOSED | `MAINT99-20270101.md`. Each a POST with CSRF that names one thing (`what`: `line:N`, `page:N`, `motto:N`, `words:N`; else 400), in one transaction with the accounts locked before the lines, answered with a 303 to the tab it was pressed on, which says in one line what was done. `takedown` needs a reason of 1 to 255 letters, of a page at least one part ticked and the page as it was shown (`seen`): else 400 with what is wrong under its box and everything kept. A line's place has to be this staff member's (`resurrection_comment_theirs()`), else 403; a second press of a thing that is gone, closed or as it was changes nothing and says so. `write` lets a player write a motto or words again. `test_staffs_side_http.py`, `test_moderation_pages_http.py`, `StaffsSideTest` (PHPUnit). |
| `moderate.php?op=commentdelete\|audit&subop=undelete` | admin SU_EDIT_COMMENTS (a ban: SU_EDIT_USERS too) / SU_AUDIT_MODERATION | comments, a player's motto, words and links, bans, reports, the record, the player's mail, the debug log | CLOSED | POSTs with CSRF. `commentdelete`, "Take Down" and "Take Down and Ban" of what is ticked in Everything Said, carries `area` and `comscroll`, asks for the place each line was said in and since maintenance task 99 (`MAINT99-20270101.md`) for a reason always, 400 with the ticks kept without one; `undelete` puts back one thing (`what`: `line:N`, `page:N`). Each answers with a 303 to the page it was pressed on, which says in one line what was done; `test_moderation_pages_http.py`, `test_moderation_pages_http.py::test_taking_a_line_down_asks_for_the_place_it_was_said_in`, `test_comment_ban_respects_longer_existing_ban_http`. Before: `SERIALIZED-SCHEMAS-PART5-20261022.md` (E), `MAINT15-20261203.md`, `MAINT16-20261203.md`, `MAINT20-20261204.md`, `MAINT76-20261228.md`, `MAINT89-20261230.md`. |
| `modules.php` | admin SU_MANAGE_MODULES | no | READ-ONLY | `MODULE-MANAGER-AUTHORITY-20261017.md`. Maintenance task 17 (`MAINT17-20261203.md`): opens on the installed modules; a category (`cat`) and the modules not installed (`show=uninstalled`) are a filter on the page; `test_records_admin_http.py`. Maintenance task 78b (`MAINT78B-20261228.md`, `lib/module_pages.php`): the choice "Show", a POST with CSRF whose field `list` is one of the addresses the page offers, answered by a 303 to it; `test_modules_and_mail_http.py::test_show_offers_each_list_at_the_address_it_had`. |
| `modules.php?op=activate\|deactivate\|install\|reinstall\|uninstall` | admin SU_MANAGE_MODULES | module lifecycle | CLOSED | `MODULE-MANAGER-AUTHORITY-20261017.md`: each single-module op: GET shows only the question and the POST carries CSRF and a one-use intent bound to the module's state. Maintenance task 17 (`MAINT17-20261203.md`): the question says what uninstalling deletes, with counts, and what the module's own uninstall step does; `test_module_manager_authority_http`, `test_records_admin_http.py`. Maintenance task 78b (`MAINT78B-20261228.md`): a press ends in a 303 to the list it came from, whose `cat`, `show`, `sortby`, `order` and `sorting` ride along; `test_modules_and_mail_http.py::test_each_press_says_what_it_did_and_goes_back_to_the_list_it_came_from`. |
| `modules.php?op=mass` | admin SU_MANAGE_MODULES | module lifecycle | CLOSED | `MODULE-MANAGER-AUTHORITY-20261017.md`; `test_module_manager_authority_http`. Maintenance task 78b: the same ways back, and the modules not installed at `show=uninstalled` (an address with no list is theirs, as before); `test_modules_and_mail_http.py::test_several_at_once`. |
| `motd.php` | anyone | no | READ-ONLY | `SERIALIZED-SCHEMAS-PART5-20261022.md` (C). Maintenance task 16 (`MAINT16-20261203.md`): titled "Message of the day" ("Message of the Day" since maintenance task 71, `MAINT71-20261227.md`); Add a message and Add a poll are named buttons at the same addresses; `test_world_admin_http.py::test_the_message_of_the_day_has_a_plain_title_and_named_buttons`.. Maintenance task 82b (`MAINT82B-20261230.md`): an op there is not is the small page (400; an empty page until then); `test_messages_bounties_http.py::test_an_op_there_is_not_and_who_gets_the_staffs_pages`. |
| `motd.php?op=vote\|add\|addpoll\|del` | player / admin SU_POST_MOTD | votes, MOTD | CLOSED | `SERIALIZED-SCHEMAS-PART5-20261022.md` (C); `test_motd_route_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Del, on its own page: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_message_of_the_day_and_news_deletes_ask`.. Maintenance task 82b (`MAINT82B-20261230.md`, `lib/motd_pages.php`): `add`, `addpoll` and `del` are the shared editor's (`lib/editor_pages.php`) on a paper: every refusal keeps what was typed, a save writes what differs, a used form 409, and a deleted poll's votes go with it in one transaction; `test_messages_bounties_http.py::test_a_messages_refusals_keep_what_was_typed`, `test_messages_bounties_http.py::test_a_polls_votes_go_with_it_and_others_stay`. |
| `mounts.php` | admin SU_EDIT_MOUNTS | no | READ-ONLY | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list naming each mount's first five owners (a link to the account for SU_EDIT_USERS), then how many more; `op=xml` still answers; the active row says to deactivate first; `test_world_admin_http.py::test_the_mount_list_names_its_owners_and_says_how_to_delete_one`. Maintenance task 81 (`MAINT81-20261229.md`, `lib/mount_pages.php`): rows by kind, each the way in, the owners under "More"; `test_mounts_companions_drinks_http.py::test_what_the_lists_say`. |
| `mounts.php?op=add\|edit\|save\|del\|give\|activate\|deactivate\|xml&subop=module` | admin SU_EDIT_MOUNTS | mount rows, owners, module preferences | CLOSED | `CONTENT-EDITORS-PART3-AUTHORITY-20261017.md`; `test_mount_and_companion_editor_authority_http`, `test_mount_owner_lookup_and_bio_page_http`, `test_shared_mount_preferences_http`. Maintenance task 16 (`MAINT16-20261203.md`): the form is grouped under headings; "Player is invulnerable" is a Yes or No choice posting the stored values, so an unchanged save stores the same; Availability as the companions'; `test_world_admin_http.py::test_yes_or_no_fields_are_choices_and_an_unchanged_save_stores_the_same`. Maintenance task 81 (`MAINT81-20261229.md`, `lib/mount_pages.php`, `lib/editor_pages.php`): a save writes only the boxes that hold something else than the locked row, and with them the modules' settings that were changed, all in one transaction under the locks of the actor, the modules, the row and its settings, or nothing; it ends in a 303 to the list, as every press does. Refused: 400, the form with what was typed, its token good; 409, the same with a fresh token when the row or a setting changed since; the small page for every other. `open=` names the module whose line stands open. `subop=module`, the settings' old address: a GET leads to that line (303); a POST is refused, 409, and writes nothing. The mount's buff is one text, written only when one of its boxes was changed. `test_mounts_companions_drinks_http.py::test_a_mounts_box_writes_its_own_column_and_of_the_buff_its_own_key`, `test_mounts_companions_drinks_http.py::test_a_modules_setting_is_saved_with_the_row_or_neither`, `test_mounts_companions_drinks_http.py::test_a_mounts_delete_pays_each_owner_its_price_once`, `test_mounts_companions_drinks_http.py::test_who_may_open_and_press_what`. |
| `newday.php` | player | New Day, race, specialty, Dragon Points, resurrection | CLOSED | `NEWDAY-DAILY-RESET-AUTHORITY-20261003.md`, `DRAGON-POINT-AUTHORITY-20261003.md`, `RAMIUS-EARLY-RESURRECTION-AUTHORITY-20261004.md`; `test_normal_newday_stale_replay_transport_and_corruption`, `test_race_onboarding_http_authority`, `test_specialty_onboarding_http_authority`, `test_dragon_points_single_bulk_replay_and_handoffs`. |
| `news.php` | anyone | expired news | READ-ONLY | This task binds the day and paging and treats a page below 1 as page 1; the 1.1.2 expiry of old news on view uses server values only; `test_list_hall_of_fame_and_news_bound_requests_http`. |
| `petition.php` | anyone | petition | CLOSED | Intake (`CRS`, petition intake; `COMPLETION-REPORTING-20261017.md`); `test_petition_notice_email_and_server_url_http`. Maintenance task 71 (`MAINT71-20261227.md`): `letter=N` reports a letter of the player's own mail, read there and again when it is sent; any other number is 404, the same for each; `test_news_and_help_http.py::test_a_letter_is_reported`. |
| `petition.php?op=submit` | anyone | petition | CLOSED | The intake form's target, handled by the default file; same evidence. Maintenance task 71 (`MAINT71-20261227.md`): used once (a signed-in player's action token; a visitor's, the same petition stored already), under a lock; a good one answers with a 303; `test_news_and_help_http.py`. |
| `petition.php?op=sent` | anyone | no | READ-ONLY | What a sent petition answers with (maintenance task 71), for the session or the visitor's cookie that sent one; anybody else gets the form. `test_news_and_help_http.py`. |
| `petition.php?op=faq\|faq1\|faq2\|faq3\|primer` | anyone | no | READ-ONLY | Help text, one file per op. Maintenance task 72: it writes no setting's row either; `test_help_and_about_http.py::test_the_counts_of_the_help_read_right`. |
| `prefs.php` | player | no | READ-ONLY | `RESTORE-PREFS-AUTHORITY-20261016.md`. Maintenance task 73 (`MAINT73-20261228.md`): opening it changes no preference; `test_preferences_http.py::test_opening_the_page_changes_nothing`. |
| `prefs.php?op=save` | player | preferences, password | CLOSED | `CRS` (player preference namespace), `RESTORE-PREFS-AUTHORITY-20261016.md`; `test_navigation_and_preference_state_http`. Since task 13c it never changes the address (`saveuser()` never writes it; `MailVerificationTest::testAnyAddressChangeLeavesTheAccountUnverified`). Maintenance task 73: each part of the page has a form of its own, POST with CSRF and an action token bound to the account and its login generation; it takes its own fields and no others (400), a form that names no part is too old (409), what is saved answers 303; the password goes by sign-in's limits; `test_preferences_http.py`. |
| `prefs.php?op=verifyemail` | player | `account_mail_log`; a verify token and one mail | CLOSED | Task 13c (`PHASE6-TASK13C-20261113.md`). POST, CSRF and an action token bound to the account and address; only while account mail is on, within the limits; `test_account_verification_http.py::test_preferences_verify_and_the_prompt`. |
| `prefs.php?op=changeemail` | player | `account_mail_log`; the address (account mail off) or an email change token, its companion and mails (on) | CLOSED | Task 13c, F2. POST, CSRF and an action token bound to the account and its login generation; the current password (by sign-in's limits: `docs/SECURITY-STATUS.md`, "Passwords"), the anchored validator, the account's three changes a day (on and off, every try from there counted: maintenance task 84, `MAINT84-20261224.md`) and blockdupeemail. Off: in one transaction, the address changes and is unverified. On: nothing changes until the link to the new address is confirmed; a notice to the old verified address; `test_account_verification_http.py::test_email_change_needs_password_and_confirmation`, `MailEmailChangeTest`. |
| `prefs.php?op=dismissverify` | player | the player's `verifyprompt` preference | CLOSED | Task 13c. POST with CSRF (GET gets 403); hides the verify prompt until the address changes; `test_account_verification_http.py::test_preferences_verify_and_the_prompt`, `MailVerificationTest::testDismissHidesThePromptForThatAddressOnly`. |
| `prefs.php?op=suicide` | player | account deletion | CLOSED | `DELETION-EXPIRATION-AUTHORITY-20261017.md`; `test_self_deletion_authority_http`. Maintenance task 21 (`MAINT21-20261204.md`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), saying what is deleted and kept, which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) deletes; the button asks nothing in the browser; `test_player_questions_http.py::test_deleting_your_own_character_asks_on_a_page_from_the_server`. Maintenance task 73: the question is drawn, and says the whole of what is deleted and kept under a line that opens; `test_preferences_http.py::test_the_question`. |
| `pvp.php` | player | no | READ-ONLY | The target list (`PVP-COMBAT-AUTHORITY-20260927.md`). Maintenance task 57 (`MAINT57-20261225.md`): the list has the form that attacks in each row, `pvp.php?act=attack`'s; the bartender's list has the same. |
| `pvp.php?act=attack` | player | PvP entry: fights, reservation, the first round | CLOSED | `PVP-COMBAT-AUTHORITY-20260927.md`: GET asks; POST with CSRF and a one-use intent bound to the target; eligibility checked under lock, participants locked in ID order, one transaction; `test_pvp_eligibility_and_entry_rollback`, `test_pvp_cross_player_reservation_and_tokens`. Maintenance task 57 (`MAINT57-20261225.md`): the POST comes from the lists too, each row with a one-use intent of its own scope, bound to the same things; every check stands in its order, and a refusal says 1.1.2's reason when one is true; `test_player_pages_http.py`. |
| `pvp.php?op=fight\|run` | player | PvP combat | CLOSED | `PVP-COMBAT-AUTHORITY-20260927.md`; `test_pvp_eligibility_and_entry_rollback`, `test_pvp_round_stale_reservation_and_victim_authority`. |
| `referers.php` | admin SU_EDIT_CONFIG | expired referers | READ-ONLY | `RESCAN-TASK2-20261022.md`: the 1.1.2 expiry on view kept, from server values only, bound; `sort` from an allow-list (400 otherwise); output escaped, only http(s) links; `test_gamelog_and_referers_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the order (`sort`, the same allow-list and addresses, each switching its direction as its link did) is a filter on the page (a choice with Show since maintenance task 74); `test_staff_questions_http.py::test_referring_sites_order_is_a_control_at_the_old_addresses`. Maintenance task 74 (`MAINT74-20261228.md`): `site` opens one site's addresses, up to 25 in the order; it is bound into both queries, the name on the page is the stored one, escaped, and one that is not stored or is no text is 404 on the small page; `test_staff_records_http.py`. |
| `referers.php?op=rebuild` | admin SU_EDIT_CONFIG | referers | CLOSED | `RESCAN-TASK2-20261022.md`: GET asks; POST with CSRF and a one-use intent; every row locked and rewritten in one transaction, bound; `test_gamelog_and_referers_authority_http`. |
| `referral.php` | anyone | no | READ-ONLY | The referral link and list; the query takes no request input; `serverurl` never saved (`COMPLETION-REPORTING-20261017.md`). |
| `robots.php` | anyone | no | READ-ONLY | `/robots.txt` allows crawling and names the sitemap only with a valid Game address. `MAINT25-20261219.md`, `test_anonymous_sessions_http.py::test_robots_and_sitemap_read_only_the_game_address`. |
| `rock.php` | player (veteran) | commentary | CLOSED | Commentary through the shared helper. |
| `runmodule.php` | player | dispatch | CLOSED | Active install and dependency checks (`CRS`, runmodule row); `test_dispatcher_enforces_module_state`. Module routes are below. |
| `setup.php` | anyone with file access to the site (the token file) and, for an upgrade, an `SU_MEGAUSER` login and password | a fresh install (the configuration file, the database), an upgrade, and web maintenance on the install's last screen | CLOSED | Answers only while the game is not installed (no configuration file, or one whose database is empty) or its database is behind; every other state is the empty 404 with no cookie. Every change is a POST with CSRF in its own session (`rzsetup`), after the token file `resurrection-setup.php` (guard line, 60 minutes, single use, `hash_equals()`, 10 failures in 15 minutes) and HTTPS (plain HTTP only from this machine; `X-Forwarded-Proto` only with the file's third line). The install and upgrade are the services the commands run (`PHASE6-TASK5B-SETUP-PAGE-20261106.md`); `tests/tooling/test_web_ops_http.py`, `tests/tooling/test_setup_page_http.py`. |
| `shades.php` | player (dead) | commentary | CLOSED | Commentary through the shared helper. |
| `sitemap.php` | anyone | no | READ-ONLY | `/sitemap.xml` lists the public pages (`lib/public_pages.php`, maintenance task 88) at the Game address or answers an empty 404 without one. `MAINT25-20261219.md`, `test_anonymous_sessions_http.py::test_robots_and_sitemap_read_only_the_game_address`. |
| `stables.php` | player | no | READ-ONLY | Listing bound (`STABLES-AUTHORITY-20261016.md`). |
| `stables.php?op=examine\|buymount\|confirmbuy\|feed\|sellmount\|confirmsell` | player | gold, gems, mount | CLOSED | `STABLES-AUTHORITY-20261016.md`; `test_stables_buy_feed_and_sell_authority_http`. |
| `stats.php` | admin SU_EDIT_CONFIG | no | READ-ONLY | Numbers. No query takes request input. Since maintenance task 74 (`MAINT74-20261228.md`) one page in place of the three views of task 17 (`MAINT17-20261203.md`): `op=stats` and `op=referers` open it too; whom each player brought is read with that player's id bound; `test_staff_records_http.py`, `test_records_admin_http.py`. |
| `stats.php?op=graph` | admin SU_EDIT_CONFIG | no | READ-ONLY | Every day, with the running total. Same. |
| `superuser.php` | admin (any grotto flag) | no | READ-ONLY | The grotto menu. Since maintenance task 14 (`MAINT14-20261203.md`) Staff Home, a dashboard, as drawn since task 74 (`MAINT74-20261228.md`): what waits for staff, what the server needs and the game log's last entries, each shown only to staff whose flags open the page it comes from; its queries only read and take no request input; `test_staff_home_http.py::test_every_flag_sees_each_count_need_and_line`, `test_staff_home_http.py::test_each_account_sees_only_its_own_items`. |
| `superuser.php?op=chat` | admin (any grotto flag) | commentary | CLOSED | Maintenance task 14 (`MAINT14-20261203.md`): the Grotto's flavour text and the staff chat, moved from Staff home to their own page; the same `superuser` section, posted through the shared helper as before; `test_staff_home_http.py::test_the_staff_chat_has_its_own_page`. |
| `superuser.php?op=keepalive` | admin (any grotto flag) | own `laston` | READ-ONLY | `RESCAN-TASK2-20261022.md`: stays a GET (it writes only the admin's own `laston`, as every page view does); bound; the raw request URI no longer echoed; `test_news_delete_and_keepalive_authority_http`. |
| `superuser.php?op=newsdelete` | admin SU_EDIT_COMMENTS | news | CLOSED | `RESCAN-TASK2-20261022.md`: comment moderators only; POST with CSRF and a one-use intent bound to the news line; locked and rechecked in one transaction, bound; returns only to the news page; `test_news_delete_and_keepalive_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_message_of_the_day_and_news_deletes_ask`. |
| `superuser.php?op=tlinks` | admin SU_IS_TRANSLATOR | own session (T links) | CLOSED | Maintenance task 17 (`MAINT17-20261203.md`): the translator's T links switch (`lib/translator_switch.php`), on a translator's Staff home; POST only, with CSRF and a one-use intent, `links` on or off (400 otherwise); it sets only the session's switch and shows Staff home again; `test_records_admin_http.py`. Maintenance task 82b (`MAINT82B-20261230.md`): a row; a refused press is the small page. |
| `taunt.php` | admin SU_EDIT_CREATURES | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the help names each pronoun code by what `lib/substitute.php` gives; `test_world_admin_http.py::test_the_pronoun_help_names_each_code_by_what_substitute_gives`. Maintenance task 82 (`MAINT82-20261229.md`, `lib/taunt_pages.php`): rows, and `q=`, which is looked for in PHP and never in SQL; `test_words_editors_http.py::test_taunts_as_a_list_and_the_find`. |
| `taunt.php?op=search\|edit\|save\|del` | admin SU_EDIT_CREATURES | taunts | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_taunt_and_title_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 82 (`MAINT82-20261229.md`, `lib/editor_pages.php`): `op=search` changes nothing and answers a POST with a 303 to the list's address; a save writes the words, and who wrote them, only when they are other words; it ends in a 303. Refused as the other editors: 400, the form with what was typed, its token good; 409, the same with a fresh token when the row changed since; the small page for every other. `test_words_editors_http.py::test_every_refusal_beside_its_box_one_and_all_at_once`, `test_words_editors_http.py::test_who_may_open_and_press_what`. |
| `titleedit.php` | admin SU_EDIT_USERS | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list titled Titles; `test_world_admin_http.py::test_every_world_page_is_a_staff_list_titled_as_its_entry`. Maintenance task 82 (`MAINT82-20261229.md`, `lib/title_pages.php`): rows; `test_words_editors_http.py::test_titles_as_a_list`. |
| `titleedit.php?op=add\|edit\|save\|delete\|reset` | admin SU_EDIT_USERS | titles, players' titles | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_taunt_and_title_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 82 (`MAINT82-20261229.md`, `lib/editor_pages.php`): a save writes only the boxes that hold something else than the locked row; a number below 0 and a title without words are refused; it ends in a 303 and is refused as a taunt's is. `op=reset` asks on the shared question, whose answer alone acts, and answers with who was changed. `test_words_editors_http.py::test_a_box_writes_its_own_column_and_no_other`, `test_words_editors_http.py::test_a_row_changed_meanwhile_keeps_what_was_typed`, `test_words_editors_http.py::test_give_to_more_than_a_batch_with_names_too_long_and_stopped_halfway`. |
| `train.php` | player | no | READ-ONLY | `TRAINING-MASTER-AUTHORITY-20260927.md`. Maintenance task 54 (`MAINT54-20261224.md`): the page has the challenge itself, for a player who has not challenged today; at level 15 it is what 1.1.2 said there, and the way to the village. |
| `train.php?op=challenge\|autochallenge\|question` | player | training combat, levels | CLOSED | `TRAINING-MASTER-AUTHORITY-20260927.md`; `test_training_entry_authority_and_stale_round`, `test_training_victory_zero_negative_replay_and_next_level`. Maintenance task 54 (`MAINT54-20261224.md`): a GET spends nothing. That of `op=question` and `op=challenge` is the yard, and the question's answer is in it; that of `op=autochallenge`, where `village.php` sends a truant, is a page with 1.1.2's words and the form that starts the fight, for a player its POST would take as one, and the yard for anyone else; the healing, the hook and the news are the POST's, which asks again; `test_training_page_http.py::test_the_old_addresses_show_the_yard`, `test_training_page_http.py::test_a_truant`, `test_training_page_http.py::test_only_a_truant_sees_the_truants_page`. |
| `train.php?op=fight` | player | training combat, levels | CLOSED | `TRAINING-MASTER-AUTHORITY-20260927.md`: the master fight's round (POST, its form built from the op; a GET shows the stored fight). Listed in Phase 6 task 26, when a refused training page's one way out, back to a stored master fight, became a literal link to it (`resurrection_training_way()`, `docs/history/phase-6/PHASE6-TASK26-20261118.md`); `test_training_entry_authority_and_stale_round`, `test_every_training_refusal_answers_in_the_game_frame_with_one_way_out_http`. |
| `translatortool.php` | admin SU_IS_TRANSLATOR | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: `u` and `t` checked text, read once, escaped; the namespace lookup bound; `test_translator_tools_authority_http`.. Maintenance task 82b (`MAINT82B-20261230.md`, `lib/translation_pages.php`): "One Text", on a paper over the page the T stands on (a window until then), which leaves that page's links as they are; without a part or a text 400; `test_translating_http.py::test_the_t_over_the_village_and_over_a_fight_gives_the_page_back`. |
| `translatortool.php?op=save\|del` | admin SU_IS_TRANSLATOR | translations | CLOSED | `RESCAN-TASK2-20261022.md`: POST with CSRF and a one-use intent bound to the namespace, text and rows shown; one transaction, bound; Save No Close goes only to this tool's list; `test_translator_tools_authority_http`.. Maintenance task 82b (`MAINT82B-20261230.md`, `lib/translation_pages.php`): one code with `untranslated.php?op=save`, bound to the text, its translation and whether it waits, under a lock of the text's own; the text leaves every part in which the game now finds the translation; a translation that asks for more marks than its text, an empty one and one too long are refused beside the box (400), and one somebody else changed meanwhile comes back with what is stored (409). `op=del` (an empty box until then) asks on a page first, as every delete does; `test_translating_http.py::test_a_translation_is_saved_by_one_code_from_either_page`, `test_translating_http.py::test_a_delete_asks_and_the_game_shows_english_again`. |
| `translatortool.php?op=list` | admin SU_IS_TRANSLATOR | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: `u` bound; output escaped; `test_translator_tools_authority_http`.. Maintenance task 82b (`MAINT82B-20261230.md`): a 303 to the part's list in `untranslated.php?op=list`; `test_translating_http.py::test_the_old_addresses_lead_to_what_does_their_work`. |
| `untranslated.php` | admin SU_IS_TRANSLATOR | no | READ-ONLY | `RESCAN-TASK2-20261022.md`: the language preference and the random pick bound; the text escaped and read-only; `test_translator_tools_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the page names the language it lists, as players choose it in Preferences, and an account that never chose one reads "English (the game's default)"; `test_staff_questions_http.py::test_untranslated_texts_names_the_language`. Maintenance task 21 (`MAINT21-20261204.md`): an account that never chose a language lists the texts waiting in the game's default language (`defaultlanguage`); `test_player_questions_http.py::test_untranslated_texts_reads_the_default_language_for_an_account_without_one`.. Maintenance task 82b (`MAINT82B-20261230.md`, `lib/translation_pages.php`): titled "Texts to Translate"; how many wait with the way to the first, no text at random; the parts of the game, bound; `test_translating_http.py::test_the_page_in_english_in_another_language_and_with_nothing`. Maintenance task 89 (`MAINT89-20261230.md`): with a fight or an event open, this page and every op of it are a 303 to `badnav.php`, once the flag is checked, and change nothing; `test_staff_records_http.py::test_the_two_pages_that_open_from_anywhere_wait_for_a_fight_and_an_event`. |
| `untranslated.php?op=list\|text\|skip` | admin SU_IS_TRANSLATOR | no | READ-ONLY | Maintenance task 82b (`MAINT82B-20261230.md`, `lib/translation_pages.php`): a part's texts, 25 a page, those that wait first; one text, by its part and the first half of its SHA-256; and a 303 to the next that waits. `op=list&mode=edit&ns=&intext=`, a text's address until then, opens its page still. Every value is checked (400) and bound; `test_translating_http.py::test_the_next_one_through_two_parts_to_the_end`, `test_translating_http.py::test_the_old_addresses_lead_to_what_does_their_work`. |
| `untranslated.php?op=save\|del\|step2` | admin SU_IS_TRANSLATOR | translations | CLOSED | `RESCAN-TASK2-20261022.md`: POST with CSRF and a one-use intent bound to the collected text; the insert and delete in one transaction, only while the text is untranslated; bound; `test_translator_tools_authority_http`.. Maintenance task 82b (`MAINT82B-20261230.md`): `op=save` and `op=del` are `translatortool.php`'s, one code, for a text named by its part and its key; `step2` and `op=list&mode=save`, the two forms until then, take nothing any more (a form sent there 409, a GET 405); `test_translating_http.py::test_a_form_twice_twice_at_once_and_after_a_sign_out`. |
| `untranslated.php?op=tlinks` | admin SU_IS_TRANSLATOR | own session (T links) | CLOSED | Maintenance task 17 (`MAINT17-20261203.md`): the same switch as `superuser.php?op=tlinks`, shown on Texts to Translate (Untranslated texts until maintenance task 82b); it shows that page again; `test_records_admin_http.py`. |
| `untranslated.php?op=collect` | admin SU_IS_TRANSLATOR and SU_EDIT_CONFIG | the `collecttexts` setting, the game log | CLOSED | Maintenance task 91 (`MAINT91-20261231.md`): the switch for collecting the texts that have no translation (`lib/translator_switch.php`); POST only, with CSRF and a one-use intent; both flags are asked on the press; it shows Texts to Translate again; `test_translating_http.py`. |
| `user.php` | admin SU_EDIT_USERS | no | READ-ONLY | `USER-EDITOR-AUTHORITY-20261016.md`. Maintenance task 15 (`MAINT15-20261203.md`): the list opens on every account, most recently on first, 50 to a page (`page=`, bounded; a page that is not a number is refused in the game's frame); a search (`q=`) pages through every match; `sort=` keeps the search and the page; `test_players_admin_http.py::test_the_account_list_opens_on_every_account_most_recently_on_first`, `test_players_admin_http.py::test_a_search_pages_through_every_match`, `test_players_admin_http.py::test_the_order_keeps_the_search_and_the_pages_keep_both`. Maintenance task 75 (`MAINT75-20261228.md`): the order is in the find, whose form posts it (`op=search`); a refused address is the small page, 400; `test_accounts_pages_http.py`. |
| `user.php?op=search\|edit\|save\|special\|savemodule\|lasthit\|debuglog&subop=module\|xml` | admin SU_EDIT_USERS | accounts, module preferences | CLOSED | `USER-EDITOR-AUTHORITY-20261016.md`; `test_user_editor_account_save_authority_http`, `test_user_editor_special_module_and_log_authority_http`. Maintenance task 15: the flag editor offers only the flags something checks, and a save keeps every other bit as stored (`test_players_admin_http.py::test_a_save_leaves_a_flag_the_editor_does_not_offer_as_stored`); the grant rule is unchanged; Mark Email As Valid asks first (since maintenance task 16 named Allow sign-in without confirmation, `MAINT16-20261203.md`). `subop=xml` (the accounts a ban matches, as XML, on `op=removeban`) still answers from the list, which registers each ban's address; since task 15 no link shows it, as the list names the accounts. Maintenance task 20 (`MAINT20-20261204.md`): `special` (Grant New Day, Fix Broken Navs, Allow sign-in without confirmation): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_the_account_actions_ask_on_a_page_from_the_server`. Maintenance task 21 (`MAINT21-20261204.md`): `edit` shows ten tabs in plain words, each label with a line of help where needed, yes or no fields as two choices posting the same 1 or 0, and the stored values decoded as read-only text (a new `ScalarState::read()` site, `lib/account_stored_values.php`); `save` takes the same names but `beta`, which it refuses (400) and never writes; `test_account_editor_http.py`. Maintenance task 75 (`MAINT75-20261228.md`): the tabs are lines that open; a value `save` refuses (400) comes back with what was typed, never a password, and the form's intent and snapshot kept; a field that changed underneath is named (409); an account that is not there is 404 on `debuglog` too (before: an empty log, 200); every refusal is the small page; what each writes and logs is unchanged; `test_accounts_pages_http.py`. |
| `user.php?op=setupban\|saveban\|delban\|removeban` | admin SU_EDIT_USERS | bans | CLOSED | `BAN-ADMIN-AUTHORITY-20261016.md`; `test_user_editor_ban_authority_http`. Maintenance task 15 (`MAINT15-20261203.md`): `removeban` opens on every ban in force by sign-in's rule, permanent last; `duration=` still chooses a span, and `forever` is All; Lift ban asks first; `saveban` refuses a blank reason with the values kept, and 0 days asks first; `test_players_admin_http.py::test_the_bans_list_opens_on_every_ban_in_force`, `test_players_admin_http.py::test_each_span_filters_and_keeps_its_old_address`, `test_players_admin_http.py::test_add_a_ban_needs_a_reason_and_keeps_fourteen_days` (0 days has asked nothing since task 20). Maintenance task 20 (`MAINT20-20261204.md`): `delban` (Lift ban): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; a ban of any length asks nothing (its browser question for a permanent ban is gone); `test_staff_questions_http.py::test_the_account_actions_ask_on_a_page_from_the_server`. Maintenance task 77 (`MAINT77-20261228.md`): `removeban` takes `duration` as a POST too and answers with a 303 to the span's address (400 for one it does not have); `saveban` refuses with the form again, 400, and nothing stored: no address or browser, an address with anything in it but digits, a to f, dots and colons or over 40 letters, the staff member's own, days that are no whole number from 0 to 36,500 (an empty box too), no reason, more than 255 bytes of it; what is saved and lifted answers with a 303 to the list; `test_petitions_and_bans_http.py`. |
| `user.php?op=del` | admin SU_EDIT_USERS | account deletion | CLOSED | `DELETION-EXPIRATION-AUTHORITY-20261017.md`; `test_account_deletion_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; the question says what deleting a character removes and keeps (`HOST-GUIDE.md`, section 7); `test_staff_questions_http.py::test_the_account_actions_ask_on_a_page_from_the_server`. |
| `user.php?op=repair` | admin SU_EDIT_USERS | the failing stored value of one account | CLOSED | `RESCAN-TASK3-20261023.md`: shows only the stored values that fail their schema; one fixed repair each, a POST with CSRF and a one-use intent bound to the account and the failing value, locked and re-checked in one transaction (a value that passes is refused), with a debug log line; `test_user_editor_stored_state_repair_http`. |
| `viewpetition.php` | admin SU_EDIT_PETITIONS | cleanup | CLOSED | `PETITION-ADMIN-AUTHORITY-20261015.md`; `test_petition_admin_cleanup_and_commentary_http`. Maintenance task 77 (`MAINT77-20261228.md`): the staff's rows, 50 a page; the cleanup is as it was; `test_petitions_and_bans_http.py`. |
| `viewpetition.php?op=view\|setstat\|answer` | admin SU_EDIT_PETITIONS | petition status, the staff's notes, player mail | CLOSED | `PETITION-ADMIN-AUTHORITY-20261015.md`; `test_petition_admin_status_authority_http` (`del` is the 1.1.2 commented-out branch; its link is not served). Maintenance task 15 (`MAINT15-20261203.md`): every status, named in words, can be set from the list and from a petition's page, by the same POST bound to the status shown; Close asks first; a petition's fields are labelled and escaped; `test_players_admin_http.py::test_every_status_can_be_set_by_name`, `test_players_admin_http.py::test_a_petition_holding_markup_shows_it_as_text`. Maintenance task 20 (`MAINT20-20261204.md`): Close asks nothing (its browser question is gone; Set status opens a closed petition again); `test_players_admin_http.py::test_every_status_can_be_set_by_name`. Maintenance task 77 (`MAINT77-20261228.md`): the list sets two of them, Being Worked On (Take It) and Closed (Close), and the petition's page every one; `setstat` answers with a 303 (`page` is the list's page it was pressed on); `answer`, a POST with CSRF, sends a letter to the petition's author through the player's mail (`resurrection_mail_send()`: its draft, its one-use token, its limits, its refusals, its transaction), then writes ":answered by mail." in the staff's notes; `test_petitions_and_bans_http.py`. |
| `village.php` | player | location, commentary | CLOSED | `MODERN-CORE-CHECKPOINT-20260913-PHASE2.md`: the 1.1.2 location write on view uses server values; commentary through the shared helper. No bundled village event. |
| `weaponeditor.php` | admin SU_EDIT_EQUIPMENT | no | READ-ONLY | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`. Maintenance task 16 (`MAINT16-20261203.md`): a staff list; the dragon kill links are its filter, at the same `level=` addresses; `test_world_admin_http.py::test_the_weapon_and_armor_filters_by_dragon_kills_keep_their_addresses`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/equipment_pages.php`): the choice of a set, a POST that changes nothing, answered by a 303 to the set's `level=` address; `test_world_editors_http.py::test_the_lists_of_masters_weapons_and_armor`. |
| `weaponeditor.php?op=add\|edit\|save\|del` | admin SU_EDIT_EQUIPMENT | weapon rows | CLOSED | `CONTENT-EDITORS-PART1-AUTHORITY-20261016.md`; `test_weapon_and_armor_editor_authority_http`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 80 (`MAINT80-20261229.md`, `lib/editor_pages.php`): a save writes only the boxes that hold something else than the locked row, its price with its number; the set can be changed; it ends in a 303 to the list. Refused: 400, the form with what was typed, its token good; 409, the same with a fresh token when the row changed since; the small page for every other. `test_world_editors_http.py::test_a_price_goes_with_the_number_and_a_hosts_own_stays`, `test_world_editors_http.py::test_a_thing_changed_meanwhile_keeps_what_was_typed`. |
| `weapons.php` | player | no | READ-ONLY | Listing bound (`EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`). |
| `weapons.php?op=buy` | player | gold, weapon | CLOSED | `EQUIPMENT-PURCHASE-AUTHORITY-20261015.md`; `test_weapon_and_armor_purchase_authority_http`. |
| `webcron.php` | anyone presenting the secret (off by default) | the daily maintenance, once per game day | CLOSED | Off, a wrong or missing secret, or a configuration or database problem: the empty 404. The secret (header, POST field `key` or query `key`) is compared with `hash_equals()` on its SHA-256 hash; a 60-second gap, the maintenance lock without waiting and the day marker; the constant answer 200 `OK`; no session, cookie or job output (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`); `test_webcron_off_wrong_or_missing_secret_is_the_same_404`, `test_webcron_flood_runs_once` and the other `test_webcron_*` tests. |

## Bundled module routes

A module's run function answers `runmodule.php?module=<name>`; a Forest event answers on `forest.php` while the event is
the player's current one (`specialinc`). All 24 bundled modules are certified in `BMC` (24 PASS, lifecycle 24 PASS).
Since maintenance task 26 (`MAINT26-20261219.md`) Deimos' Haberdashery, the first module admitted from the archive, is the
25th, certified there too (25 PASS, lifecycle 25 PASS). Since maintenance task 28 (`MAINT28-20261220.md`) Multiple Cities,
the second, is the 26th, installed off (26 PASS, lifecycle 26 PASS). Since maintenance task 31 (`MAINT31-20261220.md`)
Thornquill's Gallery, the first module Phoenix 2:33 LLC built for the game, is the 27th (27 PASS, lifecycle 27 PASS).
Since maintenance task 87 (`MAINT87-20261226.md`) The Lodge's Book is one too; The Crier's Board, which was one from maintenance
task 39 to 101, is gone (`MAINT101-20270102.md`). 28 in all (28 PASS, lifecycle 28 PASS).

| Entry | Who | Changes state | Status | Evidence or gap |
|---|---|---|---|---|
| `runmodule.php?module=cedrikspotions&op=bartender\|gems` | player | gems, potion effects | CLOSED | `CRS` (Cedrik rows), `BMC`; `test_potions_configured_prices_and_random_bounds`, `test_potions_dragon_reset_persistence_http`. |
| `runmodule.php?module=cities&op=travel\|continue\|fight\|run\|specialty\|faq\|leave\|leaveleave` | player (the village gates' Travel, while Cities is on); `faq` anyone (the FAQ, a paper since maintenance task 70) | turns, the free travels, location, the stored journey and the road's fight (module preferences, the account) | CLOSED | Maintenance task 28 (`MAINT28-20261220.md`), `BMC`: `travel` with a place (GET) only shows the travel page (until maintenance task 66, the form), and without one the places to go; its POST, with CSRF and a one-use action token, pays once (a free travel, else a forest fight, else 409) and stores the journey's place, the road coming from the route; a place the game does not know 400, the player's own 409, superuser travel (`su=1`) without the Edit Users flag 403; `continue` is a POST that goes only to the stored place and costs nothing; `fight`, `run` and `specialty` are the road's fight, POSTs whose token binds the stored fight (the forest's schema with the type `travel`), each round in one transaction; a replay 409; a POST after the game day rolled over is refused before its token is used; the road's travel events answer at `runmodule.php?module=cities&` with their own ops, secured as the forest's are (`resurrection_run_event()`); `leave` and `leaveleave` answer a Dark Horse Tavern way out pressed again, after the tavern has been left (maintenance task 65): the page the first press gave, else 409, nothing changed; `faq` reads only; `ModuleCertificationTest` (PHPUnit), `test_module_cities_travel_road_fight_event_and_replay`. |
| `runmodule.php?module=crazyaudrey&op=pet\|play\|baskets` | player | gold, Audrey's daily state | CLOSED | `CRS` (Crazy Audrey row), `BMC`; `test_module_audrey_village_authority`. |
| `forest.php?module=crazyaudrey&op=search\|baskets\|play\|run` | player (Forest event) | basket outcomes | CLOSED | `CRS` (Crazy Audrey row), `BMC`; `test_module_audrey_village_authority`. |
| `runmodule.php?module=dag&op=list\|addbounty\|finalize\|viewbounties\|bounties\|closebounty\|cleanup` | player / admin SU_EDIT_USERS | bounties | CLOSED | `CRS` (Dag rows), `BMC`; `test_dag_administrator_http_matrix`, `test_dag_funded_pvp_and_failure_rollback`. Maintenance task 16 (`MAINT16-20261203.md`): the staff lists are staff lists, and Close and Clean up closed bounties ask first (the same POSTs and tokens); `test_world_admin_http.py::test_every_world_page_is_a_staff_list_titled_as_its_entry`. Maintenance task 20 (`MAINT20-20261204.md`): `closebounty` and `cleanup`: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; the lists (`type`) and their order (`sort`, `dir`) are filters on the page at the same addresses; `test_staff_questions_http.py::test_dags_close_and_clean_up_ask`, `test_staff_questions_http.py::test_dags_lists_view_and_order_are_controls_at_the_old_addresses`. Maintenance task 21 (`MAINT21-20261204.md`): `closebounty` on a list carries that list (`type`, `sort`, `dir`), so its question's Cancel goes back to it; 1.1.2's address, without them, still asks and acts, and its Cancel goes to Open bounties; `test_player_questions_http.py::test_dags_close_question_goes_back_to_its_list_and_the_old_address_still_works`.. Maintenance task 82b (`MAINT82B-20261230.md`, `modules/dag/bounty_pages.php`): the staff's page is "Bounties", one list with one find, which `op=viewbounties&type=search` answers with a 303 to its address; `sort` and `dir` say nothing any more; `op=closebounty` is bound to the bounty as it was shown; `op=addbounty` is the shared editor's, and refuses more than 1,000,000,000 gold open on one player, asked again under their lock; a press that is done answers 303; `test_messages_bounties_http.py::test_the_most_gold_on_one_player_alone_and_with_what_is_open`, `test_messages_bounties_http.py::test_closing_a_bounty_twice_and_at_once`. |
| `runmodule.php?module=darkhorse&op=enter\|tavern\|bartender\|oldman\|tables\|leave\|leaveleave&subop=search` | player (mounted, or the Forest event) | gold, wagers, mount entry | CLOSED | `CRS` (Dark Horse rows), `BMC`; `test_darkhorse_mounted_entry_and_exit_http`, `test_darkhorse_wagers_abandonment_and_information`. |
| `forest.php?module=darkhorse&op=search` | player (Forest event) | event | CLOSED | Same; the travel event needs the Cities module, which is not imported. |
| `runmodule.php?module=drinks&op=add\|edit\|save\|del\|activate\|deactivate&subop=module` | player (editor delegation) / admin SU_EDIT_USERS | drinks, purchases | CLOSED | `CRS` (Drinks rows), `BMC`; `test_drinks_editor_delegation_create_activation_delete`, `test_module_purchases_post_csrf_replay_and_effects`. Maintenance task 16 (`MAINT16-20261203.md`): the editor is a staff list headed Hard alcohol, and Delete asks first (the same POST and token); `test_world_admin_http.py::test_drinks_says_which_is_a_hard_drink_and_asks_before_a_delete`. Maintenance task 20 (`MAINT20-20261204.md`): Delete: the first press (the same POST, its CSRF and intent checked and spent) changes nothing and shows the question on a page from the server (`resurrection_staff_question()`), which issues a fresh intent; only its answer (`confirmed=1`, any other value 400) acts; `test_staff_questions_http.py::test_every_content_editor_delete_asks`. Maintenance task 81 (`MAINT81-20261229.md`, `lib/drink_pages.php`, `lib/editor_pages.php`): a save writes only the boxes that hold something else than the locked row, and with them the modules' settings that were changed, all in one transaction under the locks of the actor, the modules, the row and its settings, or nothing; it ends in a 303 to the list, as every press does. Refused: 400, the form with what was typed, its token good; 409, the same with a fresh token when the row or a setting changed since; the small page for every other. `open=` names the module whose line stands open. `subop=module`, the settings' old address: a GET leads to that line (303); a POST is refused, 409, and writes nothing. The address has `act=editor`, and `drinkid`; the settings' old one `editmodule`. **Who reaches a drink's settings for modules** (`prefs-drinks`: `racedwarf`'s `servedkeg`, `cities`' `servedcapital`, and a host's own module's): whoever may open the drinks' editor, staff with SU_EDIT_USERS, or a player with the module's own `canedit` preference, and nobody else; only on that drink's page and by its save, `op=save&drinkid=N`; each may read and change what a module that is installed and on declares for that drink, by the declared type, and nothing else. No other editor offers `drinks`, and `resurrection_object_access()` refuses everybody else, 403. `test_mounts_companions_drinks_http.py::test_a_drinks_box_writes_its_own_column`, `test_mounts_companions_drinks_http.py::test_which_drinks_the_two_bars_serve_is_staffs_to_say`, `test_mounts_companions_drinks_http.py::test_who_may_open_and_press_what`, `test_mounts_companions_drinks_http.py::test_a_player_who_may_edit_drinks_has_whole_pages_in_their_own_frame`. |
| `forest.php?module=fairy&op=search\|give` | player (Forest event) | gems, hit points, turns | CLOSED | `CRS` (Fairy row), `BMC`; `test_fairy_settings_and_dragon_carry_http`. |
| `forest.php?module=findgem` | player (Forest event) | gems | CLOSED | `CRS` (Forest findgem row), `BMC`; `test_module_purchases_post_csrf_replay_and_effects`. |
| `forest.php?module=findgold` | player (Forest event) | gold | CLOSED | Same. |
| `forest.php?module=foilwench&op=give\|dont` | player (Forest event) | gems, skill | CLOSED | Same. |
| `runmodule.php?module=gallery&op=rolls\|proclaim\|wall\|paint\|leave\|profile\|saveprofile` | player (the capital's Market Street) | gold, the title and name, the portraits unlocked, owned and shown (module preferences, the account) | CLOSED | Maintenance task 31 (`MAINT31-20261220.md`), `BMC`: the entry page, `rolls` and `wall` (its `group` one the wall has, or `yours`, else 400; the list posts it, changing nothing) only show, and `leave` redirects to the village, which shows Odile Thornquill's line once (maintenance task 67); `proclaim` (a title from the rolls, its `titleid` a whole number from 1, else 400) and `paint` (a portrait, its key one the wall has, else 409) are POSTs with CSRF and a one-use action token (since maintenance task 67 one a page, bound to the account and the prices it shows: a price changed since, or a portrait or title the page did not offer, 409), the gold and the title or the portrait changing in one transaction (`resurrection_player_mutation()`), the module's row, its settings and the player's preferences read with locks; a replay 409; a price the game cannot read closes every page, 409; `ModuleCertificationTest` (PHPUnit), `test_module_gallery_pages_post_replay_and_portrait`. `profile` and `saveprofile`, the editing page from maintenance task 32 (`MAINT32-20261220.md`) to task 98 (`MAINT98-20270101.md`), lead to `bio.php?op=edit` by a 303, and nothing sent there is saved; `test_gallery_pages_http.py::test_the_old_pages_addresses_lead_to_edit_your_page`. |
| `runmodule.php?module=game_dice` | player (Dark Horse) | wagers | CLOSED | `CRS` (Dark Horse continuation), `BMC`; `test_darkhorse_wagers_abandonment_and_information`. |
| `runmodule.php?module=game_fivesix` | player (Dark Horse) | wagers, jackpot | CLOSED | Same; `test_darkhorse_shared_jackpot_concurrency`. |
| `runmodule.php?module=game_stones` | player (Dark Horse) | wagers | CLOSED | Same. |
| `forest.php?module=glowingstream&op=search\|drink` | player (Forest event) | hit points, turns, death | CLOSED | `CRS` (Fairy and Glowing Stream row), `BMC`; `ModuleCertificationTest` (PHPUnit). |
| `forest.php?module=goldmine&op=search\|mine\|no` | player (Forest event) | gold, gems, death, mount | CLOSED | `CRS` (Goldmine closure), `BMC`; `test_goldmine_deterministic_http_authority`. |
| `runmodule.php?module=haberdasher&op=buy\|bought\|upgrade\|upgraded\|listing` | player (the capital's Market Street) | gold, the hat (module preferences) | CLOSED | Maintenance task 26 (`MAINT26-20261219.md`), `BMC`: `buy` and `upgrade` (GET) only show the shop's page with its box (until maintenance task 66, their own forms); `bought` and `upgraded` are POSTs with CSRF and a one-use action token, the gold and the hat changing in one transaction (`resurrection_player_mutation()`), a whole number of gold from 1 (0 or nothing only with "spend all" on), else 400; a replay 409; `listing` reads only, its page a whole number from 1 bound into the query (else 400), a page past the last showing the last; `ModuleCertificationTest` (PHPUnit), `test_module_haberdasher_pages_post_replay_and_list`. |
| `runmodule.php?module=lodgebook&op=name\|colors\|buy\|nights` | player (the Hunter's Lodge, `lodge.php`) | points spent, the weapon's or the armor's name (the account), the three names, the name's colors (the account) and the nights paid for (module preferences) | CLOSED | Maintenance task 87 (`MAINT87-20261226.md`), `BMC`: `name` (`thing` weapon, armor or mount, else 400) shows the page to write a name on, and its POST, with CSRF, only shows how the name looks, a name it cannot take 400; `buy` and `nights` are POSTs with CSRF and a one-use action token bound to the account, the price and the name the button said, the points, the preferences and the account changing in one transaction (`resurrection_player_mutation()`) with the module's row, its settings and the preferences read with locks; a replay 409 with the page its first press gave; a changed price, a missing point and a thing off the shelf 409; a GET of either shows the lodge; `ModuleLodgeBookTest` (PHPUnit), `test_lodge_shop_http.py`. Since maintenance task 87b (`MAINT87B-20261227.md`) `colors` shows the page to pick the player's name's colors, and its POSTs, with CSRF, only show them (400 for a letter changed or a code outside the fourteen); `buy` with `thing=colors` is a purchase as the others, its token bound to the price, the name shown, and the name and title the account has; `test_lodge_colors_http.py`. |
| `runmodule.php?module=lodgebook&op=names\|clear` | admin SU_EDIT_COMMENTS | a player's name for a weapon, an armor or a mount and the colors of their name (module preferences, the account's weapon, armor and name), the player's mail, the debug log | CLOSED | Maintenance task 87 (`MAINT87-20261226.md`), `BMC`: `names` only lists; `clear` is a POST with CSRF and a one-use action token for the account and the name as shown (`resurrection_admin_mutation()`, one transaction with the account's lock), asks first on a page from the server (`resurrection_staff_question()`), mails the player, is written to the debug log, and refuses a replay or a form made stale by a change, 409; `userid` a whole number from 1 and `thing` one of the three, or `colors` since maintenance task 87b, else 400, a missing account 404, GET 405, a staff member without the flag 403; `test_lodge_shop_http.py`, `test_lodge_colors_http.py`. |
| `runmodule.php?module=lovers&op=flirt\|chat` | player | charm, daily flag | CLOSED | `CRS` (Lovers rows), `BMC`; `test_lovers_alternative_choices_daily_authority_http`. |
| `runmodule.php?module=outhouse&op=pay\|free\|washpay\|washfree\|nowash` | player | gold, outcomes | CLOSED | `CRS` (outhouse row), `BMC`; `test_outhouse_configured_outcomes_http`; `test_event_pages_http.py::test_one_visit_is_paid_once`. |
| `runmodule.php?module=racedwarf&op=ale` | player | no | READ-ONLY | The dwarven ale room: navigation and the `ale` hook (drink forms are the drinks module's). |
| `runmodule.php?module=raceelf` | player | no | READ-ONLY | Empty run function; race choice is `newday.php` (`test_race_onboarding_http_authority`). |
| `runmodule.php?module=racehuman` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=racetroll` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=sethsong&op=strolldown\|fleedragon` | player (inn) | song effects | CLOSED | `CRS` (Seth's song row), `BMC`; `test_sethsong_all_configured_effects_http`. |
| `runmodule.php?module=specialtydarkarts` | player | no | READ-ONLY | Empty run function; choice and combat use are `newday.php` and the combat routes (`SPECIALTY-AUTHORITY.md`). |
| `runmodule.php?module=specialtymysticpower` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=specialtythiefskills` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=fairy` | player | no | READ-ONLY | Empty run function; the module is a Forest event. |
| `runmodule.php?module=findgem` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=findgold` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=foilwench` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=glowingstream` | player | no | READ-ONLY | Same. |
| `runmodule.php?module=goldmine` | player | no | READ-ONLY | Same. |

## Closed in this task

- `mercenarycamp.php?op=buy|heal` (hire and heal), with the listing query bound.
- `healer.php?op=buy|companion` (potions and companion healing), with the return target checked.
- `gypsy.php?op=pay|talk` (the paid seance).
- Read-only player pages bound: `list.php` (search, paging, clan list), `hof.php` (paging; `op`, `subop`, `page`
  checked), `news.php` (day and paging), and `mail.php?op=read` (previous and next message lookups).
- `lodge.php`: confirmed it spends nothing in core.

## Handed to final rescan task 2 (OPEN, admin)

`badword.php` writes, `gamelog.php`, `referers.php` (view and rebuild), `superuser.php?op=keepalive`,
`superuser.php?op=newsdelete`, `translatortool.php` (form, save, list) and `untranslated.php` (view, list, step2). Each
is a line on the `ROADMAP.md` Final rescan list.

## Player-facing OPEN entries left

- `bio.php`: the unchecked `ret` link (already on the Final rescan list). It changes no state; it is left for the
  return-link fix with the rest of that line.

## Recorded, not changed (1.1.2 behavior)

- The healer sets hit points above the maximum back to it on view, for free.
- `village.php` sets the player's location to the village on view; `news.php` expires old news on view; `home.php`
  caches the online count in a setting. All use server values only.
- The gypsy's seance commentary section, once shown, stays usable for the rest of the session through the shared
  commentary helper, as any shown section does.
- The Graveyard's view pages (`op=enter`, `question`, `resurrection`, `haunt`, `haunt2`, `haunt3`, `restore`) reset the player's `drunkeness` to 0
  through the bundled Drinks `header-graveyard` hook, as 1.1.2 did (merge gate findings, 2026-10-23).

## Tests

- `tests/tooling/test_route_inventory.py` (static): the source scan must match this inventory exactly, every row has
  a status and evidence, and the counts table adds up. Shown failing for a new page (`zz_newpage.php`), a new op
  (`gypsy.php?op=newop`) and a dropped row (`stats.php?op=referers`), each restored after.
- `test_mercenary_camp_hire_and_heal_authority_http`: GET confirm changes nothing; CSRF 403; repeat and stale forms
  409; short gold and gems; a URL `cost` ignored (the form shows and charges the server price); repricing between
  the form and the POST 409; quotes, a backslash and UTF-8 in the location and the companion name; a late write
  failure rolls back, and a fresh form then succeeds.
- `test_healer_potion_and_companion_authority_http`: the same for potions (sizes 100% to 10% only; others 400) and
  the companion heal (a URL `compcost` ignored), plus the return target.
- `test_gypsy_seance_authority_http`: the same for the paid seance; `op=talk` without payment is 403; a superuser
  with commentary moderation enters without paying, as in 1.1.2.
- `test_list_hall_of_fame_and_news_bound_requests_http`: quotes, a backslash, SQL text and UTF-8 in the list search
  find exactly the right warrior; an over-long or invalid UTF-8 name, an unknown `op` or `subop` and a malformed `page`
  answer 400; paging on the list, the HoF and the news still answers 200; nothing changes.
- `test_mercenary_companions_fight_and_malformed_companions_http` (existing): its hire step now confirms with the
  GET and posts the form. No assertion was removed or weakened.

## Before the fix

The new HTTP tests against the `c00f2d1` pages (with only the tests changed):

| Test | Failure |
| --- | --- |
| camp | `Fatal error` (database operation failed) for a quote in the location, in the unbound listing |
| healer | `healer.php?op=buy&pct=55` answered 200, not 400 |
| gypsy | `op=talk` answered 200 without payment, not 403 |
| list, HoF, news | the UTF-8 and quoted searches did not find the warrior; malformed requests answered 200, not 400 |

Guard reverts on the fixed code, one at a time:

| Revert | Result |
| --- | --- |
| R1: 1.1.2 camp (GET hire), only the listing bound | FAIL: no hire form, the GET acted |
| R2: camp heal price taken from the URL | FAIL: the form showed `(1 Gold)`, not `(159 Gold)` |
| R3: healer companion price taken from the URL | FAIL: the form showed `(1 Gold)`, not `(159 Gold)` |
| R4: healer potion size unchecked | FAIL: `pct=55` answered 200, not 400 |
| R5: gypsy payment not checked on `op=talk` | FAIL: 200 without payment, not 403 |
| R6: camp price recheck under lock removed | OK: the form context already binds the price; the lock recheck is defense in depth |
| R7: camp price bound neither in the context nor under lock | FAIL: a repriced companion was hired at the new price |

## Local verification

Supporting evidence only; CI is the acceptance. PHP 8.4 (the setup-php build) with a disposable MySQL 8.4 per shard:

- All four shards through `scripts/tooling-shards.py --shards 4`, each after a clean `composer test`: shard 1 OK (48
  tests, 1084 s), shard 2 OK (44, 1141 s), shard 3 OK (54, 1096 s), shard 4 OK (46, 1208 s); 189 of 189 discovered
  tests assigned. PHPUnit OK (205 tests, 139387 assertions) on each.
- PHP lint of every changed file; PHPStan `phpstan.neon` and `phpstan-new.neon`: no errors.
- `composer validate --strict`, `composer audit`: valid, no advisories.
- Historical verifier PASS (417 files, 11 commits); project validator PASS; `git diff --check` clean.

## CI failure on `593578e`, 2026-10-22 (kept on record)

Modern core 39822309470 on `593578e`: every job passed except engineering (8.5, mysql:8.4) / http (4), which ran 15
tests in 318 s and failed `test_forest_specialty_post_authority_and_rollback` (spec `TS`, level `5`) at
`self.assertEqual(200,request('village.php')[0])`: `AssertionError: 200 != 302`. Baseline integrity 39822309107
passed. The run (17:24 to 17:30Z) was not near a game-day boundary. This run is not acceptance for rescan task 1.

Reproduction on PHP 8.5 / MySQL 8.4 (supporting evidence only):

- Shard 4 through `scripts/tooling-shards.py` twice, and the shard 4 order up to the failing test three times: all
  passed. The player entered the test at level 1, experience 0, `seenmaster` 0, alive, with the day current.
- A probe that repeats the test's own `prepare()`, specialty POST and `village.php` visit hit the failure: 3 of 800
  Backstab (TS 5) rounds, none of 300 rounds at DA 1, MP 5 and TS 3. The 302's `Location` was `shades.php`. At that
  moment WebPlayer had `alive` 0, `hitpoints` 0, level 10, experience 0, `seenmaster` 0, `badguy` empty, and the round's
  page read: "Thieving Kender hits you for 15425 points of damage! ... You may begin fighting again tomorrow."

Root cause: a fixture gap, not a product defect and not MySQL-specific. `rolldamage()` takes the player's defense roll
from `bell_rand(0, defense x defmod)`, whose 1.1.2 curve runs from -0.716599 to 1.712549 of the range, and the
creature's hit is its attack roll minus that defense roll. A negative defense roll therefore becomes a hit of up to
0.716599 x defense x defmod. The fixture gave the player defense 10000 and 10000 hit points; Backstab sets defmod 3,
so a round can deal up to about 21500 (roughly 3 rounds in 1000 deal 10000 or more). The player dies, the round is
an ordinary forest defeat, and `village.php` correctly redirects a dead player to `shades.php`. Only TS 5 raises
defmod in this test, which is why its earlier subtests passed. The failure is random: it is not tied to the shard
order, the experience, `seenmaster` or the database; the commit's new tests only changed which run drew it.
`lib/bell_rand.php` and `rolldamage()` match the historical tag except for the PHP 8 iterator and the PvP loop cap.

Fix: the test's `prepare()` now pins defense 1000, which keeps the largest possible inverted hit at about 2150, far
under the 10000 hit points, with the reason in a comment. The assertion is unchanged: `village.php` must answer 200
and the state must not change. No product code changed; the 1.1.2 combat math is kept.

Other fixtures that visit `village.php` after combat were checked against the same bound. The skeleton companion
case (`test_darkarts_companion_business_state_http`: defense 10000, 10000 hit points, Dark Arts level 1, defmod 1)
can lose at most about 7170 in its one round and stays alive. The other high-defense fixtures (the dragon, Fairy
and PvP bounty cases) do not visit `village.php` after the fight, use a seeded roll, or expect a defeat. None
shares the gap.

Local result with the fix (supporting evidence only): the probe ran 1000 Backstab rounds with no death; shard 4
passed on MySQL 8.4 (46 tests, 878 s) and on MariaDB 11.4 (46 tests, 864 s), each after PHPUnit OK (205 tests).
Static: `test_route_inventory`, `test_tooling_shards`, the historical verifier, the project validator and
`git diff --check` pass.

## Rescan task 1 accepted through `aea4608`, 2026-10-22

Rescan task 1 (`593578e`) is accepted through `aea4608`, its first accepted descendant, which changes only the forest
specialty fixture described above. `593578e`'s own run, Modern core 39822309470, failed (engineering (8.5, mysql:8.4) /
http (4)) and stays on record as a failure; it is not acceptance.

On `aea4608` (`aea46084430feb92d432cc99b3ccc8bbf0b1ac03`), checked through the GitHub API job by job:

| Run | Job | Conclusion |
| --- | --- | --- |
| Modern core 39841362118 | engineering (8.4, mariadb:11.4) / checks | success |
| | engineering (8.4, mariadb:11.4) / http (1) | success |
| | engineering (8.4, mariadb:11.4) / http (2) | success |
| | engineering (8.4, mariadb:11.4) / http (3) | success |
| | engineering (8.4, mariadb:11.4) / http (4) | success |
| | engineering (8.4, mariadb:11.4) / result | success |
| | engineering (8.5, mysql:8.4) / checks | success |
| | engineering (8.5, mysql:8.4) / http (1) | success |
| | engineering (8.5, mysql:8.4) / http (2) | success |
| | engineering (8.5, mysql:8.4) / http (3) | success |
| | engineering (8.5, mysql:8.4) / http (4) | success |
| | engineering (8.5, mysql:8.4) / result | success |
| Baseline integrity 39841362038 | provenance | success |

This closes what task 1 closed: the mercenary camp hire and heal (its Final rescan line), the healer's potions and
companion healing, the gypsy's paid seance, and the bound read-only pages (`list.php`, `hof.php`, `news.php`, the mail
read page).

## Final rescan task 2, 2026-10-22 (candidate)

The twelve OPEN entries handed over above are closed in `RESCAN-TASK2-20261022.md`: five state-changing routes are
CLOSED (`badword.php` writes, `referers.php?op=rebuild`, `superuser.php?op=newsdelete`, `translatortool.php?op=save`,
`untranslated.php?op=list|step2`) and seven are READ-ONLY with their request values bound and output escaped (`bio.php`,
`gamelog.php`, `referers.php`, `superuser.php?op=keepalive`, `translatortool.php` and its list, `untranslated.php`). The
keepalive stays a GET and the referer expiry stays on view; both write server values only (decisions in the evidence
document). Counts: CLOSED 87, DISABLED 9, READ-ONLY 69, OPEN 0, total 165.

`test_rescan_task2_entries_have_their_evidence` (static) checks that each of the twelve has its status, cites the
evidence document and names an HTTP test that exists. Against the task 1 inventory it fails: every entry is OPEN.

New gap found (on the Final rescan list): `common.php`'s referer tracking writes the visitor's `Referer` host and the
request path into `referers.site` (50 characters) and `referers.dest` (255) unchecked; under strict SQL a longer value
fails the page. Not a route of its own; it runs on every page.

## Final rescan task 2 accepted, 2026-10-23

Task 2 is accepted through `107ce87`, the first accepted descendant of its candidate `623ca49`: Modern core
39929029453 and Baseline integrity 39929029457 succeeded. `623ca49`'s own run, Modern core 39868186035, failed on
MariaDB (the referer list's 1.1.2 loop counter) and stays on record. The twelve entries above stand as recorded.

## Final rescan task 3, 2026-10-23 (candidate)

One new entry: `user.php?op=repair`, the user editor's repair path for an account locked out by stored state
(`RESCAN-TASK3-20261023.md`), CLOSED. Counts: CLOSED 88, DISABLED 9, READ-ONLY 69, OPEN 0, total 166.

The SQL sweep in the same document ties each value it bound to its routes: `village.php` and every other page that shows
commentary (`comscroll`), `motd.php` (`newcount`), `hof.php` (the translated "Unknown"), and the shared libraries behind
many routes (the game log, the module API, the PvP list, the title lookup). Each of those entries keeps its status; their
request values are now bound. `common.php`'s referer tracking (not a route of its own) fits its values to the columns.

## Merge gate findings, 2026-10-23

The merge gate verification (`PHASE3-MERGE-GATE-20261023.md`) found two wrong rows; both are corrected above.

- `pvp.php` covered `act=attack`, the PvP entry, under a READ-ONLY row. The entry now has its own CLOSED row, and
  `tests/tooling/test_route_inventory.py` checks the `act` values `pvp.php` reads (`ENTRY_KEYS`): without the row the
  test fails (`pvp.php act: ['attack'] != []`).
- `graveyard.php?op=enter|question` said "no" change, and the haunt and restore rows named only their protected
  actions, but those five views reset `drunkeness` through the Drinks header hook. Decided: kept as 1.1.2 behavior,
  like the referer expiry and the keepalive (one bound write of a fixed value, repeating it gains nothing, it only
  lowers a value, changing it would change gameplay). `op=enter` and `op=question` are now separate rows.

Counts: CLOSED 89, DISABLED 9, READ-ONLY 70, OPEN 0, total 168.

## License and dead weight, 2026-10-24

Maintenance named by Jim (`UNNECESSARY-FILES-20261024.md`, "License and dead weight"). Seven rows are removed with their
files; the features stay disabled and stay at `historical-source-1.1.2`. A request for any of these files now finds no
file (404 from the web server), and `tests/tooling/test_disabled_endpoints.py::test_removed_disabled_features_are_not_found`
checks GET and POST against a plain file server. No shipped file links them
(`test_no_shipped_file_links_a_removed_file`).

Removed entries (status before, and why):

- `logdnet.php` and `logdnet.php?op=list` (DISABLED, 410): LoGDnet stays disabled; `home.php`'s "LoGD Net" link to
  `op=list` is removed with them.
- `payment.php` (DISABLED, 410): PayPal intake stays disabled.
- `rawsql.php` (DISABLED, 410): the SQL/PHP console stays disabled; `superuser.php`'s "Run Raw SQL" link is removed
  with it.
- `source.php` (DISABLED, 410): the source viewer stays disabled; the "View PHP Source" link now opens the configured
  public source (`sourceurl`).
- `paylog.php` (READ-ONLY) and `paylog.php?op=process` (CLOSED): the payment log can never show a new payment while
  payments are disabled; its links in `superuser.php` and `donators.php` are removed.

`images/logdnet.php` (410) is removed too; it was not a top-level page, so it had no row. `donators.php?op=add1|add2`
keeps its row: a transaction credit now returns to `donators.php` instead of the removed payment log.

Counts: CLOSED 88, DISABLED 4, READ-ONLY 69, OPEN 0, total 161.

## Dead weight, round 2, 2026-10-24

Maintenance named by Jim (`UNNECESSARY-FILES-20261024.md`, "Dead weight, round 2"). The 62 top-level pages are
unchanged.

- `create.php?op=forgot|val` is now `create.php?op=val`: 1.1.2's password recovery (`op=forgot`, 410) is removed with
  `home.php`'s "Forgotten Password" link, and `create.php` refuses it as an unknown op (400). Password resets stay an
  admin action in the user editor. `op=val`, the old email validation link, still answers 410 and keeps its row.
- `installer.php?op=trycreate|confirm_overwrite` (DISABLED, 403) is removed: the historical installer stages that linked
  those ops are removed. `installer.php` keeps its row and still answers 403 to any request.
- `common.php`'s "Game Installer" and "Installer (Admins only!)" links to `installer.php` are removed; the two pages
  name the command-line installer in plain text instead.

`test_route_inventory.py::test_no_page_links_a_missing_or_disabled_page` is new: no nav entry, link, form action or
redirect in a shipped file (or a skin) points at a page that does not exist, or at an entry this inventory lists as
DISABLED (each of which says 403, 404 or 410). Before this change it found 19 such links: `common.php` (4, to
`installer.php`), `home.php` (1, to `create.php?op=forgot`) and the removed installer stages (14, to `installer.php`).
Three 1.1.2 links to optional pages 1.1.2 never shipped are recorded in the test and listed for Jim, not removed
(`superuser.php`'s Loot Editor and `village.php`'s Pavilion, shown only if their file exists, and `village.php`'s
hidden `retitle.php` nav).

Counts: CLOSED 88, DISABLED 3, READ-ONLY 69, OPEN 0, total 160.

## The 1.1.2 skins removed, 2026-11-05

Phase 5 task 15 (`PHASE5-TASK15-REMOVE-SKINS-20261105.md`). No entry point is added or removed. `home.php` no longer
changes anything (its skin chooser and the `template` cookie it set are removed; its row above says so), and
`prefs.php?op=save` no longer sets the cookie. `test_route_inventory.py`'s dead-link scan reads the one template,
`templates/resurrection.htm`, in place of the 18 skins (`test_the_link_scan_reads_the_one_template`).

## Web maintenance, 2026-11-06

Phase 6 task 5a (`PHASE6-TASK5A-SERVICES-WEBCRON-20261106.md`). One top-level page is added, `webcron.php` (63 here, with
`common.php` and `battle.php`; `EntryGuardTest` now counts 63 entry points, the two commands included), and Game Settings
gains its web maintenance section: `configuration.php?op=webcron` (READ-ONLY, the status) and
`configuration.php?op=webcron_on|webcron_off|webcron_new` (CLOSED, POST with CSRF). `cron.php` keeps its row: a web
request still gets 404. `installer.php` still answers 403.

Counts: CLOSED 90, DISABLED 3, READ-ONLY 70, OPEN 0, total 163.

## Web setup page, 2026-11-06

Phase 6 task 5b (`PHASE6-TASK5B-SETUP-PAGE-20261106.md`). One top-level page is added, `setup.php` (64 here, with
`common.php` and `battle.php`; `EntryGuardTest` now counts 64 entry points, the two commands included). It has no `op`:
its steps are a POST field `step` (token, verify, install, maintenance, upgrade, continue), each checked against the
mode, the session's grant and the CSRF token, and its row covers them. The host's token file `resurrection-setup.php`
and failure counter `resurrection-setup-failures.php` are not pages: each starts with a line that answers an empty 404,
and both are in `.gitignore`. `installer.php` still answers 403 and `cron.php` 404.

Counts: CLOSED 91, DISABLED 3, READ-ONLY 70, OPEN 0, total 164.

## Account mail, 2026-11-12

Phase 6 task 13a (`PHASE6-TASK13A-20261112.md`). One top-level page is added, `account.php` (65 here, with `common.php`
and `battle.php`; `EntryGuardTest` now counts 65 entry points, the two commands included): its bare row (the fixed 400
page for every other request), `op=open` and `op=confirm` (CLOSED). Game Settings gains its Account mail section:
`configuration.php?op=accountmail` (READ-ONLY, the status) and
`configuration.php?op=accountmail_test|accountmail_on|accountmail_off` (CLOSED, POST with CSRF and an action token).

Counts: CLOSED 94, DISABLED 3, READ-ONLY 72, OPEN 0, total 169.

## Password recovery, 2026-11-12

Phase 6 task 13b (`PHASE6-TASK13B-20261112.md`). `account.php` gains `op=forgot` and `op=reset` (CLOSED), and
`op=open` accepts a recovery link while account mail is on. Game Settings' Account mail section gains the staff switch:
`configuration.php?op=accountmail_staff_on|accountmail_staff_off` (CLOSED, POST with CSRF and an action token). The
sign-in page (`home.php`) links to `account.php?op=forgot` only while account mail is on; no page is added.

Counts: CLOSED 97, DISABLED 3, READ-ONLY 72, OPEN 0, total 172.

## Email verification and address change, 2026-11-13

Phase 6 task 13c (`PHASE6-TASK13C-20261113.md`). `account.php` gains `op=resend` (CLOSED), and `op=open` and
`op=confirm` take a verify or email change link while account mail is on. Preferences gains
`prefs.php?op=verifyemail|changeemail|dismissverify` (CLOSED, POST with CSRF; the first two with an action token), and
`prefs.php?op=save` no longer carries the address. `create.php?op=create` and `login.php` gain the pending sign-up
rules; no page is added.

Counts: CLOSED 101, DISABLED 3, READ-ONLY 72, OPEN 0, total 176.

## Game Settings confirmation, 2026-12-02

Maintenance task 11 (`MAINT11-20261202.md`). Game Settings gains its confirmation page: a save that changes one of the
ten settings marked Asks first saves nothing and shows each change and what it will do, and the page's Confirm and
Cancel post to `configuration.php?op=confirm` (CLOSED, POST with CSRF and a one-use action token bound to the stored
settings and the values sent). No page is added.

Counts: CLOSED 103, DISABLED 3, READ-ONLY 72, OPEN 0, total 178.

## Game Settings saves only what changed, 2026-12-02

Maintenance task 12 (`MAINT12-20261202.md`). `configuration.php?op=save` and `op=confirm` keep their status: a save of
Game Settings compares what was sent with what the form showed, kept in the session with the form's one-use action
token, and stores and logs only what changed; the confirmation carries only those changes. No page or op is added.

Counts: CLOSED 103, DISABLED 3, READ-ONLY 72, OPEN 0, total 178.

## Staff home dashboard and Staff chat, 2026-12-03

Maintenance task 14 (`MAINT14-20261203.md`). Staff home (`superuser.php`) becomes a dashboard and stays READ-ONLY: its
health tiles, counts and game log lines only read what the game already stores. The Grotto's flavour text and the staff
chat move to their own page, `superuser.php?op=chat` (CLOSED: commentary through the shared helper, the same section
and posting rules as before).

Counts: CLOSED 104, DISABLED 3, READ-ONLY 72, OPEN 0, total 179.

## World, the content editors, 2026-12-03

Maintenance task 16 (`MAINT16-20261203.md`). The World pages become staff lists and keep their statuses, addresses,
ops, fields and checks; the creature levels and the weapon and armor dragon kills become filters on the page at the same
addresses. Nasty words gains `badword.php?op=find` (READ-ONLY: a POST with CSRF that writes nothing, as `op=test`). A
quick ban whose reason was emptied is refused on `moderate.php`. No other page or op is added.

Counts: CLOSED 104, DISABLED 3, READ-ONLY 73, OPEN 0, total 180.

## Game and Records, 2026-12-03

Maintenance task 17 (`MAINT17-20261203.md`). Modules, the Game log, Stats, Referring sites and Untranslated texts become
staff lists and keep their statuses, addresses, ops, fields and checks; Modules opens on the installed modules, its
categories and its modules not installed a filter on the page; the Game log's categories, find and date range, and
Stats' three views, are filters on the page at the addresses they had. The Game log runs outside forced navigation, as
`untranslated.php` does: it only reads, and its filters are a GET form and GET links. `modules.php?op=uninstall` is
listed on its own (its question page names what is lost; the op was always there, handled with the other single-module
ops). The translator's T links switch adds `superuser.php?op=tlinks` and `untranslated.php?op=tlinks` (CLOSED: a POST
that sets only the session's switch).

Counts: CLOSED 107, DISABLED 3, READ-ONLY 73, OPEN 0, total 183.

## Robots.txt and the sitemap, 2026-12-19

Maintenance task 25 adds two public, read-only entries without ops. The server rewrites the two paths internally
(`HOST-GUIDE.md`, section 3). Both read only `serverurl` and start no session. There are now 107 CLOSED, 3 DISABLED,
75 READ-ONLY and 0 OPEN entries, 185 in all.

## Deimos' Haberdashery, 2026-12-19

Maintenance task 26 (`MAINT26-20261219.md`) admits Deimos' Haberdashery from the module archive, the 25th bundled module,
and adds its row: `runmodule.php?module=haberdasher` with `op=buy|bought|upgrade|upgraded|listing` (CLOSED: the two
purchases are POSTs with CSRF and a one-use action token, in one transaction; the other ops only show). There are now
108 CLOSED, 3 DISABLED, 75 READ-ONLY and 0 OPEN entries, 186 in all.

## Multiple Cities, 2026-12-20

Maintenance task 28 (`MAINT28-20261220.md`) admits Multiple Cities from the module archive, the 26th bundled module,
installed off, and adds its row: `runmodule.php?module=cities` with `op=travel|continue|fight|run|specialty|faq`
(CLOSED: setting out, going on and each round of the road's fight are POSTs with CSRF and a one-use action token, in one
transaction; a GET only shows). There are now 109 CLOSED, 3 DISABLED, 75 READ-ONLY and 0 OPEN entries, 187 in all.

## Thornquill's Gallery, 2026-12-20

Maintenance task 31 (`MAINT31-20261220.md`) adds Thornquill's Gallery, the first module Phoenix 2:33 LLC built for the
game, the 27th bundled module, on by default, and its row: `runmodule.php?module=gallery` with
`op=rolls|proclaim|wall|paint|leave` (CLOSED: buying a title, and buying or hanging a portrait, are POSTs with CSRF and a
one-use action token, in one transaction; the other ops only show). There are now 110 CLOSED, 3 DISABLED, 75 READ-ONLY
and 0 OPEN entries, 188 in all.

Maintenance task 32 (`MAINT32-20261220.md`) adds the gallery's profile page: `profile` and `saveprofile` join the player's
row above, and the staff's `profiles|block|unblock|clearlinks` is a row of its own (CLOSED). There are now 111 CLOSED, 3
DISABLED, 75 READ-ONLY and 0 OPEN entries, 189 in all.

## The chat feed, 2026-12-21

Maintenance task 37 (`MAINT37-20261221.md`) adds one top-level page, `chatfeed.php` (68 here, with `common.php` and
`battle.php`), and its row (READ-ONLY: it answers a section's new comments as JSON to the script on the page that showed
them, and keeps only the time of its last answer in the session). There are now 111 CLOSED, 3 DISABLED, 76 READ-ONLY and
0 OPEN entries, 190 in all.

## The Crier's Board, 2026-12-21

Maintenance task 39 (`MAINT39-20261221.md`) adds The Crier's Board, the second module built for the game, the 28th
bundled module, installed off, and its row: `runmodule.php?module=criersboard` with `op=post|reply|delete|notices|leave`
(CLOSED: pinning a notice or a reply, and deleting one's own, are POSTs with CSRF and a one-use action token; the other
ops only show). There are now 112 CLOSED, 3 DISABLED, 76 READ-ONLY and 0 OPEN entries, 191 in all.

Maintenance task 40 (`MAINT40-20261221.md`) adds follows to it: `follow`, `unfollow`, `following`, `replies` and `bio` join
the board's row above (CLOSED: following and unfollowing are POSTs with CSRF and a one-use action token). The counts are
unchanged: 112 CLOSED, 3 DISABLED, 76 READ-ONLY and 0 OPEN entries, 191 in all.

Maintenance task 41 (`MAINT41-20261221.md`) adds reports, blocks and removal by staff: `report`, `block`, `unblock` and
`blocked` join the board's row above, and the staff's page and its audit have a row of their own (CLOSED: every change is
a POST with CSRF and a one-use action token). `moderate.php` gains links to them and no op. There are now 113 CLOSED,
3 DISABLED, 76 READ-ONLY and 0 OPEN entries, 192 in all.

## The Lodge's Book, 2026-12-26

Maintenance task 87 (`MAINT87-20261226.md`) adds The Lodge's Book, the third module built for the game, the 29th bundled
module, on by default, and two rows: `runmodule.php?module=lodgebook` with `op=name|buy|nights` (CLOSED: a name and ten nights
are bought by POSTs with CSRF and a one-use action token, in one transaction; `name` only shows), and with `op=names|clear` for
the staff (CLOSED). `inn.php?op=room` takes `pay=3`, a night paid for ahead. There are now 116 CLOSED, 3 DISABLED, 76 READ-ONLY
and 0 OPEN entries, 195 in all.

## The petition's answer, 2026-12-27

Maintenance task 71 (`MAINT71-20261227.md`) adds one row: `petition.php?op=sent` (READ-ONLY), the page a sent petition answers
with. There are now 116 CLOSED, 3 DISABLED, 77 READ-ONLY and 0 OPEN entries, 196 in all.

## The front address and the sitemap, 2026-12-28

Maintenance task 88 (`MAINT88-20261228.md`) adds no entry. `index.php` answers with the home page itself for its own two
addresses, the game's folder and `index.php`, and starts no session home does not start; the sitemap reads `allowcreation`
beside `serverurl`, and still starts none. There are 116 CLOSED, 3 DISABLED, 77 READ-ONLY and 0 OPEN entries, 196 in all, as
before.

## Settings in ten pages, 2026-12-28

Maintenance task 78 (`MAINT78-20261228.md`) adds one row: `configuration.php?op=find` (READ-ONLY), a POST with CSRF that changes nothing. `configuration.php`
takes `group`, `set` and `find`; `op=save` and `op=confirm` take the group they save. An op, a group and a setting there is not are refused on
the small page. There are now 116 CLOSED, 3 DISABLED, 78 READ-ONLY and 0 OPEN entries, 197 in all.

## Collecting texts, 2026-12-31

Maintenance task 91 (`MAINT91-20261231.md`) adds one row: `untranslated.php?op=collect` (CLOSED: a POST with CSRF and a one-use action token, for staff with both
flags). There are now 117 CLOSED, 3 DISABLED, 79 READ-ONLY and 0 OPEN entries, 199 in all.

## The same post in every chat, 2027-01-01

Maintenance task 96 (`MAINT96-20270101.md`) adds no entry. Every page with a talk takes the presses on its posts (like, reply, follow, block, report, take down) at the address
its box posts to, `comment=1`, in `addcommentary()` (POST with CSRF; a reply with a one-use token), so their rows stand. `chatfeed.php` takes a like and
`bio.php` an Unblock, both by POST with CSRF, and are CLOSED now. There are now 119 CLOSED, 3 DISABLED, 77 READ-ONLY and 0 OPEN entries, 199 in all.

## The feed, 2027-01-01

Maintenance task 97 (`MAINT97-20270101.md`) adds one top-level page, `feed.php` (69 here, with `common.php` and `battle.php`), and its two rows (CLOSED). `bio.php` is a paper where the
feed leads to it, and `chatfeed.php` takes the feed's questions, by POST with CSRF. There are now 121 CLOSED, 3 DISABLED, 77 READ-ONLY and 0 OPEN entries, 201 in all.

## A player's page, 2027-01-01

Maintenance task 98 (`MAINT98-20270101.md`) adds no top-level page. `bio.php` is a paper from everywhere, and its row says what its presses do; `bio.php?op=edit` is new (CLOSED). The staff's page of mottos and links
is `bios.php`'s: `op=mottos` (READ-ONLY) and its three acts (CLOSED) take the place of the gallery's row. There are now 122 CLOSED, 3 DISABLED, 78 READ-ONLY and 0 OPEN entries, 203 in all.

## The staff's side, 2027-01-01

Maintenance task 99 (`MAINT99-20270101.md`) adds no top-level page. `moderate.php` is one page with four tabs: Reported (no op), `op=said`, `op=pages` and `op=audit`, and has three presses more,
`op=takedown`, `op=keep` and `op=write`. `bios.php` leads to `op=pages` and has no op left: its four rows are one (READ-ONLY). A post's dots open a page that asks a moderator why, at the address the
place's box posts to, as the other presses there do, so those rows stand. There are now 121 CLOSED, 3 DISABLED, 80 READ-ONLY and 0 OPEN entries, 204 in all.

## The old board goes, 2027-01-02

Maintenance task 101 (`MAINT101-20270102.md`) takes The Crier's Board's module out, and its two rows with it. Its addresses are answered as those of every module that isn't there:
`runmodule.php` says that the module is no longer active, in the game's frame, with a way back into the game (`test_old_board_http.py::test_an_old_address_of_the_board_says_that_it_is_gone`). The feed (`feed.php`), a player's
page (`bio.php`) and Moderation (`moderate.php`) have their rows above. There are now 119 CLOSED, 3 DISABLED, 80 READ-ONLY and 0 OPEN entries, 202 in all.
