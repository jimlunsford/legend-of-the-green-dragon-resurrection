# Resurrection UI design spec

The design contract every UI change builds to: written for Phase 5, and kept current since. One dark fantasy UI replaces
all 1.1.2 skins (`PHASE5-TASK1-DIRECTION-20261030.md`); from Phase 5 task 15 it is the only template, and the skins and
skin selection are gone (see "One template" under Components). The plan and the order of work are in
`PHASE5-UI-PLAN-20261030.md`.

Values marked **approved** are the ones Jim approved in the mockups on 2026-10-30. Use them exactly. Phase 5 task 3
(2026-10-30) corrected the values that had drifted from the approved mockup: the radii, the page title, the story text,
the key badge, the bars, the column gutter, the UI text size and the frame's measurements. Each is marked "mockup" below,
with the value task 1 or 2 had set; the reasons are in `PHASE5-TASK3-TEMPLATE-20261030.md`. Values marked
**set here** were chosen in Phase 5 task 1 to complete the system; a later task may tune them, and records the change
here when it does. Changing an approved value needs Jim. The frame of a signed-in player's page (its order, the way out,
the picture's size, the tab bar's icons, the strip and the character panel's label icons) is approved by Jim on
2026-12-22 (maintenance task 47); each rule it changed says so, with the old value beside it. The small page (a refusal,
logging out) and the asking card are approved by Jim on 2026-12-22, the done note and the answer on 2026-12-23
(maintenance task 48), marked the same way. Signing up, its refusal and the signed-out small page are approved by Jim on
2026-12-22 (maintenance task 50), marked the same way. The pages a mailed link opens are approved by Jim on 2026-12-22
and 2026-12-23 (maintenance task 50b), marked the same way. The first day, every new day and the card's sides on a phone
are approved by Jim on 2026-12-22 (maintenance task 51), marked the same way. The fight page (maintenance task 52) and the
forest's page, a win, a loss and a flight (maintenance task 53) are approved by Jim on 2026-12-22, marked the same way. The
healer's page, the training yard, a master beaten and a loss to one are approved by Jim on 2026-12-22, and the healed page on
2026-12-23 (maintenance task 54), marked the same way. The village's map, its square and the small pictures of the places are
approved by Jim on 2026-12-22 (maintenance task 56), marked the same way. The shops' card and row, the page after a purchase,
the question before a sale or a trade and the four shop pages are approved by Jim on 2026-12-22 (maintenance task 58), marked
the same way. The bank, Send Gold, the loan and Dag are approved by Jim on 2026-12-22, and the bank after a press and who gets
the gold on 2026-12-23 (maintenance task 59), marked the same way. The inn, the barkeep, the elixirs and a room are approved
by Jim on 2026-12-22, and the bar after a drink on 2026-12-23 (maintenance task 60), marked the same way. The Dark Horse
Tavern, the old man and his three games, the barman and a way out that is a press are approved by Jim on 2026-12-22
(maintenance task 65), marked the same way. Preferences, a refused password there and the question before a character is deleted
are approved by Jim on 2026-12-22 (maintenance task 73), marked the same way. The parts of the staff's pages, Staff Home, the staff chat,
the Game Log, Numbers and Referring Sites are approved by Jim on 2026-12-22 (maintenance task 74), marked the same way. Everything Said (Moderation until task 99),
the Crier's Board's two pages and the moderator's part of a clan's page are approved by
Jim on 2026-12-22 (maintenance task 76), marked the same way; the one Moderation with its four tabs, the box that asks why and the page from a post's dots on 2027-01-01
(maintenance task 99). Modules, a module's settings, Web Maintenance, its address shown once and
Account Mail are approved by Jim on 2026-12-22 (maintenance task 78b), marked the same way. Creatures, one creature, Masters, one master,
Weapons, one weapon and the question before a delete are approved by Jim on 2026-12-22, and a list after a save and a refused form on
2026-12-23 (maintenance task 80), marked the same way. Mounts, one mount and one drink, and by them Companions, one companion and Drinks,
are approved by Jim on 2026-12-22 (maintenance task 81), marked the same way. Titles, Taunts and Rude Words, and by them one title and one
taunt, are approved by Jim on 2026-12-22 (maintenance task 82), marked the same way. A message, a poll, Bounties, Texts to Translate and One
Text are approved by Jim on 2026-12-22 (maintenance task 82b), marked the same way.

`assets/ui/tokens.css` holds every value below as a CSS custom property, and styles every color code class
(Phase 5 task 2). `tests/tooling/test_ui_tokens.py` keeps the file and this spec equal: it reads the tables below
(every row whose first cell is a `--token`, and the color code table), and checks contrast.

## Palette (approved)

| Token | Value | Use | Text |
|---|---|---|---|
| `--ground` | `#12100D` | Page background | no |
| `--header` | `#17140F` | Header bar, footer, phone tab bar | no |
| `--panel` | `#1B1814` | Nav, content and character panels. The reference color for text contrast | no |
| `--raised` | `#24201A` | Stat tiles, table heading rows (labels only; task 9: inputs `--panel`, buttons unfilled) | no |
| `--track` | `#2C2720` | Empty part of a bar (HP, XP) | no |
| `--border` | `#3A3329` | Panel and row borders (decorative) | no |
| `--input-border` | `#6E6452` | Input, button and key-badge outlines | no |
| `--text` | `#ECE4D4` | Body text | yes |
| `--muted` | `#A99F8D` | Labels, secondary text, the footer | yes |
| `--accent` | `#D9A84E` | Ember gold: primary action fill, links, focus ring, key badges | yes |
| `--accent-hover` | `#F0C46E` | Hover and pressed state of the accent | yes |
| `--health` | `#7FB069` | The player's HP bar and healing | yes |
| `--foe` | `#C9553D` | Enemies' HP bars and foe markers | no |
| `--damage` | `#E8826A` | Damage numbers and damage text | yes |
| `--magic` | `#8FB8D9` | Magic, buffs, specialty effects | yes |
| `--narrative` | `#9CCB8A` | Narrative green: story highlights | yes |

"Text" marks the tokens used for text. Each clears 4.5:1 on `--panel` and on `--raised` (WCAG 2.x ratio):

| Token | On panel | On raised |
|---|---|---|
| `text` | 13.99 | 12.81 |
| `muted` | 6.76 | 6.19 |
| `accent` | 8.14 | 7.45 |
| `accent-hover` | 10.80 | 9.89 |
| `health` | 7.00 | 6.41 |
| `damage` | 6.60 | 6.04 |
| `magic` | 8.44 | 7.73 |
| `narrative` | 9.54 | 8.73 |

Text on an accent fill (`--ground` on `--accent`): 8.74. No approved value had to change to pass on `--raised`.

Not for text:

- `--foe` is 4.08:1 on the panel, under 4.5. Jim confirmed on 2026-10-30: bars, fills and markers only (3.42:1
  against `--track`, which clears the 3:1 non-text rule). Text about damage uses `--damage`.
- `--input-border` was `#4A4235` (1.79:1). Jim's decision, 2026-10-30: `#6E6452`, so input, button and key-badge
  outlines clear the 3:1 non-text rule against the panel they sit on (3.04:1; 2.78:1 against their own `--raised`
  fill, which is the inside of the control, not its surroundings).
- `--border` stays `#3A3329` (1.42:1): panel and row borders are decorative, never the only sign of a control.
- **Inputs and outlined controls never sit on a `--raised` fill** (Jim, 2026-10-30, task 3). `--input-border` is
  3.04:1 against `--panel` but 2.78:1 against `--raised`, so a control is placed on `--panel`, `--header` or `--ground`
  (all darker, so the outline clears 3:1), never on a stat tile, a hovered row or another raised surface. Table rows
  therefore use no `--raised` fill: striped rows alternate `--panel` and `--header`. The one exception (task 9) is a
  table's heading row (`trhead`), which holds labels only, never a control.

## Type (approved)

Both families are SIL Open Font License. The woff2 files are self-hosted with their OFL texts (Phase 5 task 2). The
game makes no third-party font or CDN request. The fonts went modern in maintenance task 35: Inter for everything read
and tapped, Manrope for titles and names, the art and the colors carrying the fantasy (Jim, 2026-12-19, maintenance
task 35). Cinzel, Alegreya and Alegreya Sans left the game.

| Family | Weights | Use |
|---|---|---|
| Manrope | 600, 700 | Titles, character and creature names, section labels, uppercase tracked labels (nav group headings, stat labels) |
| Inter | 400, 500, 700, 400 italic | Story text (the page content `output()` produces), commentary, MoTD bodies, navigation, stats, forms, buttons, tables and the footer, with tabular figures for numbers in bars, tiles and panels |

The files: `assets/fonts/<family>/`, woff2 only, latin and latin-ext subsets, each family's `OFL.txt` beside them;
`assets/ui/fonts.css` holds the `@font-face` rules (relative URLs, `font-display: swap`). Sources, versions and
checksums: `THIRD-PARTY-LICENSES.md`.

Three tokens keep the roles, though two now name the same family (the roles may be set apart later). Fallback stacks
(set here) and weights, as tokens:

| Token | Value |
|---|---|
| `--font-display` | `'Manrope', system-ui, -apple-system, 'Segoe UI', sans-serif` |
| `--font-story` | `'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif` |
| `--font-ui` | `'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif` |
| `--weight-display` | `600` |
| `--weight-display-bold` | `700` |
| `--weight-story` | `400` |
| `--weight-story-medium` | `500` |
| `--weight-ui` | `400` |
| `--weight-ui-medium` | `500` |
| `--weight-ui-bold` | `700` |

Scale (set here). Text never goes below 13px:

| Token | Value | Use |
|---|---|---|
| `--size-body` | `19px` | Story text (Inter), desktop (mockup; was 16px) |
| `--leading-body` | `1.65` | Its line height (mockup; was 1.55) |
| `--size-body-phone` | `17px` | Story text on a phone (mockup) |
| `--leading-body-phone` | `1.6` | Its line height on a phone (mockup) |
| `--size-ui` | `16px` | UI text (Inter), the page's base size (mockup; was 15px) |
| `--leading-ui` | `1.4` | Its line height |
| `--size-small` | `13px` | Footer, key badges |
| `--size-title` | `34px` | Page title, Manrope 700, desktop (mockup; was 26px) |
| `--size-title-phone` | `24px` | Page title on a phone (mockup) |
| `--tracking-title` | `0.03em` | Page title letter spacing (mockup) |
| `--size-heading` | `18px` | Section heading, Manrope 700 |
| `--size-label` | `13px` | Uppercase labels, Manrope 600 (task 1 said 12px, which broke the 13px floor; task 2 set 13px) |
| `--tracking-label` | `0.12em` | Their letter spacing |
| `--tracking-nav-heading` | `0.16em` | Nav group headings: Manrope 700, `--size-label`, uppercase, `--muted` (mockup) |
| `--size-wordmark` | `22px` | Header wordmark "Legend of the Green Dragon", Manrope 700, `--text` (mockup) |
| `--tracking-wordmark` | `0.06em` | Its letter spacing (mockup) |
| `--size-wordmark-sub` | `13px` | "RESURRECTION" under it, Manrope 600, uppercase, `--accent` (mockup) |
| `--tracking-wordmark-sub` | `0.2em` | Its letter spacing (mockup) |
| `--size-panel-name` | `20px` | The character's name in the character panel, Manrope 700, `--text` (mockup, task 7) |
| `--size-panel-sub` | `14px` | The line under it, "Level 7 Elf · Mystical Powers", `--muted` (mockup, task 7) |
| `--size-tile-value` | `18px` | A stat tile's value, Inter 700, `--text` (mockup, task 7) |
| `--size-phone-name` | `17px` | The character's name in the phone header, Manrope 700, one line (mockup, task 8) |

## Color codes (approved values, plus the rest set here)

The LoGD color codes keep their characters and meanings. `appoencode()` (`lib/output.php`) still turns each into a
`<span class='…'>`; only the CSS values change. The new template is a standards-mode page (`<!DOCTYPE html>`), where
class selectors are case-sensitive: the CSS must use the exact class names `appoencode()` writes (for example
`colBlueViolet`, which several 1.1.2 skins spelled `colblueviolet` and only matched in quirks mode).

Every value clears 4.5:1 on `--panel` and on `--raised`.

**The quieter palette** (Jim, 2026-10-30, Phase 5 task 4): same codes, same meanings, lower saturation, pulled toward
parchment. Jim approved the 17 values marked "approved (Jim, task 4)". The other 24 codes were retuned by the same rule
(`PHASE5-TASK4-HEADER-FOOTER-20261030.md`, "The palette"): saturation scaled by 0.5 for cool hues and 0.8 for warm
ones (red to yellow), lightness up 0.02, hue nudged a few degrees toward parchment, then adjusted where needed so each
code stays distinct from every other (CIE76 distance 5 or more; only Jim's `` `4 `` and `` `$ `` pair sits closer, at
4.66). `tests/tooling/test_ui_tokens.py` pins Jim's values and checks the rule, the distances and the contrast.

| Code | Class | Value | On panel | On raised | Source |
|---|---|---|---|---|---|
| `` `1 `` | `colDkBlue` | `#8FA3C4` | 6.91 | 6.33 | approved (Jim, task 4) |
| `` `! `` | `colLtBlue` | `#A9B8D4` | 8.84 | 8.09 | approved (Jim, task 4) |
| `` `2 `` | `colDkGreen` | `#86A877` | 6.64 | 6.08 | approved (Jim, task 4) |
| `` `@ `` | `colLtGreen` | `#9CCB8A` | 9.54 | 8.73 | approved (Jim, task 4: unchanged) |
| `` `3 `` | `colDkCyan` | `#7FAAA3` | 6.89 | 6.31 | approved (Jim, task 4) |
| `` `# `` | `colLtCyan` | `#A3C4BE` | 9.43 | 8.64 | approved (Jim, task 4) |
| `` `4 `` | `colDkRed` | `#D9775E` | 5.69 | 5.21 | approved (Jim, task 4) |
| `` `$ `` | `colLtRed` | `#E8826A` | 6.60 | 6.04 | approved (Jim, task 4: unchanged) |
| `` `5 `` | `colDkMagenta` | `#B49AB8` | 6.95 | 6.37 | approved (Jim, task 4) |
| `` `% `` | `colLtMagenta` | `#CDB0C2` | 8.91 | 8.16 | approved (Jim, task 4) |
| `` `6 `` | `colDkYellow` | `#C9B47A` | 8.67 | 7.94 | approved (Jim, task 4) |
| `` `^ `` | `colLtYellow` | `#E3CF9A` | 11.50 | 10.53 | approved (Jim, task 4) |
| `` `7 `` | `colDkWhite` | `#C9C0AE` | 9.80 | 8.97 | approved (Jim, task 4) |
| `` `& `` | `colLtWhite` | `#F4EEE2` | 15.31 | 14.02 | approved (Jim, task 4: unchanged) |
| `` `) `` | `colLtBlack` | `#9A917F` | 5.67 | 5.19 | approved (Jim, task 4) |
| `` `q `` | `colDkOrange` | `#C4936A` | 6.51 | 5.96 | approved (Jim, task 4) |
| `` `Q `` | `colLtOrange` | `#DDA878` | 8.38 | 7.67 | approved (Jim, task 4) |
| `` `~ `` | `colBlack` | `#938E85` | 5.43 | 4.97 | set here (task 4: quieted by the rule). Black is unreadable on a dark panel, so a dark legible warm grey, darker than `` `7 `` and `` `) `` |
| `` `e `` | `colDkRust` | `#B7938C` | 6.37 | 5.84 | set here (task 4: quieted by the rule) |
| `` `E `` | `colLtRust` | `#D2B0A8` | 8.86 | 8.11 | set here (task 4: quieted by the rule) |
| `` `g `` | `colXLtGreen` | `#C4D8BC` | 11.70 | 10.72 | set here (task 4: quieted by the rule) |
| `` `G `` | `colXLtGreen` | `#C4D8BC` | 11.70 | 10.72 | set here (task 4: quieted by the rule; same class as `` `g ``, as in 1.1.2) |
| `` `j `` | `colMdGrey` | `#D9D4CC` | 11.99 | 10.98 | set here (task 4: quieted by the rule) |
| `` `J `` | `colMdBlue` | `#A4ADD0` | 7.97 | 7.30 | set here (task 4: quieted by the rule) |
| `` `k `` | `colaquamarine` | `#A8CFC0` | 10.40 | 9.53 | set here (task 4: quieted by the rule) |
| `` `K `` | `coldarkseagreen` | `#ABBAA9` | 8.70 | 7.97 | set here (task 4: quieted by the rule) |
| `` `l `` | `colDkLinkBlue` | `#8FABC0` | 7.37 | 6.75 | set here (task 4: quieted by the rule) |
| `` `L `` | `colLtLinkBlue` | `#A2C2D7` | 9.46 | 8.66 | set here (task 4: quieted by the rule) |
| `` `m `` | `colwheat` | `#E8DBC2` | 12.92 | 11.83 | set here (task 4: quieted by the rule) |
| `` `M `` | `coltan` | `#C6B49D` | 8.77 | 8.03 | set here (task 4: quieted by the rule) |
| `` `p `` | `collightsalmon` | `#E3B198` | 9.27 | 8.49 | set here (task 4: quieted by the rule) |
| `` `P `` | `colsalmon` | `#DD9E8E` | 7.88 | 7.22 | set here (task 4: quieted by the rule) |
| `` `R `` | `colRose` | `#E0CDDC` | 11.74 | 10.75 | set here (task 4: quieted by the rule) |
| `` `T `` | `colDkBrown` | `#A69178` | 5.85 | 5.35 | set here (task 4: quieted by the rule) |
| `` `t `` | `colLtBrown` | `#DDCAA2` | 10.99 | 10.06 | set here (task 4: quieted by the rule) |
| `` `V `` | `colBlueViolet` | `#B9A8D3` | 8.09 | 7.41 | set here (task 4: quieted by the rule) |
| `` `v `` | `coliceviolet` | `#C7CCE0` | 11.07 | 10.14 | set here (task 4: quieted by the rule) |
| `` `x `` | `colburlywood` | `#D5BD9E` | 9.77 | 8.95 | set here (task 4: quieted by the rule) |
| `` `X `` | `colbeige` | `#ECE8D3` | 14.36 | 13.15 | set here (task 4: quieted by the rule) |
| `` `y `` | `colkhaki` | `#E1D7A9` | 12.21 | 11.18 | set here (task 4: quieted by the rule) |
| `` `Y `` | `coldarkkhaki` | `#B9B182` | 8.15 | 7.46 | set here (task 4: quieted by the rule) |

That is every color code `appoencode()` knows (41 characters, 40 classes). Its other codes are not colors and keep
their meaning: `` `n `` line break, `` `0 `` end color, `` `b `` bold, `` `i `` italic, `` `h `` emphasis, `` `c ``
centered block, `` `> `` and `` `< `` floated blocks, `` `w `` the player's weapon name, a doubled backtick prints one backtick, and
`` `H `` the hotkey highlight, which the new UI draws as a key badge (below).

## Layout (approved)

**Header** (`--header`, 1px `--border` bottom, padding `--space-header-y` by `--space-side`): the wordmark at the left
("Legend of the Green Dragon" over "RESURRECTION"); at the right the mail, MoTD and petition controls (see Components,
"Header controls"). Staff pages have their own frame, the staff shell: see Components, "Staff screens".

**Frame** (mockup, task 3): the page is `--ground` with `--text` in Inter `--size-ui`. The columns sit in a
container at most `--width-container` wide, centered, with `--space-side` padding (`--space-side-phone` on a phone)
and `--space-gutter` between columns. The content column holds the page title (Manrope 700, `--size-title`, tracking
`--tracking-title`) and below it the page in a `--panel` card (1px `--border`, `--radius-panel`, padding
`--space-card-y` by `--space-card-x`, `--space-card-phone` on a phone; on a signed-in player's page a phone's card has
`--space-card-phone-player` at its sides, approved by Jim on 2026-12-22, maintenance task 51, `--space-card-phone`
before, and what reaches the card's edge follows it; signed-out, staff and operator pages and popups keep theirs), set
as story text (Inter `--size-body`,
`--leading-body`). Nav rows are 44px high with `--radius-control` and `--text` (see Components, "Navigation"). The character
panel's sections sit in `--panel` cards with `--space-panel` padding. Links are `--accent`, hover `--accent-hover`.

**Desktop**, three columns:

| Column | Width | Holds |
|---|---|---|
| Nav, left | 220 to 280px (`flex: 1 1 220px`) | Nav groups |
| Content, center | the rest (`flex: 999 1 560px`, `min-width: 0`) | The page title, then the content card with the scene banner across its top |
| Character, right | 260 to 320px (`flex: 1 1 260px`) | Portrait, HP and XP bars, stat tiles, equipment, buffs |

The columns wrap when the window is too narrow for all three, and below `--breakpoint-stack` each takes the full
width, with no sideways scroll.

**A signed-in player's page** (approved by Jim on 2026-12-22, maintenance task 47; not a staff page, a popup or an
operator page, and not a signed-out page, which all keep the frame above and below). The page is in the order it is
read in, at every width, and that is the order of its source: the title with the way out beside it, the picture, the
menu, the story, the character panel, More, the footer. So a screen reader and the Tab key meet it as the eye does.
(Before: the menu came first in the source, and the stylesheet showed it after the story to 900px.) "Skip to content"
lands on the story, past the menu (before: on the main part, title included). `page_footer()` moves what the template
has between `{navstart}` and `{navend}` to `{pagemenu}`, inside `<main>`, and gives the main part the classes
`rz-main-player` and, with a menu, `rz-main-menu`.

- **Above `--breakpoint-stack`.** With a menu, `<main>` is a grid of two columns, `--width-nav-min` and the rest,
  `--space-gutter` apart, its rows `auto auto 1fr`. The menu spans every row of the first column and starts at the top;
  the last row takes what a long menu needs, so no gap opens under the title. The picture and the story are one card in
  two parts. The character panel stands at the right from 1152px, as before, and from 901px on a page with no menu,
  always: the panel and the strip go by the same media queries, never by whether the panel fits, and the story gives up
  the few pixels a browser's own scrollbar takes (maintenance task 48; before: the panel wrapped under the page where it
  did not fit, so with a 15px scrollbar a page with a menu showed neither from 1152 to 1166px, and one without neither
  from 901 to 922px, or from 901 to 907px with no scrollbar). Exactly one of the two shows at every width above the
  phone's.
- **From 601 to 900px.** The picture, the menu and the story are three cards, 16px apart. The menu keeps its rows, in
  two columns (before: one).
- **At 600px and below.** The menu keeps its tiles; the cards are 12px apart. A list too wide for the screen scrolls inside
  the story's card (before: the whole page scrolled sideways); the warrior list and the Hall of Fame, which did, are rows that fit
  since maintenance task 57.
- **At 900px and below, a page that opens with an answer the player goes on from** shows its menu under the story, in place
  of over it, and keeps the source's order; the picture and the story are one card (approved by Jim on 2026-12-22 and
  2026-12-23, maintenance task 54; `rz-main-answer`, `resurrection_answer_opens()` in `lib/what_happened.php`). It is a page
  that opens with a win, and one that opens with what the healer just did (before: a win in the forest alone, at 600px and
  below, since maintenance task 53, so from 601 to 900px its menu pushed the fighters down 213 pixels when the fight ended,
  and after a heal the searches began at 851 pixels on a phone, under the tab bar). Above 900px nothing moves.
- **A page with no menu** (a fight, or a page whose only link is its way out) has no menu column, as before. The village is
  one since maintenance task 56 (approved by Jim on 2026-12-22; before: a menu column of five groups): its menu is a map in
  the story's card (Components, "The village's map"), so the character panel is beside it from 901px and the strip shows from
  601 to 900px. So are the stables and the Mercenary Camp since maintenance task 58 (approved by Jim on 2026-12-22; before: a
  menu column of their rows), unless a module adds a link.

**Phone** (set here: below 900px the columns stack; below 600px the phone chrome takes over; Phase 5 task 8). Signed out,
the columns stack content first: the page title, scene, story and forms, then the page's navs, then the character panel,
then the More section, then the footer. The order is the stylesheet's (`order` below `--breakpoint-stack`); the page's
source keeps the desktop order, nav column first, with the skip link. (Signed in too until maintenance task 47: above.) Signed out, a page with a way out keeps its title and that control in one row (maintenance task 49: above). Below `--breakpoint-phone` the signed-in header
is the compact phone header, the navs are tiles, and a bottom tab bar (`--header`) has up to four tabs: Go, Feed,
Character, More (Feed since maintenance task 97, where Talk stood; their order approved by Jim on 2026-12-22, maintenance task 47; before: Go, Character, Talk, More; Jim, 2026-10-31: in-page anchors, never links to other pages, which still holds for all but Feed, whose page opens outside forced navigation; see Components, "Tab bar"). The mockup's
"Village" tab is not used: a fixed link to the village would break forced navigation in a fight, a shop or the
graveyard. Between `--breakpoint-phone` and `--breakpoint-stack` (a tablet) the same stacking order with the desktop
header, the strip under it when signed in (see Components, "Strip"), nav rows and no tab bar. The page never scrolls sideways at 320px or wider; wide tables scroll inside their
own box.

**Home** (approved by Jim on 2026-12-22, maintenance task 49). The heading is "Welcome to Resurrection" (before: the tab
and the heading were both "Legend of the Green Dragon"); the tab is "Legend of the Green Dragon: Resurrection", named
apart from the heading by `resurrection_tab_title()`, on this page only. Every other page a visitor sees has its own title
and then the game's name in the tab, "Daily News | Legend of the Green Dragon: Resurrection" (maintenance task 88; before:
its own alone). The page is the game's front address too: the folder itself, and `index.php`. Under the picture, in this order:

- **The first lines** (`.rz-lead`, `--size-body`, `--size-body-phone` on a phone), shared with the invitation: "A free
  fantasy game you play in your browser. Fight in the forest, train under the masters, and get strong enough to slay the
  Green Dragon." (before: "Welcome to Legend of the Green Dragon, a browser based role playing game, based on Seth Able's
  Legend of the Red Dragon.").
- **The two ways in** (`.rz-ways`), side by side above `--breakpoint-phone` with a 1px `--border` between, one over the
  other at 600 and below (before: the village's facts, then the sign-in form; a new character was in the menu only).
  "New Here?": a sentence and the gold "Create a Character" (`.rz-button-big`, at least 52px, 18px); at 600 and below
  the button alone. With `requirevalidemail` the sentence asks for the confirmed address. With `allowcreation` off there
  is no button and "New characters can't be made right now." shows at every width, and "Create a character" leaves the
  menu too. "Already Playing?": the sign-in form, "Character name" then "Password" with "Log In" beside it, not gold
  (before: "Username" and "Password" side by side, a gold "Log in"). "Forgot your password?" as before.
- **What went wrong** with a sign-in or a session stands over the form in a box with a 1px `--damage` edge,
  `role="alert"` (before: a red bold line over the form). A full game shows its own message in the form's place: "Server
  Full!" once, in `--damage`, then "Please wait until some users have logged out." in `--text` (maintenance task 50;
  before: "Server full!" in red, the sentence in yellow, then "Server Full!" again).
- **The host's own text** (`loginbanner`), under the form in `--text` with its color codes, only when it is not the
  fresh install's default (before: always, centered, bold and white under everything).
- **What's in the Forest**: the counts, then six portraits with name and level, weakest first, six in a row, three at
  600 and below. Five creatures the host still has, then the Green Dragon. Pictures load lazily. There was none.
- **Right Now in** the village: the village's time, "Until next day" without seconds and the newest player with their
  portrait, the value 18px bold over what it is (`--muted`, 14px); two columns at 600 and below, an odd last one across.
  Each by its setting; with none, no section (before: three colored sentences above the form).
- **The menu**: "New Here?" (before: "New to LoGD?") and "About Resurrection" (before: "About LoGD"), and "Its Settings",
  as the page names itself (maintenance task 88; before: "Game Setup Info").

**A shared link** (maintenance task 88): a link to one of the public pages shows the page's title, its sentence and one picture,
`assets/brand/social-preview.png` (1280 x 640, "The Green Dragon on her hoard."). The pages and their sentences are in
`lib/public_pages.php`. An invitation's shows its own title, "Yeoman Rowan Invites You", with home's sentence. No page of the game
draws the picture.

**The invitation** (approved by Jim on 2026-12-22, maintenance task 49): `referral.php?r=` signed out. The title is
"Yeoman Rowan Invites You", or "Welcome to Resurrection" when `r` names nobody or a locked player; no picture; the first
lines; the player's portrait (48px, as the chat shows it, the unknown one for none), name and "Level 8 Human, 1 dragon
kill"; the gold "Create a Character" (as wide as the card at 600 and below) and "Look around first". No menu. Before:
the title "Welcome to Legend of the Green Dragon", the village picture, two sentences about the Legend of the Red Dragon
and a menu of "Create a character" and "Login Page". With `allowcreation` off, "New characters can't be made right now."
stands in the button's place and "Look around first" stays (maintenance task 50; before: the button, to a page that
refused).

**Signing up** (approved by Jim on 2026-12-22, maintenance task 50): `create.php`. The title is "Create a Character"
(before: "Create A Character"). The menu keeps its one link, "Login". Under the picture, one column of fields to 440px
wide (`.rz-signup`), as wide as the card at 600 and below (before: a table of labels beside fields, above each other on a
phone):

- **The picture** is `--scene-height-player` (160px) tall, cropped near its top, on a desktop and a tablet; at 600 and
  below there is none, so that at 390 by 844 the whole form, its button included, is over the tab bar (before:
  `--scene-height`, `--scene-height-phone` on a phone).
- **A field**: its label over it, 16px bold in `--text`; its help under it (`.rz-help`), 14px in `--muted`, tied to it with
  `aria-describedby`; 6px between, 20px to the next (18px on a phone). "Character Name": "3 to 25 letters and numbers.
  Others see it." "Password": "At least 12 characters. A short sentence works." "Password, Again". "Email (Optional)",
  or "Email" while the game needs one: "The only way to reset a lost password." while account mail is on, "A link to
  confirm it is mailed there. You can log in once it's confirmed." while `requirevalidemail` is, nothing otherwise
  (before: "Character name:", "Password (12 to 72 bytes):", "Confirm password:", "Email:", no help).
- **Your Character Is**: Female and Male as two boxes side by side (`.rz-pick`), each at least 48px tall, the whole box the
  target, a 1px `--input-border` edge, `--accent` for the picked one. Neither is picked at first, and one has to be
  (before: two small choices, Male picked).
- **The button**, "Create Your Character": gold, as wide as the form, at least 52px, 18px (before: "Create your character",
  a gold button at the end of the last line). Under it the quiet link "Already have a character? Log in" (there was
  none).

**A refused sign-up** (approved by Jim on 2026-12-22, maintenance task 50; before: a page that said "Invalid account
details. Check the name, email, and matching passwords." and nothing else). The form again, what was typed in it but for
the passwords. Over it a box (`.rz-refused`, 1px `--damage` edge, `role="alert"`) that counts what is marked: "Your
character isn't made yet. Fix the two things marked below, and type the password again." Each marked field has a
`--damage` edge and `aria-invalid`, and its reason in the help's place (`.rz-why`, 14px, weight 500, `--damage`). A
refusal that no field explains (a module's, the limit's, one the game does not explain) is the box alone, in its own
words.

**The signed-out small page** (approved by Jim on 2026-12-22, maintenance task 50). The small page (Components) for a
visitor, in the game's own frame: a sentence and one wide button, no picture, no menu. A form of `login.php`, `create.php`
or `account.php` that is too old is "Not Now", "That form is too old to use. Nothing was sent." and "Try Again", to that
form's own page (before: the bare text "Invalid form submission."), and since maintenance task 50b a signed-in player's
form of `account.php` gets the same page (before: the bare text); the petition, the letter and the Message of the day
say the same as papers, with the way back each has, and since maintenance task 71 to a GET of the form's address too (before:
the bare text). On `create.php`: sign-up off ("New characters can't be made
right now.", "Home"), an old confirmation link ("This link is from an old version of the game. It doesn't work any more.",
"Log In"), an unknown page ("That page isn't here. Nothing was changed.", "Create a Character"), and a character made while
the game is full or not signed in ("Log In"), under "Create a Character" (before: a line of text over the picture). An
address still to be confirmed keeps its words, its picture and its menu, titled "Check Your Inbox" (before: that as a
second heading under "Create A Character").

**A signed-out page's way out** (approved by Jim on 2026-12-22, maintenance task 49; before: signed-out pages had none).
A signed-out page shows the way out beside its title only when it names one with `resurrection_way_out()` and has no
other link. It stands there at every width, and there is no menu. The invitation's is "Home", and so is every page of
`account.php` (maintenance task 50b).

**The first day and every new day** (approved by Jim on 2026-12-22, maintenance task 51): `newday.php`, drawn by
`lib/newday_page.php`. The frame is every player's page's. No page has a menu, so a phone has no Go tab. The story is in
`--text`; a color code stays on a name, a number or speech (before: whole lines in green, yellow, magenta and grey).

- **One press, one page.** A choice and a begun day answer with a redirect to `newday.php`, whose page shows what the
  press brought and shows it again on a reload (before: the answer was a page, and a reload was refused as an expired
  action). The last choice begins the day when one is due. A new player sees six pages from home to the village (before:
  nine).
- **Choose Your Race** (before: "A little history about yourself"). "Where do you recall growing up?" (`.rz-lead`), then a
  card a race (`.rz-choices`), two a row, one a row at 600 and below. A card (`--header`, 1px `--border`,
  `--radius-control`, 16px padding, 14px on a phone): the portrait 96px wide (76px on a phone) beside the name (22px) and
  what the race gives with its 20px icon, the race's own words at `--size-ui`, and "Choose Dwarf", as wide as the card,
  at its foot. (Before: the words of all four, each with a small button under it.) From 601 to 690px and from 901 to 975px, where
  the two columns are narrowest, 12px padding (before: 16px), the portrait 72px (before: 96px) and 10px beside it (before: 16px),
  and what the race gives at 15px, 6px from its icon (before: 16px, 8px), so that "defense" stands whole (maintenance task 89b;
  before: it broke inside).
- **Choose Your Specialty** (before: the same title as the race's). The words of the race just chosen stand on top in a box
  (`.rz-gained`), its last sentence in bold, beside the race's portrait at 48px (before: on a page of their own). "What do
  you recall doing as a child?", then a card a specialty, three a row, one a row at 600 and below: its icon at 44px, its
  name, its line, its four abilities, each with what it does (`.rz-skills`), and its button.
- **No module to choose from**: the same titles, 1.1.2's sentence and one wide gold "Continue" (before: "No Races
  Installed" and "No Specialties Installed", a small button).
- **Your First Day**, for a player with no dragon kill on day 1 (before: the page of any new day). The village's picture;
  what the character has, in one sentence; "Do These First", a numbered list (`.rz-first`: the number in a 32px `--accent`
  ring, what to do in bold, why under it); "Enter Degolburg" (the player's own village) with the quiet link "Read the New
  Player Primer" beside it (`.rz-daybar`); then the whole story.
- **A New Day Awaits** (before: "It is a new day!", a sentence and a small button). One wide gold button of two lines
  (`.rz-two`): "Begin Your Day" over "Your fights and hit points come back", or "You come back to life, with all your
  fights" for the dead. No key badge. Under it, with a letter unread, "While You Slept": the newest five subjects, each
  with the letter's icon at 40px, "and 3 more", and "The letters are in your mail." in `--muted` at 15px.
- **A New Day** (before: "It is a new day!"). The village's picture; the day's first lines (when the day ended a stored fight
  that couldn't go on, the last of them is "The fight you were in couldn't go on, so it's over.  Nobody won.", maintenance
  task 90; approved by Jim); a list (`.rz-today`), a row each
  with its 28px icon, the number at 22px bold, what it is, and why in `--muted` at 15px, under it on a phone: forest
  fights, hit points, the bank, special ability uses; "Go On to Degolburg", or "Go On" anywhere else, with "Read the Daily
  News" beside it where the way on is the village; then the words of the choice that began the day, if one did, and every
  other line the day printed. (Before: the lines alone, and
  "Continue" in the menu.)
- **A choice on a day already begun**: the specialty's name as the title, its words and one wide button on.
- **The small page after them**: a day already begun with nothing kept is "A New Day", "Your day has already begun." and
  one wide button (before: "Your normal New Day is already complete for this game day." and the menu's "Continue"). A
  refusal on `newday.php` is titled "Not Now" (before: "It is a new day!").

**The pages a mailed link opens** (approved by Jim on 2026-12-22 and 2026-12-23, maintenance task 50b): every page of
`account.php`. Each has one title, its own, in title case, and no other heading (before: sentence case, "Forgot your
password", with a second heading that repeated it; "Account" for an unusable link).

- **The way out** stands beside the title at every width, and there is no menu: "Home" (`home.php`) for a visitor,
  "Back to the Game" for a signed-in player, which is `badnav.php` and shows the page they left (before: "Login page" in
  a menu row, or "Return to the game", shown beside the title as "The game"). No page of `account.php` adds anywhere a
  signed-in player may go.
- **The words** are in `--text` (`.rz-lead`), a name or an address in bold; then a form or one gold button, at least
  52px. Above `--breakpoint-phone` the button is as wide as its words; at 600 and below it is as wide as the card
  (before: a small gold button, or only the menu's link).
- **The picture**: none at any width, and a signed-in player's card keeps its own edge (approved by Jim on 2026-12-22,
  maintenance task 51; before: none at 600 and below only, since maintenance task 50b, and one at every width until then).
- **A form** is one column to 640px, as wide as the card at 600 and below; a field's label over it, 16px bold, as
  sign-up's (before: a label beside its field).
- **Forgot Your Password?** (account mail on): "Character name or email address" and "Email Me a Link"; under it, in
  `--muted` at 15px: "If your account has an address you've confirmed, a link to choose a new password goes to it. No
  address, or no way into it? Ask the staff to reset your password." "Ask the staff" opens the petition as the header's
  Petition for Help does, and is 44px tall on a phone. (Before: two paragraphs, "Login or email address", "Send me a
  link".) After it is sent, **Check Your Mail**: the answer in its words. Account mail off: the sentence as before and a
  wide button, "Petition for Help".
- **Choose a New Password**: "For Rowan. It signs you out everywhere else.", "New password" with "At least 12
  characters. A short sentence works.", "The same again", and "Save the New Password". Refused, the form again with both
  fields empty, "Your password isn't changed yet. Fix what's marked below." over it (`.rz-refused`, `role="alert"`), and
  each problem at its field as sign-up shows it, in sign-up's words (before: one line, "A password has 12 to 72 bytes."
  or "The two passwords are not the same."). Then **Password Changed**: "Log in with your new password. Every other place
  you were logged in has been logged out, and a notice is on its way to your address." and "Log In" to `home.php`, the
  page a visitor's, a browser that was signed in included.
- **Confirm Your Email Address**: "Confirm rowan@example.com as the address of Rowan? Nothing changes until you press
  Confirm.", or for a change of address "Make rowan@example.com the address of Rowan? ..."; "Confirm". Then **Address
  Confirmed** or **Address Changed**: "rowan@example.com belongs to Rowan now. If you ever lose your password, a link
  goes there.", with "You can log in now." for an account that waited for it, or "A notice is on its way to the old
  address." when one is. **Confirm the Test Mail** and **Test Mail Confirmed** keep their sentences. After each, one
  button: "Log In" (`home.php`) for a visitor, "Back to the Game" for a signed-in player.
- **Confirm Your Email Address First**: "Rowan can log in once its email address is confirmed. Open the link in the
  mail sent when the account was made, and press Confirm on the page it shows." and "Send the Link Again". What came of
  sending it stands over that: a sent one with a plain `--input-border` edge (`.rz-account-said`, `role="status"`), a
  refused one with a `--damage` edge (`.rz-refused`, `role="alert"`) (before: both with an `--accent` edge).
- **Log Out First** (a link for another account than the one signed in): "This link is for another account than the one
  you're playing. Log out, then open the link from the mail again. Nothing has changed.", a "Log Out" button, the Log
  Out page's own form, and a quiet link "Keep playing as Rowan" (before: "Sign out first", with no way to sign out).
- **A link that cannot be used** (expired, used, unknown or refused for any reason, a missing grant, an unknown op): the
  small page, status 400, "Not Now", "This link has expired or was already used. Ask for a new one." and one button,
  "Home" or "Back to the Game" (before: a line of blue text under "Account" with a menu row).

**Footer** (`--header`, 1px `--border` top, `--muted` text at `--size-small`): at the left the original credit line (the copyright line and license block the template's
`{copyright}` tag carries, unaltered), the Credits link (`{credits}`, see Components), a Source link (the `sourceurl`
setting); at the right the version (`Resurrection\Version::display()`), the time to the next new day (`{newday}`,
task 4) and, for staff only, the page generation time and the query count (approved by Jim on 2026-12-22, maintenance
task 47: an account with the Grotto, `superuser & ~SU_DOESNT_GIVE_GROTTO`; before: everyone; `{pagegen}` stays in the
template, and a quiet page, `account.php`, shows it to no one); under them, on its own line, the attribution line (see Components).

Sizes, as tokens (column widths approved; the rest set here). CSS custom properties cannot be used inside a media
query, so the template writes the two breakpoints as literals equal to these tokens:

| Token | Value | Use |
|---|---|---|
| `--space-unit` | `4px` | Base spacing unit |
| `--width-container` | `1440px` | The frame's widest content, centered (mockup) |
| `--space-side` | `32px` | Side padding of the frame, the header and the footer (mockup) |
| `--space-side-phone` | `16px` | Side padding on a phone |
| `--space-gutter` | `24px` | Gutter between columns (mockup; was 16px) |
| `--space-header-y` | `14px` | Header bar padding, top and bottom (mockup) |
| `--space-card-y` | `32px` | Content card padding, top and bottom (mockup) |
| `--space-card-x` | `36px` | Content card padding, left and right (mockup) |
| `--space-card-phone` | `20px` | Content card padding on a phone (mockup) |
| `--space-card-phone-player` | `12px` | The same card's left and right padding on a phone, on a signed-in player's page (approved, Jim, 2026-12-22; maintenance task 51; `--space-card-phone` before) |
| `--space-panel` | `20px` | Character and nav panel padding (mockup; was 16px) |
| `--space-panel-phone` | `12px` | Panel padding on a phone |
| `--radius-panel` | `12px` | Panels and cards (mockup; was 6px) |
| `--radius-control` | `8px` | Buttons, inputs, nav rows, header controls (mockup; was 4px) |
| `--radius-badge` | `5px` | Key badges (mockup; was 3px) |
| `--radius-bar` | `999px` | Bars, fully rounded (mockup) |
| `--width-nav-min` | `220px` | Nav column, narrowest |
| `--width-nav-max` | `280px` | Nav column, widest |
| `--width-character-min` | `260px` | Character column, narrowest |
| `--width-character-max` | `320px` | Character column, widest |
| `--breakpoint-stack` | `900px` | Below it the columns stack |
| `--breakpoint-phone` | `600px` | Below it the phone chrome takes over |
| `--touch-target` | `44px` | Smallest touch target, both directions |
| `--button-height-fight` | `52px` | Fight and Run (approved by Jim on 2026-12-22, maintenance task 52; was 44px, as every button) |
| `--bar-height` | `8px` | HP and XP bars in the character panel (mockup; was 10px) |
| `--bar-height-fight` | `10px` | HP bars in a fight (mockup) |
| `--bar-height-compact` | `6px` | Bars in the phone's compact header |
| `--tab-height` | `52px` | A tab of the phone's bottom tab bar, the touch target's height (mockup, task 8) |
| `--nav-tile-height` | `48px` | A nav tile on a phone, at least (mockup, task 8) |
| `--key-badge-size` | `24px` | Key badge, a square (mockup; was 22px) |
| `--icon-size` | `24px` | Icon grid |
| `--icon-size-label` | `20px` | An icon beside a label in the character panel, the phone header and the strip (approved by Jim on 2026-12-22, maintenance task 47; was 16px, task 13) |
| `--icon-size-tab` | `22px` | The icon over a tab's word (approved by Jim on 2026-12-22, maintenance task 47; there was none) |
| `--scene-height` | `240px` | Scene banner height, signed out (Jim, task 5; signed in too until maintenance task 47) |
| `--scene-height-phone` | `150px` | Scene banner height on a phone, signed out (Jim, task 5; signed in too until maintenance task 47) |
| `--cover-height` | `188px` | The banner on a player's page (approved by Jim on 2027-01-01, maintenance task 98; there was none) |
| `--cover-height-phone` | `128px` | The same on a phone |
| `--scene-height-player` | `160px` | Scene banner height on a signed-in player's page (approved by Jim on 2026-12-22, maintenance task 47; was 240px) |
| `--scene-height-player-phone` | `96px` | The same on a phone (approved by Jim on 2026-12-22, maintenance task 47; was 150px) |
| `--scene-height-village-phone` | `72px` | The village's on a phone, close over its map (approved by Jim on 2026-12-22, maintenance task 56; was 96px) |
| `--scene-height-fight` | `104px` | The strip on a page with a fight (approved by Jim on 2026-12-22, maintenance task 52; was 160px; the Green Dragon's keeps that) |
| `--scene-height-fight-phone` | `64px` | The same on a phone (approved by Jim on 2026-12-22, maintenance task 52; was 96px); since maintenance task 53 also on a win's and a loss's page on any screen up to 700px high (was 104px) |
| `--portrait-width` | `64px` | The player's portrait in the character panel (Jim, task 5; the race's alone until maintenance task 57) |
| `--portrait-width-phone` | `44px` | The same in the phone header (Jim, task 5) |
| `--portrait-width-strip` | `36px` | The same in the strip (approved by Jim on 2026-12-22, maintenance task 47; there was no strip) |
| `--portrait-width-foe` | `72px` | A fighter's portrait on its card (approved by Jim on 2026-12-22, maintenance task 52; was 80px at every width, a foe's only, task 14) |
| `--portrait-width-foe-phone` | `56px` | The same to 720px wide (approved by Jim on 2026-12-22, maintenance task 52; was 80px) |
| `--portrait-width-foe-narrow` | `44px` | The same where the two columns are narrowest, from 601 to 690px and from 901 to 975px (maintenance task 89b; was 56px and 72px) |
| `--portrait-width-chat` | `36px` | A comment author's portrait in the commentary row (approved by Jim on 2026-12-22, maintenance task 55; `32px` until then, Jim, 2026-12-19, maintenance task 36) |
| `--portrait-width-row` | `44px` | A player's portrait in a list (approved by Jim on 2026-12-22, maintenance task 57; there was none) |
| `--portrait-width-person` | `132px` | The portrait on a player's page (approved by Jim on 2026-12-22, maintenance task 57; there was none) |
| `--portrait-width-person-phone` | `104px` | The same on a phone (approved by Jim on 2027-01-01, maintenance task 98; was 100px) |
| `--icon-stroke` | `1.8` | Icon stroke width |
| `--focus-ring-width` | `2px` | Focus ring |
| `--focus-ring-offset` | `2px` | Its offset |

## Components (approved)

- **Header controls** (Phase 5 task 4). Mail, MoTD and petition are ordinary links (`<a href>` to `mail.php`, `motd.php`,
  `petition.php`, in the same tab; approved by Jim on 2026-12-22, maintenance task 70; before: `target="_blank"`), written by `maillink()`, `motdlink()` and `petitionlink()` in
  `lib/pageparts.php`. Each is a 44px outlined control on the header fill: a line icon (24px grid, 1.8 stroke,
  `currentColor`; an envelope, a scroll, a question mark in a circle), its label, and a badge. Mail's badge is the
  unread count from `maillink_counts()` (none at zero); its `aria-label` and `title` are the full sentence ("Ye Olde
  Mail: 2 new, 1 old"). An unread MoTD item gives the MoTD control a dot badge and the `aria-label` "MoTD (unread)";
  the MoTD is never opened automatically. Highlighted controls (`hotmotd`) take an `--accent` outline and label. The
  badge is `--accent` with `--ground` text, `--size-small` bold, fully rounded. No width opens a window (before: on a
  desktop with a mouse a click opened 1.1.2's popup window, 550x300; anywhere else the link opened a new tab): each is
  a page of the game ("Papers"). On a page shown again by "Back to the Game" the count and the dot are the ones of that
  moment. Below
  `--breakpoint-phone` the labels are visually hidden (they stay as the accessible names) and the three controls are
  44px squares on one row, each badge on its corner.
- **Footer Credits link** (task 4). `{credits}`: a link to `about.php` only where following it is allowed: always for a
  visitor who is not signed in, and for a signed-in player only on a page that allows `about.php` as a nav (home,
  news), using that exact nav. Elsewhere (the village, a fight) it is left out, never a bad nav. The 1.1.2 credit line
  (`{copyright}`) is on every page regardless.
- **Next new day** (task 4). `{newday}`: "Next new day in 3h 13m", from `secondstonextgameday()`, plain text.
- **Attribution line** (Jim, 2026-10-30, task 4; its words since Jim's decision of 2026-12-20, maintenance task 34).
  "Resurrection: Copyright (c) 2026 Jim Lunsford. A Phoenix 2:33 LLC Project.", with "Jim Lunsford" linking to
  https://jimlunsford.com and "Phoenix 2:33 LLC" to https://phoenix233.com (plain links, `target="_blank"
  rel="noopener"`, nothing requested until clicked). Its own line (`<p class="rz-attribution">`) in the template's
  `footer` and `popupfoot`, after the 1.1.2 credit line and outside its element, so it never reads as authorship of the
  1.1.2 code; the same `--muted` color and `--size-small` size as that line. `CLAUDE.md`: no task removes, hides,
  shrinks or weakens it (the project's own rule for its tasks; for anyone else, `NOTICE` quotes section 4(d) of the
  license, which covers credit).
- **Character panel values** (Jim, 2026-10-30, task 4). Values are `--text`, bold, by default, not gold:
  `getcharstats()` wraps each value in `` `^ `` (`colLtYellow`), and the template's CSS, scoped to the character panel
  (`.rz-statvalue`, `.rz-statbuff`), reads that wrapper as `--text`. The bonus (`` `@ ``) and penalty (`` `$ ``) codes
  `charstats()` uses, and any other code in a value, keep their own colors. No PHP change.

- **Navigation** (Phase 5 task 6). The nav column is a `--panel` card (`navstart` and `navend` parts around `{navad}{nav}`)
  holding the nav groups. Each group has an uppercase Manrope heading (`addnavheader()`, `--muted`, `--size-label`,
  `--tracking-nav-heading`); help text (`addnav("text", "")`) is `--muted` at `--size-small`.
  - **Rows.** Each nav is a real link, a row at least `--touch-target` (44px) tall and the full width of the card,
    `--radius-control` (8px), `--text`: the key badge, a 10px gap, then the label, which wraps. Hover and keyboard
    focus darken the row to `--ground`; focus also keeps the focus ring. Never `--raised`: the badge outline is
    3.26:1 against `--ground` and 3.04:1 against `--panel`, but would be 2.78:1 against `--raised`. The key on the
    darkened row is 8.74:1 and the label 15.03:1.
  - **Key badge.** A `--key-badge-size` (24px) square, `--radius-badge` (5px), 1px `--input-border` outline, no fill of
    its own (the nav's background shows through), the key in `--accent`, Inter 700, `--size-small` (13px),
    shown uppercase. The badge is `aria-hidden`; the link carries `accesskey` and `aria-keyshortcuts` with the same key,
    so its accessible name is the label alone. A nav without a key keeps an empty badge space with no outline, so the
    labels line up. The label shows plain: no in-label highlight and no "(X) " prefix. `private_addnav()` decides
    the key exactly as 1.1.2 did and passes it to the `navitem` part as `{key}`. (Until task 15 a skin whose `navitem`
    part had no `{key}` got 1.1.2's in-label marking.)
  - **Hotkeys.** The page carries its key map as JSON data (`<script type="application/json" id="rz-keys">`) and loads
    the static `assets/ui/keys.js`: a key goes where its nav goes (a popup nav opens its popup window), except while
    typing in an input or a textarea, or with Alt or Ctrl held. No inline script. Every nav works without JavaScript.
    Since maintenance task 52 a form's button may have a key too ("A form's button and its key" below).
  - **No nav, no column.** A page with no nav item, heading or help text, and nothing in `{navad}` (a forest fight,
    whose actions are forms), has no nav column at all; the content takes its space. No empty card.
- **The way out** (approved by Jim on 2026-12-22, maintenance task 47; before: a row in its group like any other). The
  link a signed-in player's page already has for leaving, beside the page's title: a 44px (`--touch-target`) control in the
  main button's color (Jim's decision of 2026-12-31, maintenance task 94: `--accent` fill and border, `--ground` label, weight 700,
  `--accent-hover` on hover, as "Primary" under Buttons; before: outlined, 1px `--input-border` and 15px `--text`, no fill),
  `--radius-control`, 15px, a 22px chevron, then its label. Wherever it stands, on the staff's pages and the papers too, and a
  way out that is a press is the same. Size, place, chevron and label are as they were; no page gained a button, and above
  `--breakpoint-stack` a page with a menu keeps its row "Return to Degolburg" and no button beside the title.
  - **Which nav.** `src/Ui/WayOut.php` picks it from the page's own navs, before translation and after blocked navs are
    dropped: a nav whose English text, after its key, starts with "Return to" or "Back to", or is "Return whence you
    came". Of several, the nearest place wins: anything before the village (`village.php`, or the player's own location
    by name) and the Shades; of two equally near, the one added last. A page or a module can name another with
    `resurrection_way_out()`. The village, a fight and a new day have none.
  - **A way out that is a press** (approved by Jim on 2026-12-22, maintenance task 65; before: a way out was always a link).
    A nav named to `resurrection_nav_press()` that is also the way out is a form with a button beside the title, sent once,
    and stands and looks as the link does, in a host's older template and the safe frame too, with no script. Where the
    way out is also the menu's only row, the menu is not drawn for it.
  - **What it says.** The text without "Return to" or "Back to", its first letter capital ("The Forest"); "Return whence
    you came" is "Back". A translated text shows whole. Its accessible name is always the nav's full text.
  - **Where.** To `--breakpoint-stack` it is beside the title, and that one row is not in the menu, nor its heading when
    nothing else is under it (`rz-navout`). Above, it is only the menu's row. A page whose only link is its way out has
    no menu at any width: it stands beside the title at every width and keeps its key.
  - **In the menu** every way out comes last, under the heading "Leave"; a heading left empty goes. The keys are the
    ones each link had: they are assigned in the page's own order, then the rows move. It is one nav: the same address
    and one entry in the allowed navs.
- **Your own page** (maintenance task 94, Jim's test of `1.2.0-rc.1`; before: a player had no plain way there). The
  player's portrait and their name in the character panel, the strip and the phone's header are the link to `bio.php`. No new
  button and no new words.
  - **Made in code** (`resurrection_own_page_link()`, `lib/pageparts.php`) round what the template's part is given, so a
    host's own copy of the template and the safe frame have it. The name (`.rz-me`) is the link a keyboard and a screen reader
    meet; the portrait's (`.rz-me-portrait`) is a second one to the same place, `aria-hidden` and out of the tab order. The
    name keeps its colors, underlined on hover and on focus. On a phone the name's link is 44px high and takes no more room
    than the name did.
  - **The address** is `bio.php?char=<the player>`, which needs no entry in the allowed navs since the page is a paper (maintenance task 98; before:
    allowed, with `&ret=` and where the page's way out leads). From the feed it ends in `&from=feed` and under the Message of the Day in `&from=motd`.
  - **Where**: every page a player is signed in on, a fight, an event, Mail, a paper and the feed among them (maintenance task 98; before: only where the
    way out was a link, never in a fight, an event or a new day, on a page whose way out was a press or on a paper). Not on their own page, and not on the pages
    that are never kept or always the same (`RESURRECTION_NO_KEPT_PAGE`, `RESURRECTION_QUIET_FOOTER`).
- **The village's map** (approved by Jim on 2026-12-22, maintenance task 56; before: a menu column with the groups City Gates,
  Blades Boulevard, Market Street, Tavern Street, Info and Other). `lib/village_map.php`. The menu of `village.php` is a
  `<nav class="rz-map" id="rz-map">`, labelled as the menu is, the first thing in the card, under the picture. It is made of
  the page's own navs: the page asks for a map (`resurrection_village_map()`), `buildnavs()` builds each nav once and in its
  place and hands it over with the heading it stands under, and a part made last prints it. So each link keeps its key, its
  address, its entry in the pages a player may open, its translation, its colors and its blocks. The markup is code's, not the
  template's: a host's older template and the safe frame have the map too. In its order:
  - **The Forest**, the gold button across the whole width (`.rz-next-ways`): "The Forest" over "60 forest fights left today"
    ("1 forest fight left today", "No forest fights left today"). Where the forest is blocked there is no button.
  - **The places** (`ul.rz-places`), each one a tile that is one link (`a.rz-place`): its small picture ("Small pictures of the
    places" under Art) with the key's badge on its lower left corner (`--header` behind it), the link's own name whole (15px,
    500), and what the place is for (`--size-small`, `--muted`); `--header` in a 1px `--border`, `--radius-control`,
    `--accent` on hover and focus. Travel, the healer, weapons, armor, the bank, the training, the inn, the stables, Slay Other
    Players, the camp, the clan halls, the gypsy, the gallery, the haberdashery, the lodge, the gardens, the rock, each when its
    link is there; then every other link of a module's in the order it was added. A link whose page has no small picture is a
    plain tile, its name alone (`.rz-place-plain`). Five a row from 1152px, four from 601 to 1151px, three at 600px and below, 12px
    apart, 8px on a phone. On a phone neither the badges nor the lines show, and the names (14px, 13px to 360px) stand in the
    middle. From 601 to 690px and from 901 to 975px, where four tiles are narrowest, the names are 14px, 5px from the left edge, so
    that no word is broken.
  - **What a place is for**: "Get your wounds seen to", "Buy a weapon", "Buy armor", "Keep your gold safe", "Challenge your
    master" (at level 15, where no master is left: "Nothing left but memories"), "Drinks, gossip, a room" (without the drinks
    module: "Gossip and a room"), "Buy a mount", "Find them asleep", "Hire a companion", "Join or start a clan" (a member: "Meet
    your clan"), "Talk to the dead", "Buy a portrait", "Buy a hat", "Spend your points" (to a player with no point, "See how to get
    in": maintenance task 66; before: "Spend your points" for both; to one who gets in with no point left to spend, "See what
    points buy": approved by Jim on 2026-12-25, maintenance task 87b; before: "Spend your points"), "Stroll and talk", "Just a rock.
    Probably."; on Travel the free trips left as the character panel counts them. In the `village` namespace.
  - **The quiet links** (`ul.rz-also`, their border `--border`): Daily News, The Crier's Board, List Warriors, Hall o' Fame, New
    Player Help (before: "F.A.Q. (newbies start here)"), Preferences, then a module's others under the Info and Other headings,
    whatever a village calls them; last, across a phone's width, "Log Out and Sleep in the Fields" (before: "Quit to the
    fields"). Where a host has translated a link's old words and not the new ones, the old ones' translation shows.
  - **The staff's links**, a group of their own under those with their heading ("Superuser", as the card's other headings).
  - **A module's lines** of text and raw HTML, as they are. What a module puts in `{navad}` still has the menu column, and a
    module's link back to somewhere stands beside the title, as on every page.
  - The names of the streets are not shown; the code keeps them, for the modules that add their links under them.
  - **The first screen.** At 390 by 844 the gold button and the first twelve places are whole above the tabs, which begin at 791
    pixels (the twelfth ends at 744); at 1280 by 650 the gold button and the first row (it ends at 563).
- **In the square** (approved by Jim on 2026-12-22, maintenance task 56; before: the village's words, then the talk, over the
  whole width, each line in a color of its own). Under the map, after a 1px `--border` (`.rz-square`): from 601px the village's
  words at the left (`.rz-sight`, two parts of five, 17px) and the talk at the right, 32px apart; on a phone (16px) the words over
  the talk.
  - **The village's own page**, with `village.php`'s words, is "In the Square": the clock, what the `village-desc` hooks print, the
    newest player, the text. A village a module gave a text of its own (the capital's, the races') is "Around You", in the order
    it always had: the text, the clock, the `village-desc` hooks, the newest player.
  - Last in both the line that leads to the talk, with a period (before: a colon), not where the talk is closed; then what the
    `village` hooks print.
  - **Colors.** The words are in `--text`. In the text every color code goes; in the other lines the color the line begins with,
    wherever it comes back; the time and the name keep theirs, and what a module prints its own. A translation is looked up
    before the colors go.
  - A first line of the text that is the page's title word for word (the capital's) is not said again.
  - The talk is a place to talk (below): "Villagers Talking Nearby", with no short line.
  - **After an event** its text stands over the map, and there is no square: the line to the talk and the hooks' words stand over
    the talk, over the whole width. An event that is still going has its own links in a menu and no map.
- **A player in a list** (approved by Jim on 2026-12-22, maintenance task 57; before: a row of a table, a name with its numbers in
  columns, no portrait). `resurrection_player_row()` in `lib/player_row.php` makes every row, for these pages and later ones; the
  markup is code's, so a host's older template and the safe frame have it. `ul.rz-people` (`ol` in a ranking): two rows side by
  side from 601px, one at 600px and below, 8px apart. A row (`.rz-who`): `--header` in a 1px `--border`, `--radius-control`,
  10px 12px of padding (8px 10px on a phone), and in it, 14px apart (12px; to 8px where a row is narrow):
  - **The portrait** (`--portrait-width-row`, 44px, `alt` empty, loaded lazily): the one that player shows, asked as a comment asks
    it (`playerportrait` with their `acctid`), else their race's; the empty frame where there is none.
  - **The name** (Manrope 700, 17px) in `--text` with its own codes, its HTML escaped, and after it the clan's tag as a comment has
    it, over **one line** about them (`--muted`, 14px), its parts with a middle dot between, each kept in one piece where the
    line breaks. The two are one link to their page, at least 48px tall.
  - **What you can do**: an envelope (44px, a 1px `--border`, "Write to Page Maren" its label), a button, or a word in its place; under the words
    where the row is too narrow for both (92px for the words), as Attack is at 320 and just over 600 and 900 pixels wide.
    The row of the player who is looking says "You" and has none.
  - **The dead**: the portrait gray at .45, and the line says so in words. The unconscious are not gray.
  - **A figure after the name** (maintenance task 59, `.rz-chip`; there was none): Dag's bounty, 13px `--accent` in a 1px
    `--border` at `--radius-badge`.
  - **In a ranking** the number stands first (18px bold, `--muted`), and the player's own row has an `--accent` border besides "You".
  - Lines of words between lists (`.rz-people-note`) are in `--text`.
- **The warriors** (`list.php`, "List Warriors"; approved by Jim on 2026-12-22, maintenance task 57). The village's picture. The
  search (`.rz-find`: its label over the box, "Search" beside it, to 440px wide), what was searched for kept in the box; then the
  views (`.rz-views`, 44px each, the one that shows in `--accent`): "Online Now (8)", "My Clan (2)" for a clan's player,
  "Everyone (14)", each with its true count (before: "Currently Online" and "Online Clan Members" in the menu, a count over
  the first alone). A row's line: "Level 15 Dwarf" and the place; "in the Shades" or "unconscious" in the place's stead (before: a
  column with Yes, No or Unconscious); in Everyone and after a search also "online now" or "last on: 5 days". The sex is on their
  page. My Clan says over its rows whom it holds, and has the quiet link "Clan Hall" under them for the living. Under Everyone
  "Previous 50", "Page 2 of 5" and "Next 50", each only where it leads somewhere (before: every page in the menu). A search or a view
  with nobody says so. No menu. Signed out: the views and the rows with no link, no envelope and no search, and "Login Screen"
  beside the title.
- **The Hall of Fame** (`hof.php`; approved by Jim on 2026-12-22, maintenance task 57). "Ranked by" and one list of the seven rankings,
  "Show" beside it: a form with GET whose addresses are the ones the menu's links had (before: nine links in the menu). The
  ranking's own line, then "You're **7th of 14**.", the number the list itself gives, or for gold, whose numbers are only near,
  "You're around **7th of 14**." (before: "You rank within around the top 50% in this listing."); nothing for a player who is not in it.
  A row's line: "12 dragon kills · Level 15 · Days: 30 · Best Days: 14"; "1,496 gold"; "Female · Elf"; "Level 8 Human"; "Level 8";
  "Best Days: 14"; a ranking that hid its number still does. Under the list "Previous 50" and "Next 50" where they lead somewhere, and
  "From the Bottom" or "From the Top" (before: "Best" and "Worst"). A name leads to that player's page, which leads back to this
  page of this ranking (before: no link).
- **The player fight's list** (`pvp.php`, "Slay Other Players", before: "PvP Combat!", which a fight keeps; and the bartender's list
  upstairs; approved by Jim on 2026-12-22, maintenance task 57). 1.1.2's line whole, in `--text`, the number in its own color.
  A row's line: "Level 10 Human · asleep in Degolburg". Attack is a button in the row that starts the fight, a form with a one-use
  token of its own (before: a link to a page with one button); "(Attacked too recently)" stands in its place, and with no fight left
  there is none and 1.1.2's line says why. A refused attack is the small page with 1.1.2's reason, when one is true, and the way back
  to the list.
- **A player's page** (`bio.php`; approved by Jim on 2026-12-22, maintenance task 57, and as a profile on 2027-01-01, maintenance task 98) has a section of its own, "A player's page", under the feed's.
- **Playing Now** (maintenance task 47), on every signed-out page: the names are in `--text` with their own codes (approved by Jim on
  2026-12-22, maintenance task 57; before: in yellow).
- **Strip** (approved by Jim on 2026-12-22, maintenance task 47; there was none). Under the header, a `--header` bar
  with a 1px `--border` under it, where the character panel is not beside the page: from 601 to 900px on every signed-in
  player's page, and from 901 to 1151px on a page with a menu; from 1152px, and from 901px on a page with no menu, the
  panel is beside the page by the same media queries (maintenance task 48; see Layout). It holds the player's own portrait, bought or their race's (approved by Jim on 2026-12-22, maintenance task 57; before: the race's) (`--portrait-width-strip`,
  36px), the name (Manrope 700, one line, cut with an ellipsis) over "Level 8 Human" (`--muted`, `--size-small`), the
  phone header's two bars, and turns, gold and gems, each its icon, its number in bold and its word. Dead: the Soul bar,
  and torments, favor and gems. To 900px a count shows its icon and number; the word stays for a screen reader. The
  values are the phone header's, from one function (`resurrection_character_summary()`). Never on a phone, a staff page,
  a popup, an operator page or signed out. New translated text: "%s gems". A bar is never narrower than its label and its
  numbers: where the two do not fit beside each other they stand one over the other, and then the name gives way to its ellipsis
  (maintenance task 56; before: from 601 to about 640px a four-digit experience ran into the picture for the turns).
- **The small page** (approved by Jim on 2026-12-22, maintenance task 48; before: a refusal was red text over the page's
  picture, its way out a row of the menu or beside the title). A page with one thing to say and one way on: a title, a
  message, one wide button. No picture, no menu, and no way out beside the title: the button is it.
  - **What draws it.** Every refusal (`resurrection_refuse_page()`, `resurrection_refuse_action()`, on a paper
    `resurrection_refuse_paper()` and in a host's own window `resurrection_refuse_popup()`), `badnav.php`'s lost navs, `runmodule.php`'s module that is gone,
    `bio.php`'s player who is gone, and `account.php`'s unusable link and old form (maintenance task 50b). On a staff page the staff shell stays around it.
  - **The title** is the caller's; an expired or repeated form's is "Not Now" (before: "That action has expired", which
    its message says).
  - **The message** (`.rz-small`): `--size-body`, `--size-body-phone` on a phone, `--text` (before: `--damage`'s red). A
    caller's own color codes in it stay.
  - **What the player typed**, when there is some: each text in a labelled read-only box under the message, as wide as
    the message to 40rem.
  - **The button** (`.rz-next`): the primary button as wide as the card, at least 56px tall, 18px. It is the page's one
    nav, a link: the same address, the same one entry in the allowed navs. No key badge on it yet; its key works.
  - **On a paper** (maintenance task 70; before: in the popup's frame, without a character panel) the same, with "Back to
    the Game" beside the title, for a visitor "Home": the petition is open to them. Nothing is kept for a visitor and no
    session starts. In a host's own window the same without the panel and the way out.
- **Logging out** (`login.php?op=logout`, signed in; approved by Jim on 2026-12-22, maintenance task 48; before: a "Log
  out" button alone, under the page's picture). The small page, titled "Log Out": what happens to the player, each
  sentence only when it is true (sleeping in the fields; that other players can attack there, and take the gold carried;
  that a new player cannot be attacked yet; the shades), then the form's wide button "Log Out" over a second line, "Sleep
  in the fields" (`.rz-two`, 14px, 13px on a phone; none for the dead). Its way out, "The game", stands beside the
  title. Under the button at most two quiet links (`.rz-also`: 44px, outlined with `--input-border`, two columns on a
  phone), "Get a Room, 97 Gold" (or "Go to Your Room") and "Put Gold in the Bank", each only while the player's last page
  allows it, at that very address. Signed out the page is as it was.
- **What just happened** (maintenance task 48, `lib/what_happened.php`; there was none). Two parts, both `role="status"`,
  for what an action has just done.
  - **The done note** (approved by Jim on 2026-12-23; `.rz-donenote`): one line, 16px bold on `--raised`, a 3px
    `--health` edge at its left, `--radius-control`, at the top of the story or the paper. Plain text. Kept in the
    session for the next page and shown once; never in the page the game keeps. The mail uses it: "Your letter to Page
    Maren is on its way." (before: "Your message was sent!", on a page whose reload asked to send again).
  - **The answer** (approved by Jim on 2026-12-23; `.rz-answer`): a box on `--header` with a 1px `--accent` border, or
    `--damage` for something lost; a 20px headline in the border's color; the game's own lines, whole, with their
    colors; then what was gained or lost, side by side (`.rz-gains`): a 28px icon, the number at 20px in bold tabular
    figures, its words under it in `--muted`. The first pages that use it are a fight's win and loss (maintenance task 53;
    "A win, a loss and a flight" below), which may have several headlines, each over its own lines; then the healer's and a
    master's fight (maintenance task 54; "Healed" and "A master beaten and a loss to one" below), then the shops' (maintenance
    task 58; "The page after a purchase" below), and the bank's and Dag's (maintenance task 59; "The bank" and "Dag" below;
    before: the bank came later, with no page). Its lines stand 4px apart, and 12px
    over the numbers, 8px on a phone (before: 12px and 8px apart too).
- **Phone header** (Phase 5 task 8). Below `--breakpoint-phone`, signed in, the header bar holds the `phonehead` part
  in place of the wordmark row (the stylesheet hides that row when the part is there): the player's own portrait, bought or
  their race's (approved by Jim on 2026-12-22, maintenance task 57; before: the race's)
  (`phoneportrait` part, `--portrait-width-phone`, 44px), then the character's name (Manrope 700, `--size-phone-name`
  17px, `--text`, one line, cut with an ellipsis) over the subtitle "Level 7 Elf · 14 turns · 1,247 gold" (`--muted`,
  `--size-small` 13px; the race as the panel names it), then the mail control with its badge (44px, the header's own
  `maillink()`). Under them, the HP and XP bars side by side (`phonebar` part): `--bar-height-compact` (6px) tracks,
  the label left (`--muted`) and the numbers right (`--text`, bold), `--size-small`. The numbers and fills are the
  panel's: hitpoints against the maximum, experience against `exp_for_next_level()`, at the level cap the experience
  alone over a full bar. Dead, the subtitle reads "Level 7 Elf · 6 torments · 40 favor" and the first bar is Soul,
  soulpoints against level × 5 + 50. Each bar's label has the panel's icon for it before it (task 13: hitpoints,
  soulpoints when dead, experience; `--icon-size-label`, 20px since maintenance task 47, 16px before; decorative). Signed out (and in popups) the header keeps the wordmark, on one line, its size
  shrunk to fit the screen (at most `--size-wordmark`), with the MoTD and Petition controls below it at the right.
  New translated texts: "%s turns", "%s gold", "%s torments", "%s favor", "HP", "Soul", "XP".
- **Nav tiles** (task 8). Below `--breakpoint-phone` the nav groups lose their card and each nav is a tile in a
  two-column grid, 8px apart: at least `--nav-tile-height` (48px) tall, `--panel` fill, 1px `--border`,
  `--radius-control` (8px), the label wrapping, no key badge (no keyboard). Group headings and help text span both
  columns. The label keeps the nav row's size.
- **More section** (task 8). After the character panel, a `--panel` card (`<section id="rz-more">`, heading "More")
  holding the MoTD and Petition for Help controls, labelled, and the Credits link where the footer's rule allows it
  (task 4: never a bad nav), each a 44px control. Hidden above `--breakpoint-phone` (the header and footer hold them
  there). Not in popups.
- **Tab bar** (Jim, 2026-10-31, task 8). Below `--breakpoint-phone`, a bar fixed to the bottom of the window: `--header`
  fill, 1px `--border` top, the safe area (`env(safe-area-inset-bottom)`) added below it. Its tabs share the width
  equally, each `--tab-height` (52px) tall: an icon over its word (approved by Jim on 2026-12-22, maintenance task 47;
  before: the word alone), `--icon-size-tab` (22px), 2px above it, in the header controls' line style (24px grid, 1.8
  stroke, `currentColor`), decorative: a signpost, two speech bubbles (the feed's, maintenance task 97; one until then, for Talk), a person, three lines. The label `--size-small` (13px, the floor: the mockup's 12px would break it)
  Inter 700, `--muted`; the tab whose section is in view is `--accent` (`rz-tab-current`, `aria-current`,
  marked by the static `assets/ui/tabs.js`; every tab works without it). The tabs but Feed are anchors on the page, so forced
  navigation is never broken:
  - **Go**: the page's navs (`#rz-nav`), only when the page shows the nav column (not in a forest fight, nor on a page
    whose only link is its way out). In the village it leads to the map (`#rz-map`; maintenance task 56).
  - **Feed** (approved by Jim on 2027-01-01, maintenance task 97): a link to the feed (`feed.php`), only signed in, on every page with the bar. How many
    new replies and lines that name them a player has stands at its icon in Mail's circle (`.rz-tabmark`: 17px, `--accent` fill, `--ground` text), none at zero, and a screen reader hears "Feed: 2
    new" ("Feed: 2 new replies", and replies alone, until maintenance task 100). On the feed it is the marked tab, however far down the page is. Until then **Talk** stood here: the page's first commentary (`#rz-talk`, an empty anchor
    `viewcommentary()` prints before it, which is there still), only when the page rendered commentary.
  - **Character**: the character panel (`#rz-character`), only signed in.
  - **More**: the More section (`#rz-more`), always.

  The page is padded at the bottom by the bar's height, its 1px border and the safe area, so the footer is never under
  the bar. No tab bar in popups or on operator pages (the setup page, a game that is down; before: not installed, database error, upgrade needed).
- **Buttons** (Phase 5 task 9). Two kinds, both `--touch-target` (44px) tall, 16px padding each side,
  `--radius-control` (8px), Inter `--size-ui`, the focus ring:
  - **Primary**: `--accent` fill and border, `--ground` label, weight 700; hover `--accent-hover` (`rz-button-primary`,
    from `resurrection_button_class(true)` in `lib/output.php`). **At most one per form.** The way back beside a page's title
    has the same color ("The way out", maintenance task 94).
  - **Secondary**, every other button: no fill, 1px `--input-border` outline, `--text` label, weight 500; hover
    `--accent` outline and `--accent-hover` label. A destructive action (preferences' Delete Character) is secondary
    with a `--damage` outline and label (`rz-button-danger`).

  Buttons side by side line up in a row 8px apart and wrap. No full-width buttons. A button drawn as a link (the
  editors' delete, `rz-link-button`) keeps the link's look. (Until task 15 a 1.1.2 skin kept 1.1.2's button markup.)
- **Primary actions** (task 9). The form's primary button is: log in; create a character; the bank's "Deposit It All",
  Send Gold's "Next" and the loan's "Borrow" (maintenance task 59; before: the bank's deposit, borrow and withdraw); the inn's room; commentary Send (Add until maintenance task 36); preferences Save; mail Send;
  in a fight, Fight (task 10); of the forest's searches, Look for Something to Kill (maintenance task 53); of the healer's
  potions, Complete Healing (before: each potion's form); the yard's challenge once the player is ready, a truant's fight,
  and the way on after a master's fight (maintenance task 54). Every other button is secondary. Task 9 also made each weapon
  and armor shop item a primary; task 10 (Jim's review of task 9) made them links (**Buy lists**, below).
- **Inputs** (task 9). Text, password, number and email inputs and selects are `--touch-target` (44px) tall, a
  textarea at least 88px; `--panel` fill (never `--raised`), 1px `--input-border` outline (3.04:1 on `--panel`, 3.16:1
  on `--header`), `--radius-control`, `--text`, the focus ring. Placeholder text is `--muted` (6.76:1 on `--panel`).
  Checkboxes and radios are 20px, in `--accent`, inside their label, and the label is the 44px tap target.
  - **Labels.** Every control a player fills in has a real `<label for>` or sits inside its `<label>`. `showform()`
    gives each control an id (`showform_control_id()`) and its row's label a `for`; a group of choices (checklist,
    radio, bitfield) labels each choice. A label never straddles a color span: the code closes the color before the
    label and re-opens it after.
- **Tabs** (task 9). `showform()`'s sections, in the Resurrection template, are a tab list drawn by the server: one
  `<button role="tab">` per section, 44px, secondary, the chosen one `--accent` filled with `--ground` text and
  `aria-selected="true"` (the others `false` and `tabindex="-1"`), each `aria-controls` its section's table
  (`role="tabpanel"`). The static `assets/ui/showform.js` shows the list, shows only the chosen section, and moves
  between tabs with a click or Left, Right, Home and End. Without the script the list stays hidden and every section
  stays shown. The tabs wrap; no inline event handler or inline script. A player who turned tabs off (`tabconfig`)
  gets every section shown, as in 1.1.2.
- **Tables** (task 9). A table scrolls sideways inside its own box (`overflow-x: auto`) and never makes the page
  scroll; a table with a heading row, or a grid table, has a 1px `--border` edge and `--radius-control`, so the box's
  end shows. The heading row (`trhead`) is `--raised` with `--muted` labels, `--size-label` (13px), uppercase,
  `--tracking-label`, weight 700. Body rows are a quiet zebra: `trlight` `--panel`, `trdark` `--header`; text on both
  clears 4.5:1 (`--text` 13.99:1 and 14.53:1). The highlighted row (`trhilight`, the player's own) is `--panel` with a
  3px `--accent` marker on its left. Cells keep the alignment the page prints (`align='right'` number columns stay
  right). On a phone a `showform()` form stacks: each label above its control, the control full width.
- **Presentation as classes** (task 9). What 1.1.2 printed inline is a class in the Resurrection template: `` `c `` is
  `rz-center`, `` `> `` and `` `< `` are `rz-float-right` and `rz-float-left`, grid tables are `rz-grid` (1px
  `--border` lines), inline forms `rz-inline`, larger text `rz-larger` (1.25em), typed text `rz-typed`, nested lists
  `rz-indent`, the narrators' colors the color code classes (`colBlueViolet`, `colLtBlack`, `colLtWhite`,
  `colLtYellow`). `resurrection_presentation()` in `lib/output.php` is the one map from each to its class. (Until task 15 the
  map also held each entry's 1.1.2 markup for a 1.1.2 skin; `CHANGES-FROM-1.1.2.md` lists it.)
- **Character panel** (Phase 5 task 7). `charstats()` fills the rows as 1.1.2 did; the template's panel parts
  (`statheader`, `statportrait`, `statbar`, `statbarcap`, `stattiles`, `stattile`, `equiprows`, `equiprow`) render them
  through `resurrection_charpanel()`. (Until task 15 a 1.1.2 skin got `getcharstats()`'s rows, unchanged;
  `getcharstats()` stays for modules.) From the top, one
  `--panel` card (`--space-panel` padding, 16px between its parts):
  1. **Header.** The portrait the player shows, a bought one or their race's (approved by Jim on 2026-12-22, maintenance task 57;
     before: the race's; `resurrection_player_portrait()`; `--portrait-width`, 64px; `alt` what it shows, the race as the subtitle names it), beside the
     character's name (Manrope 700, `--size-panel-name` 20px, `--text`, its color codes kept) and the subtitle
     "Level 7 Elf · Mystical Powers": level, race, then " · " and the specialty's name from the `specialtynames` hook
     when the player has one (`--muted`, `--size-panel-sub` 14px). A race not chosen yet (`''`, `0` or `RACE_UNKNOWN`)
     reads "Not chosen yet", with the unknown portrait. In the phone header and the strip it is "Level 1" alone (approved by Jim on
     2026-12-22, maintenance task 57; before: "Level 1 Not chosen yet", which broke over two lines).
  2. **Bars**, below.
  3. **Stat tiles**, below: two columns, 8px apart. Alive: Turns, Spirits, Attack, Defense, Gold, Gems. Gold has its comma,
     "1,247" (approved by Jim on 2026-12-22, maintenance task 57; before: "1247"); a value a module gave stays as it gave it.
  4. **Equipment rows**, below: Weapon, Armor, and Mount when the player has one, then any row a module added to
     "Equipment Info".

  Then, each in its own card as the 1.1.2 sections were (`stathead`, `statrow`, `statbuff`): Buffs, when there are any
  (approved by Jim on 2026-12-22, maintenance task 47; before: always, over "None"), Companions (a row
  each, as 1.1.2 wrote them; a companion's "172/180" stays on one line, and a long name wraps instead, task 47; one of a single word
  of 50 letters breaks, and the numbers stand whole inside the panel, maintenance task 89b; before: past its edge, and the page
  1px wider than a phone of 320px), then every row a module added to another section, or a new section, as label/value rows
  under that section's title, translated as `getcharstats()` translates them. A standard row a module changed in the
  `charstats` hook shows the module's value in its component (the bar keeps its fill); the components otherwise read
  the account, save the equipment rows, which show the rows `charstats()` filled, where each name ends with itself
  (maintenance task 86). Below `--breakpoint-stack` the panel stacks after the content and the navs; below `--breakpoint-phone`
  its portrait is hidden (the phone header shows it) and its padding is `--space-panel-phone`.
  - **The dead.** Soulpoints replace hitpoints in the first bar (maximum level × 5 + 50, as 1.1.2), and the tiles are
    Torments, Spirits ("DEAD"), Psyche, Spirit, Favor and Gems: 1.1.2's meanings in the same components.
  - **Icons** (Phase 5 task 13; their size approved by Jim on 2026-12-22, maintenance task 47: 20px, was 16px). A 20px
    icon (`--icon-size-label`, `Art::ICON_SIZE`) before each standard label, 6px from it (4px in a stat tile, was 6px) and
    centered on its line (`rz-labelicon`), through the template's `labelicon` part and `resurrection_icon_html()`. A
    stat tile's label is one uppercase word, and TORMENTS with its icon needs 110px (was 108px): in a tile whose content is
    narrower than 110px (the desktop's character column at its narrowest) every tile's icon stands on its own line
    above the label, 4px over it (a container query on the tile), and in a wider tile it sits before the label. Each
    is decorative: `<img alt="" aria-hidden="true">` with `width` and `height` 20, since the label beside it carries
    the meaning (and is translated as before). The icon is chosen by the label's English text, color codes dropped,
    lowercased (`Art::iconName()`), so a row a module adds has none unless its label is a standard stat's (a module
    row named "Gold" gets the gold icon; "Charm", "Clan" or "Ring" none). A missing file gives no image, never a broken
    one.

    | Icon | Main color | Where |
    |---|---|---|
    | `turns` | `#D9A84E` | Turns tile (alive) |
    | `torments` | `#E8826A` | Torments tile (dead) |
    | `spirits` | `#D9A84E` | Spirits tile (alive and dead) |
    | `attack` | `#E8826A` | Attack tile (alive) |
    | `defense` | `#A99F8D` | Defense tile (alive) |
    | `psyche` | `#8FB8D9` | Psyche tile (dead) |
    | `spirit` | `#ECE4D4` | Spirit tile (dead) |
    | `gold` | `#D9A84E` | Gold tile (alive) |
    | `favor` | `#D9A84E` | Favor tile (dead) |
    | `gems` | `#8FB8D9` | Gems tile (alive and dead) |
    | `hitpoints` | `#7FB069` | Hitpoints bar (alive); the phone header's HP bar |
    | `soulpoints` | `#ECE4D4` | Soulpoints bar (dead); the phone header's Soul bar |
    | `experience` | `#D9A84E` | Experience bar; the phone header's XP bar |
    | `weapon` | `#A99F8D` | Weapon row |
    | `armor` | `#A99F8D` | Armor row |
    | `mount` | `#C08650` | Mount row (with a mount) |
    | `buffs` | `#8FB8D9` | Buffs heading |
    | `companions` | `#7FB069` | Companions heading (with companions) |

  - **Home City and Free Travel** (Multiple Cities on) stand in one card (approved by Jim on 2026-12-22, maintenance task
    47; before: Free Travel in a card of its own).
  - **The two marks** (maintenance task 46; `Art::MARKS`, `resurrection_mark_html()`), 16px (`Art::MARK_SIZE`), each with its alt text.
    No label gets one (`Art::iconName()` keeps to the 18). `mail` ("Write Mail") was the link that writes to a player,
    beside their name on the warrior list and on their bio page, until maintenance task 57 (approved by Jim on 2026-12-22): a row
    has an envelope in the header controls' line style, and a player's page a button. `new` ("New") stood beside a bio newer than the
    viewer's last look on the staff's bios page until maintenance task 76 (approved by Jim on 2026-12-22): the row says "New" in words.
- **HP and XP bars.** Fully rounded (`--radius-bar`), `--bar-height` in the character panel and `--bar-height-fight` in
  a fight. `--track` behind, the fill in `--health` for the player and `--foe` for enemies; the two fills
  also differ in lightness (relative luminance 0.366 and 0.193), so they read apart without color. XP uses `--accent`.
  The panel's experience bar is labelled "XP", as on the phone (approved by Jim on 2026-12-22, maintenance task 47;
  before: "Experience"). A bar's numbers never break over two lines (task 47): where they do not fit beside the label
  they go under it.
  Each bar shows its numbers as text (for example "34 / 50"), so a bar never carries meaning by color alone.
  - In the character panel (task 7) each bar has its label left (`--muted`) and "current / max" right (`--text`,
    Inter 700, tabular figures) above the track, 6px apart. Hitpoints (soulpoints when dead) against the
    maximum; experience against `exp_for_next_level()` for the player's level and dragon kills. The numbers are the
    stored ones (hitpoints rounded, as `charstats()` rounds them); the fill is their ratio, one decimal, never below 0%
    and never above 100%: hitpoints above the maximum (buffs, healing) and experience past the next level (before
    training) print as they are over a full bar. A temporary stat's note (`check_temp_stat()`) follows the numbers in
    its codes' colors.
  - **The level cap.** At level 15 no level follows, so the experience bar is full and shows the experience alone, with
    a caption under the track (`--muted`, `--size-small`): "Seek Out the Green Dragon" (the forest's nav) while the
    player is alive and has not sought the dragon today, otherwise "None in the land are mightier than you!" (what
    `train.php` says on reaching level 15). 1.1.2 showed only the experience number, at every level.
- **Stat tiles.** A `--raised` tile with an uppercase Manrope label (`--muted`) over the value (Inter 700).
  No word in a tile breaks and no tile grows (maintenance task 63; before: "Resurrected" broke in two at 1280 wide): a
  value of 8 characters or more, or a label of 9 or more, is wrapped with its length (`.rz-tileword-11`, a label's
  `.rz-tilename-9`), and the stylesheet
  makes it as small as the tile's width asks.
  In the character panel (task 7): `--radius-control` (8px), 10px by 12px padding; the label Manrope 600,
  `--size-label` (13px, the floor: the mockup's 12px would break it), `--tracking-label`, uppercase; the value
  `--size-tile-value` (18px), `--text`, tabular figures. Attack and defense show the stored value with the buffs'
  difference beside it in the bonus (`` `@ ``) or penalty (`` `$ ``) color, and a temporary stat's note in its colors,
  as `charstats()` writes them. Spirits is a word ("Normal", "DEAD").
- **Equipment rows.** An icon, the item name, and its value (attack or defense), one row each: weapon, armor, mount.
  Task 7: the label left (`--muted`), the item's name right (`--text`, bold, its color codes kept), 8px padding, a 1px
  `--track` line between rows. Task 13: the icon before the label (Character panel, Icons).
- **The forest's page** (approved by Jim on 2026-12-22, maintenance task 53). `forest.php`, in the order of every player's
  page: the picture (`--scene-height-player`, `--scene-height-player-phone` on a phone), the menu with the healer, what
  modules add and the way back, then the searches, then the story, whole, with what a module adds to it (before: the
  searches were rows of the menu, under "Fight", and each led to a page that held one button).
  - **The searches** (`.rz-next-ways`): one block of buttons, 8px apart, two columns of one width at every width, each
    button at least 56px tall. "Look for Something to Kill" is the gold one, across both columns, 18px bold over "59
    forest fights left today" ("1 forest fight left today") at 14px (before: the count was only in the panel, as Turns).
    Under it, 16px at weight 500 over a second line at 14px in `--muted`: "Go Slumming" over "Weaker foes", "Go
    Thrillseeking" over "Tougher foes", "Search Suicidally" over "The toughest foes" (before: "Suicidally" in red) and
    "Seek Out the Green Dragon", which has none (before: in green). On a phone the words are 15px and the second line
    13px. Each shows under the conditions it had.
  - **One press** starts the search: each button is the form that held the one button on the page between, which is gone.
    A page sends one of them, once. Their keys are 1.1.2's, L, S, T, * and G, each in a badge before the words, with no
    badge on a phone.
  - **With no forest fights left** the game's own line, bold in its red, stands where the searches would: "You are too tired
    to search the forest any longer today. Perhaps tomorrow you will have more energy." (before: over the page, with every
    search still in the menu). The Green Dragon's button stays.
  - **Who gets no search**: the dead, whose page has one way on, "The Shades" beside its title, and no menu (before: the
    healer, every search and what modules add); a player with a fight stored, an event open, or buffs the search would
    refuse.
  - **The searches with no story** (`forest(true)`): under the outhouse's own words and an event's that ended in the forest,
    16px under them (before: rows of the menu); since maintenance task 64 the healer, the outhouse and what a module adds are quiet
    links under them there ("How an event ends"; before: the menu). At the healer's they stand over his words since maintenance task 54 (task 53:
    under them).
- **The healer's page** (approved by Jim on 2026-12-22, maintenance task 54). `healer.php`, in the order of every player's
  page: the picture, the menu, what the healer sells, then the story, whole (before: the potions were ten rows of the menu,
  under "Potions", and each led to a page that held one button).
  - **The potions** (`.rz-next-three`, `resurrection_healer_forms()`): one block of buttons, 8px apart, three columns of one
    width at every width, each button at least 56px tall. "Complete Healing, 69 Gold" is the gold one, across the three
    columns, 18px bold over "73 to 96 HP" at 14px; "Complete Healing, Free" at level 1 (before: "Complete Healing" in a
    color of 1.41:1 on the gold, with no price). The others, 16px at weight 500 over a second line in `--muted`: "+21 HP"
    over "62 gold" (before: "90% - 62 gold"; what it gave was not said). A button says exactly what its press gives and costs.
  - **Which potions**: Complete Healing always; another only when it gives something and no other beats it, as many hit points
    for less gold or more for the same (before: always all ten).
  - **One press** heals: each button is the form that held the one button on the page between, which is gone. A page sends one
    of them, once. Their keys are 1.1.2's, C, and 9 for the 90% one to 1, each in a badge, with none on a phone.
  - **Companions**: under the potions, under a heading of their own, "Heal Companions" (`.rz-next-head`), a plain button for
    each that is hurt and can be healed, two a row, one alone across the whole width: its name over "+40 HP for 159 gold"
    (before: rows of the menu under the same heading, each to a page with one button). They have no key.
  - **The menu** has what a module sells, under "Potions", and the ways back.
  - **The story** is in `--text` (before: in the color of `` `3 ``); what is said, and the price, keep their colors.
  - **With nothing to heal**, the player's or a companion's: the forest's searches, then the healer's words, and the forest's
    menu without the healer's own hut (before: his words, then the searches, and a link to the page itself). From a village
    (`return=village.php`) that village is the gold button, with no searches (before: a link beside the title alone).
- **Healed** (approved by Jim on 2026-12-23, maintenance task 54). What the healer just did is the answer (`.rz-answer`), at the
  top, and under it what his page has next: what is left to heal, at its new prices, or the searches, so a healed player is one
  press from the next fight (before: his words, a sentence with the number, and the old potions at the old prices in the menu).
  - A potion: "You Are Healed", his words, "+23" with "hit points, 96 of 96" (before: "You have been healed for 23 points!").
    A companion's: "Mortimer teh javelin man Is Healed", its three sentences, "+40" with "hit points, 180 of 180".
  - Too little gold: "Not Enough Gold", in `--damage`, with the lines about his gaze and what he asked for, and the potions
    under it again. A companion's button says so when it is pressed, as a potion's does (before: on the page between).
  - **The first screen.** On a phone and on any screen up to 700px high the answer's padding is 10px by 14px, its lines stand
    2px apart and what follows 8px under it, as on a win's. At 390 by 844 every potion and a healed player's three searches
    stand above the tabs, and at 1280 by 650 every potion and Look for Something to Kill are whole.
- **The training yard** (approved by Jim on 2026-12-22, maintenance task 54). `train.php`: the master and the challenge over the
  story (before: two sentences, a small "Challenge Master" button under them, and "Question Master" in the menu).
  - **The master** (`.rz-master`): his portrait, 132px wide, 100px on a phone (`Art::master()`; one a host added has the
    unknown one), then "Ceiloth, Your Master" at 22px, 19px on a phone, "Level 8, Orkos Broadsword", and how far off the
    challenge is: "4,110 more experience before you're ready to challenge Ceiloth.", or "You're ready to challenge Ceiloth.",
    over a bar of the player's experience against what the next level needs (`.rz-need`, `--bar-height-fight`, `--accent` on
    `--track`, at most 420px wide, hidden from assistive technology, which has the words). Before: his answer to a question
    said it, and nothing on the yard's first page.
  - **The challenge** (`.rz-daybar`): one button, 52px tall, 18px, key M: "Challenge Now Anyway", plain, until the player is
    ready, then "Challenge Master", gold; beside it, in `--muted`, "One challenge a day, unless you win.", or "One challenge a
    day." with that setting off. On a phone the button is as wide as the page and the words stand under it. It goes once.
    Challenged already today, 1.1.2's sentence stands there, whole (before: a shorter one, "You have seen enough of your
    master for today.").
  - **The story** has the master's answer in it, after "... stands ready to evaluate you." There is no Question Master.
  - **A truant** (`train.php?op=autochallenge`, where the village sends one) gets 1.1.2's words and one gold button, "Fight Your
    Master", key F, and no way to the village (before: the yard's page, which said nothing of it, and a link to the village
    that led straight back).
  - **At level 15** 1.1.2's six sentences, whole, and the way to the village as the gold button (before: one sentence).
- **The fight page** (approved by Jim on 2026-12-22, maintenance task 52). Every page with a battle screen (the forest,
  the road, the masters, the torments, player fights, the Green Dragon, module fights) has one order: the fighter cards;
  Fight and Run; this round's lines; then the result block when the fight has ended; the special abilities; automatic
  fighting; a superuser's actions (before: the cards, every button, the lines, the result). A win and a loss in the forest,
  on the road and in a module's fight have their result over the lines since maintenance task 53 ("A win, a loss and a
  flight" below). The cards and the bar stand in one place every round. The picture over them is a strip,
  `--scene-height-fight` (104px) and `--scene-height-fight-phone` (64px), cropped 62% from the top (before: 160px and
  96px, cropped 12%); the Green Dragon's fight keeps those. With one foe and a round of two lines, a phone of 390 by 844
  shows the lines above the bar, and a window of 1280 by 650 the cards, the bar and the lines.
- **Fighter cards** (Phase 5 task 10, `lib/battle_view.php`; as maintenance task 52 drew them). Two columns, 16px apart:
  your side at the left, theirs at the right, the cards of a side 8px apart; at 600px and below one column, yours first
  (before: one grid of cards, each at least 220px wide). A card is `--header` with a 1px `--border` edge,
  `--radius-control`, 12px by 14px padding (before: 16px): the portrait, then beside it the name, "Level 8 · Broadsword"
  (`battle` namespace, "Level %s", `--muted`, 14px, before 13px; the weapon in italics, `--text`), the hit points and the
  bar. The name is Manrope 700 `--size-heading`, plain text, `--text` on both sides (before: `--damage` for a foe). On a
  phone a long weapon ends in an ellipsis.
  - **The hit points.** The label ("HP", `common`, `--muted`), "78 / 96" beside it (`--text`, 700, tabular figures;
    before: at the other end of the line), over a `--bar-height-fight` (10px) `--track` bar filled `--health` (your side)
    or `--foe` (theirs), a whole percent between 0 and 100. A fight that began with a living player shows hit points to
    its end, "0 / 96 · DEAD" after a death, on both sides (before: "Soul" on a page drawn for a dead player; "0 / 96" on
    the player's until maintenance task 83). Only a torment in the graveyard shows "Soul", and there the player's card has
    no weapon. The fight's type decides, not whether the player is alive when the page is drawn. A fight that ended shows the
    fighters as its last round left them.
  - **What the request changed** (there was none). The difference between the whole hit points a fighter had before the
    request's first round and after its last, at the right end of the line, 18px 700: a loss "−22" with a minus sign,
    `--accent` on a foe and `--damage` on your side, and the bar shows the piece it took in the same color at 60% and 55%;
    a gain "+5" in `--health`, with no second piece. No difference shows nothing, and so does a page that only shows a
    stored fight. Hit points below 0 count as 0, as the card shows them, so a last blow of 12 on a foe with 5 left is "−5".
  - **The foe's maximum.** Recorded when the fight starts as `creaturemaxhealth` (forest and Green Dragon, since task
    10), or the route's own record (`trainingmaxhp` for a master, `pvpmaxhp` for a PvP victim), or for a graveyard
    torment the value 1.1.2 always gave it (level × 5 + 50). When none is known (a fight stored before task 10, a foe
    a script added during the fight), the card shows the number with no bar. A module's `hidehitpoints` shows "???" with
    no bar and no change.
  - **The fallen and the target.** A fallen foe's card reads "0 / max · DEAD" ("DEFEATED" in the graveyard) in `--muted`,
    its bar empty, its portrait gray and its edge `--border`. So does the player's own when they fall, with the piece this
    round took still on the bar (maintenance task 83; before: "0 / 80" in `--text` and the portrait in its colors). A fall is a
    fight lost that leaves the player dead: in the forest, on the road, to the Green Dragon, to a player, in a module's fight that
    calls `forestdefeat()`, and a torment lost. A master's lesson is none, nor a win with no hit points left (the mushrooms, a
    blow that takes the Green Dragon and the player both). A foe's card has a 1px `--foe` edge. With more than one foe
    standing, the one you're hitting has an `--accent` edge and says "Your target" (`battle` namespace, `--accent`, 14px
    700) at the end of the name's line, or under the name where both don't fit (before: "Target" in capitals after its
    name, and a 3px `--accent` marker). In a forest fight every other foe that stands and may be a target has a "Target"
    button on its card: a form of its own that turns you to that foe and does nothing else.
  - **Where two columns are narrowest** (maintenance task 89b), from 601 to 690px, just over a phone's width, and from 901 to
    975px, just where the character panel comes beside the page: 8px between the columns (before: 16px) and in a card
    (before: 12px by 14px, and 8px by 14px between its parts), the portrait 44px (before: 56px and 72px), a companion's icon
    28px in the portrait's width, the name 16px (before: 18px), the hit points 14px, 4px apart (before: 16px, 8px apart), what
    they lost 16px (before: 18px). So a fallen fighter's "0 / 84 · DEAD" with its "−22" takes two lines at most (before:
    three), and a long word of a foe's name, "Necromancer", stands whole (before: it broke inside). The abilities' buttons are the
    ones up to 720px wide there, 8px at the sides and their names 15px (before, from 901px: 14px and 16px, and "Regeneration" broke).
    A button of automatic fighting has 3px at its sides, 6px by its badge, so that "For 10 Rounds" is one line.
  - **Companions** (there were none). A companion that takes part has a small card under yours: the companions icon (32px,
    28px on a phone), its name (15px), its hit points (14px), what it lost, and a `--bar-height-compact` (6px) bar. A
    suspended one has none. One at 0 that stays says "DEAD" as a foe does.
  - **Foe portraits** (Phase 5 task 14, the `fighterportrait` part, an `<img>`), `--portrait-width-foe` wide, 72px, and
    `--portrait-width-foe-phone`, 56px, to 720px wide, and `--portrait-width-foe-narrow`, 44px, where the columns are
    narrowest ("Where two columns are narrowest", below) (before: 80px at every width, over the hit points), the height from
    the file's 200x240. The alt text is the foe's name as the card shows it. The player's card has a portrait too (approved
    by Jim on 2026-12-22, maintenance task 52; before: none, because the character panel shows it): the player's own, a
    bought one included (`resurrection_player_portrait()`), its alt text what it shows. Which portrait a foe has: Art,
    "Foe portraits" below.
- **Battle action bar** (task 10), as maintenance task 52 drew it. Under the cards, Fight (the one primary) and Run, 8px
  apart, Fight twice as wide, `--button-height-fight` (52px) tall, 18px labels; a fight with no Run has one button across
  (before: two buttons as wide as their words, 44px). At 600px and below, on a screen at least 480px high, the bar is fixed
  over the tab bar, on `--header` with a 1px `--border` line over it, the safe area counted, and the page is padded so that
  nothing ends under it (before: in the page). On a lower screen it stands in the page.
  - **Automatic fighting** (Jim's decision of 2026-12-30, maintenance task 89b), in every fight the settings offer it in: one row
    right under Fight and Run, over the lines, so that the next press is in one place however many rounds went by (before: a group
    under the lines, 1,636px down on a phone of 390 by 844 after 10 rounds, where 722 are in sight). On a phone, whose bar is over
    the tabs, right under the fighters' cards. "For 5 Rounds", "For 10 Rounds" and, where it is offered, "Until End", or in the
    forest and on the road, with more than one foe standing, "Until current enemy dies" (before: that one there, however many
    stood). Two or three equal columns across the page's width, 8px apart, 16px over the lines, each at least `--touch-target`
    (44px) tall, its letters 16px, 14px on a phone; its words may take two lines (the longest four on a phone of 320px, where a
    button of three is 82px wide). The heading, "Automatic Fighting", is there for a
    screen reader and not on the page (before: 16px over the buttons). The template's own `fightgroup` part draws it.
  - **The groups** follow the lines: "Special Abilities", then a superuser's actions (before maintenance task 89b: automatic
    fighting between the two). The headings are `fightnav()`'s, in its `fightnav` namespace, an
    `<h2>` of 16px (before: small capitals in `--muted`), with "3 uses left" at the other end of the abilities' line
    (`battle` namespace, "%s uses left"; before: under it).
  - **An ability's button** has the name over what it costs, "1 use" or "2 uses" (`battle` namespace; before:
    "Regeneration (1)"), at least 56px tall, three to a row, and as many as fit on a phone. The Thieving Skills' second is
    "Poison Blade", as 1.1.2's fight menu had it (before: "Poison Attack").
  - Each button is the route's own form, with the same name, field, action token and target as before. A module fight that
    uses `fightnav()` keeps its links in the nav column and gets the cards, the lines and the result.
- **A form's button and its key** (approved by Jim on 2026-12-22, maintenance task 52; before: only links had keys). In
  every fight F is Fight and R is Run, and 1, 2, 3 and 4 are the abilities in the order they stand. On automatic fighting 5 is 5
  rounds, 0 is 10 and U is the end (maintenance task 89b; before: no keys; 1.1.2: 5, 1 and U). A button asks for a key
  with `resurrection_button_key()`; `page_footer()` gives it out after every link has its own (`resurrection_button_keys()`).
  A key a link on the page has stays the link's, and then the button has no key and no badge. The badge is the menu's, before
  the button's words, `aria-hidden`, in the button's own color on the gold one, and hidden at 600px and below; the button has
  `aria-keyshortcuts`. The key is in the page's data as `[key, "press"]`, and `assets/ui/keys.js` presses the page's own
  button, so the same form goes with the same token. Its rules hold: nothing while typing, nor with Alt or Ctrl held, and
  since this task nor with the Command key; a key held down counts once, on the page after it too.
  - Since maintenance task 53 a button's key may also be * (1.1.2's for the suicidal search; before: one letter or digit),
    and the forest's searches hold theirs before any link gets one, as 1.1.2 gave them out, so that a module's link that
    asks for L has another (`resurrection_hold_key()`; before: every link came first).
  - Since maintenance task 54 the healer's potions, the challenge and a truant's fight have their keys the same way.
- **A form that goes once** (maintenance task 52; `data-rz-once`, `resurrection_button_once()`, `assets/ui/behaviors.js`).
  A page sends one of a fight's forms, or of the forest's searches (maintenance task 53), or of the healer's, or a challenge
  (maintenance task 54), once: a second press, tap or key while the next page loads does nothing. The browser's Back gives a
  page whose buttons work. With no script, a form sent twice gets the same page twice from the server.
- **Battle log** (task 10), as maintenance task 52 drew it. Under the bar, Inter 17px, 16px on a phone, with no line over
  it (before: 16px under a 1px `--border` line). First what the page printed before the fight ("You failed to flee your
  opponent!", the drink that wears off; before: over the cards), then the lines `battle.php` prints before its first round
  ("You have encountered … which lunges at you with …!" on the page that begins the fight, once a foe, and no longer again
  every round; a surprise attack; a skill's text), each its own row; then an ordered list, one item per round fought in this
  request, with no label (Jim, task 10
  fix: no "Round N"), each line of the round in its own row. A quiet divider, a 1px `--border` line with 10px above and
  below, separates one round from the next. A round that printed nothing shows no item. The list's name for assistive
  technology is "Battle log".
  - **Whose hit it is.** A hit, a miss and a riposte are in `--text` (before: `` `4 `` with names in `` `^ ``). The number
    of the damage you and your companions do is bold in `--accent` (`rz-hit-you`), of the damage you and they take bold in
    `--damage` (`rz-hit-foe`); the words say who hit whom. "for 22 damage!" (before: "for 22 points of damage!"). A name
    keeps its own color codes, and the lines a module, a buff, a creature or a companion brings keep their words and colors.
  - **The game's other lines** (maintenance task 83, `resurrection_battle_say()`). Whom you meet, who strikes first, a run that
    fails, the part of the forest a search heads for, a group met, and "You receive 30 experience!" as a foe falls are in the
    text color too, their names and numbers with them, bold where they were (before: 1.1.2's colors, a line in green, in red or
    in aqua with its names and numbers in gold). The game's text is looked up as 1.1.2 wrote it, codes and all, so a host's
    translation still finds it; then its color codes go, the translation's too. A name keeps the codes that are its own, and
    they end with it. No color runs into such a line or out of it.
- **A win, a loss and a flight** (approved by Jim on 2026-12-22, maintenance task 53). A win and a loss in the forest, on
  the road and in a module's fight that calls `forestvictory()` or `forestdefeat()`, and a flight in the forest. The
  order of a win and a loss: the cards; the result; what to do next; this round's lines, in `--muted` with the damage still
  in its colors; then what a module prints after them (before: the cards, the lines, the result, and the way on in the
  menu, "The Forest" and "Return to the village").
  - **A win's result** is the answer (`.rz-answer`, `--accent`), headed "You Have Slain Ettin Warrior!" (before: "Victory"
    in the result block, over a line that said it). With several foes each has its heading, and its own last words under it.
    Every other line stands whole, in its order. Then the gains, large with their icons: the gold, the experience in total,
    and a gem (before: "You receive 250 gold!" and "You receive 89 total experience!", a line each; the gem keeps its line).
  - **What to do next after a win**: the searches, as on the forest's page (before: two rows of the menu, so three presses
    to the next fight, now one). The menu is the forest's: the healer, what modules add, the way back. On the road the
    journey's own gold button stands there (before: last on the page).
  - **The lines in the answer** (maintenance task 83). What a win brings and a loss takes is in the text color, by
    `resurrection_battle_say()` as in the battle log: why the experience was more or less with its sum, the extra turn, the
    master who waits, a more difficult fight, why a flawless fight gives nothing, "All gold on hand has been lost!", the
    experience, and when the player fights again (before: red or aqua, "You receive an extra turn!" in the damage color too; and
    after a loss the last of them in the red the line over it had left open). It is so on the road, with the Green Dragon, in a
    module's fight, on a page with no battle screen, and in a player's fight, whose gold, experience and level 15 line are too,
    and "You have slain Page Maren!" (before: red); and a torment's "You receive 14 favor with Ramius!", his name in its own
    color. The foe's own words, the flawless fight's line and the gem's, the lines that say by whom you were slain or defeated,
    and the headings and edges keep theirs. The gem's color ends with its line (before: an aqua it opened ran on into the
    mushrooms' lines).
  - **A loss's result** is the answer in `--damage`, headed "You Have Been Slain by A Hell Hound", the foe that struck the
    last blow (before: "Defeat", with the foe not named). Then the foes' own words, "All gold on hand has been lost!", the
    line about the experience, and "You may begin fighting again tomorrow. That's in 1h 5m.", the footer's time (before: no
    time). Then the losses, the gold and the experience, each only when there was some (before: in words only).
  - **What to do next after a loss**: "Go to the Land of the Shades" over "Earn favor while you wait", gold, across the
    whole width, key L, to `shades.php`; under it "Daily News", key D, to `news.php`. No menu, unless a module or a
    superuser has something in it (before: "Daily news", "The Forest" and "Return to the village" in the menu).
  - **A flight** is the forest's page, with "You have successfully fled your opponent!" over the searches and the story
    whole under them (before: that line alone, with "The Forest" and "Return to the village" in the menu). A run that fails
    is the fight's page.
  - **On a phone** (600px and below) a win and a flight have two links where Fight and Run stood, over the tab bar: "Healer's
    Hut" and the way back to the village (`.rz-placebar`: the fight's bar, two of one width, 16px). Neither costs anything,
    so a tap too many starts no fight. On a screen under 480px high they stand in the page, and above 600px they do not
    show, since the menu has them. A win shows only the fallen foes' cards, since the header has your hit points; its menu
    stands under the story (before: every card, no such links, the menu over the story).
  - **The first screen.** On a phone and on any screen up to 700px high, the parts of a win and a loss stand 8px apart, as
    the cards do, the picture is 64px tall, the answer's padding 10px by 14px and its lines 2px apart. So against one foe of
    the player's own level, whichever of the game's it is, at 390 by 844 the three searches of a win stand above the two
    links and the gold button of a loss shows whole, and at 1280 by 650 Look for Something to Kill is whole.
- **A master beaten and a loss to one** (approved by Jim on 2026-12-22, maintenance task 54). The order of a win in the forest:
  the cards; the result; the way on; after a win the new master; this round's lines, in `--muted`; then what a module prints
  after them (before: the cards, the lines, the result, and "Question Master", "Challenge Master" and the village in the menu,
  twice).
  - **A win's result** is the answer, headed "You Are Level 10!" (before: "Victory", over "You advance to level 10!"), with the
    master's last words, "You have defeated Dwiredan!" and what the specialty and the modules say, each whole and in its order.
    Then what the level gave, large with their icons: "111" with "most hit points", "+1" with "attack" and "+1" with "defense"
    (before: a line each); on a phone they stand 8px apart, "most hit points" in two lines, so that from 390px the three are
    one row.
  - **The way on** is one gold button, "Go to the Forest" over "12 forest fights left today", key F. A player ready for the new
    master, who may challenge him today, has "Challenge Master" over it, gold, key M, and the forest second. With no forest
    fights left, or no forest where the player is, the village is the way on. Nothing of it is in the menu, which such a page
    has only when a module or a superuser has something in it; the village stands beside the title.
  - **The new master** (`.rz-newmaster`): his portrait, 56px wide, beside "Your new master is Sensei Noetha.", bold, and "Level
    10, Martial Arts Skills. 3,153 more experience and you're ready.", or "You're ready now." (before: "You have a new
    master."). The drawing had him over the button; under it the button stays on the first screen. None at level 15.
  - **A loss's result** is the answer in `--damage`, headed "You Have Been Defeated by Dwiredan!" (before: "Defeat", over a line
    that said it), with the line about the final blow and the potion, and his words. Nothing is lost, so it has no numbers.
  - **On a phone** neither shows your own card, since you are whole again and the header has it; a loss shows your companions'
    (`rz-fighter-whole`).
  - **A challenge too early** has no fight: the answer in `--damage`, headed "You Are Disarmed", with its five sentences, and
    the same way on (before: the sentences alone, and the menu).
  - **The first screen.** At 390 by 844 the gold button stands above the tabs after each of the 14 masters is beaten and after a
    loss to each, and at 1280 by 650 it is whole.
- **Battle result** (task 10). Since maintenance task 63 it is a player's fight's alone (from maintenance task 62 the Green
  Dragon's too; from task 54 a torment's; since task 53 a master's too; before: every fight's); the forest's, the road's, a
  torment's, a module's, a master's and the Green Dragon's have the answer, above.
  What the fight printed after its last round, when it ended: a `--header` box with a 1px
  `--border` edge and `--radius-control`, headed "Victory" (`--accent`, with a 3px `--accent` marker) or "Defeat"
  (`--damage`, with a `--damage` marker), each line a row: the creature's last words, "You have slain …", the gold,
  experience and gems, the flawless bonus, or the death text and what it cost. Lines printed after the rounds of a
  fight that goes on sit in the same box without a heading. What a route prints after the fight (the graveyard's page,
  the Green Dragon's story of the cave's inside and its last line) follows the battle screen as ordinary content (until
  maintenance task 63 the Dragon's epilogue did too).
- **Commentary** (task 10, `lib/commentary.php`; the row since Jim, 2026-12-19, maintenance task 36; as maintenance task 55
  drew it, approved by Jim on 2026-12-22, with what each rule was until then beside it; a talk's lines are posts since maintenance
  task 96, "The post" below, each drawn round this row). The comments are a list
  (`rz-comments`), one row per comment (`li.rz-comment`) with a 1px `--border` line under each (before: between them), built
  in one place, `resurrection_comment_row()` (since maintenance task 37; until then inside `viewcommentary()`), for Moderation's
  lists and the Crier's Board; its parts, `resurrection_comment_parts()`, are a post's too (until maintenance task 96 the row was the
  page's and the chat feed's itself). A row with one line of words is 66px tall at every width, its line in it
  (before: 85 to 88px on a phone):
  1. The author's portrait, `--portrait-width-chat` (36px; before: 32px) wide at the character panel's 200x240 aspect, its
     `alt` what it shows: the portrait the `playerportrait` hook chooses for the author (the hook's `acctid`), else the
     race's (`resurrection_portrait_chosen()`). An author whose race has no portrait of its own and whom no module gave
     one gets an empty round frame drawn in CSS (`rz-comment-portrait-none`, 1px `--input-border`, `--radius-bar`): no
     new art. The hook is asked once per author on a page.
  2. The head line (`rz-comment-head`, Inter 15px): the name in Manrope 700 in `--text` (before: 1.1.2's `` `& `` white),
     a color code of its own as it is, linked to the bio as before; the signed-in player's own name in `--accent`, unless a
     code in it says otherwise (before: the name like any other, and a 3px `--accent` bar at the left edge of the row); the
     clan tag after it (`rz-comment-clan`), its letters in `--health` or in their own codes, in a 1px border of the rank's
     color (before: 1.1.2's brackets, which had that color, round letters in dark green, in a `--border` box); the
     area's verb, when there is one, in `--muted` at `--size-small`; the time stamp, when the player shows them, in a
     `<time>` with the comment's postdate in ISO 8601, `--muted` at `--size-small`: Real Time in the player's own
     format, Relative Time as one number (`resurrection_ago()`, `lib/datetime.php`), in whole minutes, hours or days,
     rounded down: "9m", "1h", "3d", and "just now" under a minute and for a time ahead of the clock (before: as
     `reltime()` gives it, "1h35m"), Relative Time when the player never chose. No comment has a mark for being new (before:
     a small `--accent` "New" tag; the line below).
  3. The words (`rz-comment-text`) under the head line, in Inter at `--size-ui`, in `--text` whatever color the page round
     the talk has (before: 1.1.2's `` `# `` aqua); a color code the player typed counts as before.

  The kinds: a plain comment is the head line, then the words, with no "says," and no quotes. An emote (`:`, `::`,
  `/me`) has its action where the words stand, in italics (`rz-comment-action`), in its colors (before: beside the name, with
  no line of words; as in 1.1.2 one space joined it to the name). A comment in an area with its own
  talk line, stored by `injectcommentary()` as `` :`3<verb>, "`#<text>`3" ``, shows as a plain comment with the verb
  beside the name; nothing in how comments are stored changed. A game master's `/game` line (author 0) has no
  portrait and no name; its text is `--muted` italics (`rz-comment-game`). Each part of the row is
  escaped on its own (HTMLEntities, then `appoencode()` for the color codes, its colors closed inside the part); no
  attribute holds a player's value, and a portrait's address comes only from `\Resurrection\Ui\Art`. The moderator's
  Del (`SU_EDIT_COMMENTS`) is "Take It Down" among a post's dots ("Delete" until maintenance task 99; until task 96 a POST form at the row's end). The `viewcommentary` module hook still runs
  once per comment with the row as `commentline`, before it is printed, and what it returns is printed. The moderator's list is made
  of the same rows ("Moderation", below; the moderation record was until maintenance task 99; before maintenance task 76
  each kept its checkbox and its Ban link at its end, the section's name in the head line, and each section its heading link). On a
  phone the name is a target of 44px that reaches from the top of its row to 13px under its line, on top of the words there, so
  the row is no taller (before: a line 44px tall); the moderator's checkbox and Ban lie on top of it, where a narrow row has both.

  **The post** (approved by Jim on 2027-01-01, maintenance task 96; `lib/post_view.php`; until then a line was the row alone). One function,
  `resurrection_post_whole()`, draws it for every place to talk and for the chat feed: `li.rz-comment.rz-post` in `ul.rz-posts`, the newest first
  (until then the newest last). Its parts:
  - **The row**: as above, with the three dots at the right of the head line (`details.rz-post-more`, a 40px square, 44px on a phone; its name for a
    screen reader "More"). They open `ul.rz-post-menu`, 196px wide, `--raised`, over what is under it, each item 44px high: "Follow Maren", "Block
    Maren" (the name without its title) and "Report This"; on your own line "Take Down", and since maintenance task 98, on a post of your own at a public place, "Pin to Your Page" before it; for a moderator, on anybody else's line, "Take It Down" ("Delete", on their own too, until maintenance task 99). The game's own line has no dots
    but for a moderator, and a line whose author is gone has nobody to follow. The dots never say Unfollow or Unblock, so that a page doesn't tell.
  - **Under the words** (`.rz-post-acts`): a heart and a bubble, 19px line icons, each with its count, or "Like" and "Reply" while there is none, in
    `--muted`, `--accent` under the pointer. The heart is filled and `--accent` for what the reader likes (`rz-liked`, `aria-pressed`). The heart, the
    bubble and the dots are the task's only new art, in code (`RESURRECTION_POST_ICONS`, where maintenance task 98's pin, chain and lock are too). A visitor sees the counts alone, no button and no "Like" or
    "Reply".
  - **The replies** (`ul.rz-post-replies`), one level deep, the oldest first, behind a 2px `--border` line: the same row with a portrait of 26px, a heart
    and its own dots, and no bubble. One or two are shown whole; from three on the first, then "See All 3 Replies" (`a.rz-post-all`). The count at the
    bubble is what this reader sees. Without a script the link opens the page at the post with all of them.
  - **The bubble** opens a box for a reply (`details.rz-post-reply`): one line, 280 letters at most, and "Reply", under the replies; where a browser can't
    part a `<details>` from its contents (`::details-content`) it stands over them. There is none where the player may not speak or a module mutes them,
    and at 50 replies the line "This post has no room for more replies." stands in its place (`.rz-post-full`).
  - **One form**: every button of a talk but Reply belongs to `form.rz-press`, printed once over the list, by its `form` attribute, so a post holds no form
    but its reply's. A press is a POST to the address the place's box posts to, and opens the page again at the line it was about.
  - **What a press says** stands over the box (`.rz-boardline`, as the board has it), once: "You now follow Maren." with Unfollow beside it, "You blocked
    Maren. Neither of you sees the other's posts." with Unblock, "Reported. Staff will look at it.", "Your post is down." A like and a reply say nothing.
  - **Two pages of their own**, in the frame the talk stands in: "Report a Post", with the line's author and words in a `--raised` block
    (`.rz-reported`), one field that can stay empty and "Report It", and the question "Take Down Your Post?" (`resurrection_staff_question()`).
  - **A name that calls somebody** (approved by Jim on 2027-01-02, maintenance task 100; `lib/post_names.php`; until then plain words): "@Rowan" in the words of a post or a reply at a
    public place is `a.rz-at`, `--accent` and bold, underlined under the pointer and on focus, and leads to that player's page as the speaker's name does, with the same way back. A visitor
    has it in gold and no link, as the speaker's name is none for them. Once the player is gone or while they are locked it is plain words, and so it is at a closed place, in the staff's
    lists, the letters, the record and the preview.
  - **On a phone** every button is a target of 44px, and nothing scrolls sideways at 320px. A post with one line of words is 104px tall at every width. A name in the words is a target of 44px
    too, 4px over its line and 16px under it, over what stands there, so the line is as tall as any other.
  Moderation's lists and the Crier's Board keep the row as it was, byte for byte.

  The talk form (the composer): over the list since maintenance task 96 (before: under it), its label (the page's message, for example "Speak" in the village) on its own line, in
  `--muted` 500 at `--size-ui` (before: 1.1.2's green, 16px over it and 8px under), then the 44px input and Post (primary; "Send" until maintenance task 96) in
  a row that wraps, then the preview's characters left (`previewfield()`, `assets/ui/behaviors.js`, its words
  unchanged) under them in `--muted` at `--size-small`. The preview has the words in `--text`, as the row will
  (`rz-preview-words`; before: white for an emote's, aqua for the others); its name, its verb and a game master's line are
  1.1.2's. It holds 280 letters (200 until maintenance task 96), color codes counted. At a public place it has the list below while a name is written, and so has the box for a reply. A player a module mutes has the label, muted too, over the module's
  words; nobody is out of posts any more. 1.1.2's draft-saving script is gone
  (`CHANGES-FROM-1.1.2.md`). New messages appear without a reload since maintenance task 37 (below).

  **The list while a name is written** (approved by Jim on 2027-01-02, maintenance task 100; `assets/ui/behaviors.js`, `lib/post_names.php`; there was none): with a script, 200 ms after the last
  key, while the caret stands behind "@" and at least one letter or digit, in the feed's box, a place's and a reply's where the place is public. `ul.rz-atlist`, 6px under the box and at its left
  edge, over what stands there and over a phone's bar; `--raised` in `--input-border`, 10px corners, the dots' shadow; 240px wide at least where the form has room, and never wider than the form. At most six rows,
  each 44px high at every width: the player's portrait at 28px by 34px and their name as the game shows it, title and colors too, 17px, on one line, cut with "..." where it is longer. The
  chosen row, at first the first one, is `--accent` on the dots' chosen ground. Up and Down go through it and round, Enter and Tab take one, a press or a tap takes one, Escape closes it, and so does
  leaving the box. Where its end would stand under the bar or the edge of the screen the page scrolls, as far as the box stays in sight. For a screen reader the box is a combobox with a
  listbox: it says what it controls and which row is chosen, and a line that isn't seen says "2 players". Without a script, without `fetch`, with any error and with nobody to show there is no list.

  Before your last visit (maintenance task 96; "New since you were here" from maintenance task 55, approved by Jim on 2026-12-22, over the first comment that
  was new, and still that on the moderator's list; before: the "New" tag on every comment since
  `recentcomments`, which a new day sets to the moment the player's game day before it began, in UTC). One line in the list, an item of
  its own (`li.rz-comment-since`): its words in `--accent`, bold, at `--size-small`, between two 1px `--accent` lines. It
  stands under the last post on the page that came after the player's last page before this sign-in, where an older one follows
  (`resurrection_comment_since()`; the sign-in keeps that time in the session, `lib/sign_in.php`), and over the
  player's own last post on that page, so nobody's own words count as new. Replies don't count. There is none where nothing is new or nothing older is on the page, for a
  visitor and for a session from before an upgrade; the moderator's list has one, over all its places (before maintenance task 76:
  one in each place's list); the Crier's Board has
  none. A new day during the visit does not move it, the next sign-in does. It is no comment: the `viewcommentary` hook does
  not get it.

  Live updates (Jim, 2026-12-19, maintenance task 37). The feed fills the same way ("The feed", below). Where scripts run, new comments appear without a reload, from
  the game's own script file (`assets/ui/behaviors.js`) within the content security policy; without scripts
  Refresh shows them. The newest page of a section's list (no `comscroll`, or 0, and no
  `cid`), for a signed-in player and not on the moderation pages, names its feed on the list: `data-rz-feed`
  (`chatfeed.php?section=...`), `data-rz-feed-after` (its newest comment) and `data-rz-feed-limit` (the page's size).
  While the tab is visible the script asks the feed every 15 seconds for the posts after the newest and, since maintenance task 96, for the
  posts it shows as they are now. Each new one goes where a reload would put it, on top (until then the bottom), the oldest taken off the other end to
  keep the page's size, which counts the posts, not the line between new and old. A post from the feed is the page's own, byte for byte, every
  button working, but that the name is the unlinked `span.rz-comment-name` the page uses where it does not
  link bios (a link would need a navigation grant the feed does not write). Of each post that is there already the buttons, the counts and the replies
  are made as the answer has them, changing only what differs, so that the focus stays; one this player doesn't see any more goes. A post whose reply is
  being written, or whose dots are open, is left alone until the player is done. So a reply, a like, a post taken down and a block show on everybody's
  open page within one round. The `viewcommentary` hook runs on what the answer has as on the page. When more than 25 are waiting the script adds none and shows one
  line after the list, "New messages are waiting." with a Refresh link of its own (`data-rz-feed-refresh`; the pager's until maintenance task 96)
  as a button (`p.rz-comment-waiting`), and stops.
  Since maintenance task 97 the script says what it shows (`data-rz-feed-told`: for each post 12 letters made of its words, likes, replies and buttons, never of its
  age), and the answer leaves out each post that is the same, so an answer with nothing new is under 100 bytes (before: every shown post's markup each time).
  It stops on any answer but a 200 or a 429 (whose Retry-After it waits), on a network error and after 15 minutes
  without a key press, click or touch; a hidden tab does not ask, and shown again it asks once. Once it has stopped for good the page says so over the posts:
  "New messages have stopped coming in." with Refresh beside it, in the same line's look (maintenance task 97; until then it stopped without a word). The list gets
  `aria-live="polite"` and `aria-relevant="additions"` when the feed starts, so a screen reader reads each new row
  without moving the focus. No inline script or style, no `eval`; the markup from the feed's JSON is the one
  `innerHTML` the feed writes.

  The buttons where scripts run (maintenance task 96): a heart changes in place, by a POST to the feed that answers whether it is liked and how many like
  it, and if that fails the form is sent as without a script; "See All" opens in place and the focus goes to the first reply that came; an open
  menu closes at a click beside it and at Escape, which puts the focus back on the dots; the bubble puts the focus in its box.

  The times move on (approved by Jim on 2026-12-22, maintenance task 55; before: each stayed as it came, "7s" for as long as
  the page was open). The feed's answer has the server's time (`now`), and after each answer the script writes every relative
  time in that list anew by it, never by the browser's clock, into the text that is there, so a screen reader says nothing.
  The list brings the words, translated: `data-rz-ago-now`, `-m`, `-h` and `-d`, for a player who reads Relative Time alone;
  Real Time and None stay as the page wrote them.
- **Commentary pager** (task 10). Part of the talk's foot (`.rz-talkfoot`) since maintenance task 96, which has Older and Newer at the left, where there is such a
  page, and at the right "Powered by Bonumark Stream", the name a link, in `--muted` at `--size-small`. Refresh is in the row only for a browser without
  scripts, in a `<noscript>`. Until then the row was under the box, with Refresh always, and it was: three buttons since Jim's decision of 2026-12-19 (maintenance task 36): "Older"
  (1.1.2's Previous link, the next page back), "Refresh" (1.1.2's Refresh link, its count kept) and "Newer" (1.1.2's
  Next link) as a row of 44px secondary buttons, 8px apart, wrapping; each an `<a class="button">` with 1.1.2's link, key and target.
  First Unseen and Last Page went. Older and Newer show only when there is a page to go to, and Refresh always does
  (approved by Jim on 2026-12-22, maintenance task 55; before: a page that does not exist was the same label as a `<span>`
  with `aria-disabled="true"`, `--muted` with a `--border` outline, and Older led to an empty page when a talk had exactly
  one page of comments). The row is a `<nav>` named "Comment pages", 8px under the box (before: 12px). None is
  primary (Post is the page's primary). Mail's and the admin pagers (`rz-pager` elsewhere) are unchanged. The Crier's Board's,
  since maintenance task 69, shows Older and Newer only where they lead somewhere (before: the other one greyed).
- **A place to talk** (approved by Jim on 2026-12-22, maintenance task 55; before: the place's story, then the talk under it).
  `resurrection_talk_place()` in `lib/commentary.php`, for a page whose talk is what a player comes for: a heading
  (`h2.rz-talkplace-head`), the talk, and a short line right under the box (`.rz-hint`, `--muted`). The page's
  story follows it (`.rz-daystory`, in `--text`), then what its hook prints. The
  short line is there only where the box is: not for a muted player. Where a module closes the talk
  (`blockcommentarea`) none of it shows. The first three, and the two of maintenance task 96:
  - The gardens (`gardens.php`): "In the Gardens"; "For roleplaying and peaceful conversation."; then both paragraphs of the
    story, without the two empty lines over the first, and what the `gardens` hook prints. An event's own text stands over
    the talk, and then there is no story, as before.
  - The Veteran's Club (`rock.php`): "The Veterans"; "Only dragon slayers see this door."; then the club's whole text, in
    `--text` (before: `` `4 ``), and what the `rock` hook prints. For a player who has not slain the Dragon the page is
    "Curious Looking Rock" (before: "Curious looking rock"), with its three sentences and no talk.
  - The inn's tables (`inn.php?op=converse`): the title "The Common Room" (before: the inn's name), one way out, the inn (before:
    the village too), "At the Next Table", no short line; then "You stroll over to a table, place your foot up on the bench
    and listen in on the conversation.", in `--text` with a period (before: over the talk, in the inn's violet, with a
    colon). With the talk closed that line is not there, as before.
  - The Dark Horse's tables (`forest.php?op=tables`): "Etchings in the Table", the box "Add your own etching", the talk, then "You examine the etchings in the
    table." (before: that line over the talk, with a colon).
  - The clans' waiting area (`clan.php?op=waiting`): "The Waiting Area", the talk, then its story, whole (before: the story first).
  - **The first screen.** At 390 by 844 the heading, the box and its button stand on the first screen, above the tabs, and at 1280 by 650 the box with
    the newest post under it (until maintenance task 96 the box stood under three comments of one line each, its button ending at 642 pixels).
  The village's talk is one too since maintenance task 56, beside the village's words ("In the square" above).
- **Buy lists** (task 10, Jim's review of task 9; changed by maintenance task 58, approved by Jim on 2026-12-22). Buying is on a
  row's button ("The shops' card and row" below). Before: in the weapon and armor shops an item the player could afford was
  its buy form's button drawn as a link, `--accent` text in bold with no fill or outline (`rz-shop-link`), its tap area the
  whole table row, an item they could not afford was plain text, and there was no primary on the page; the stables' and the
  camp's lists were rows of the menu.
- **The shops' card and row** (approved by Jim on 2026-12-22, maintenance task 58; `lib/shop_view.php`; there was none). The
  weapon shop, Pegasus Armor, the stables and the Mercenary Camp. In this order: what you have, what's for sale, then the story, whole, in `--text` with its color codes
  gone, as the village has it (before: the story first, in its own colors). A shop's texts still come through `weaponstext`,
  `armortext`, `stabletext` and `mercenarycamptext`, so another race's own words get the same. One function makes the row
  and one the card; the markup is code's, so a host's older template and the safe frame have it. The way out is the village
  beside the title; a page has a menu column only when a module adds a link to it (before: a menu column of rows).
  - **The card** (`.rz-yours`, `--raised`, `--radius-control`, 14px 16px): a 40px icon, the name (18px bold), one line under it
    (15px, `--muted`), and at the right what you can spend or do.
  - **A row** (`li.rz-ware`, `ul.rz-wares`, 52px at least, a 1px `--border` under it): the name (17px, weight 500), one line about
    what it does for you, its description where it has one (italic, `--muted`; then the line is in `--text`), and at the right a
    button, 116px wide at least and 48px tall (104px on a phone), with what it does over what it costs ("Buy" over "2,430 gold",
    bold over 14px). The price is what you really pay, the worth of yours taken off; where yours is worth more, what comes back
    ("1,575 gold back"). Every number has its comma; a price of nothing is not shown (before: the item's value, `2430`, and the
    trade-in in the story alone). A button's name for a screen reader says what it buys ("Buy Hatchet, 3,240 gold"). Buying is
    on the row: each form is the POST it was, with a one-use token and a scope of its own, sent once from a page, made last so
    that it fits the player as the page saves them, and bound to the price its button says (before: in the weapon and armor
    shops and the stables not bound to it, so that a price the staff raised after the page was drawn was paid without a word).
  - **What you can't pay for** (`.rz-short`) has no button: it is gray, says what it costs and how short you are ("5,040 gold",
    "840 short"; "6 short" of gems; in two monies each by name), and the name is `--muted` (before: plain text in the table, or
    a row of the menu with no link).
  - Where gold is what's short somewhere on the page and there's gold in the bank: "You have 3,741 gold in the bank."
    (`.rz-banknote`, 15px, `--muted`; there was none). Nothing scrolls sideways at 320px or wider; there is no table.
- **The page after a purchase** (approved by Jim on 2026-12-22, maintenance task 58; before: the shop's words alone, and no
  shop). What just happened stands at the top (the answer, above): a headline that names the thing ("Your New Hatchet",
  "You Sold Your Pony", "Mortimer teh javelin man Joins You"), the game's own words whole with their colors, and what you
  gained as numbers (the weapon's damage and how much more; the armor's defense; a mount's forest fights a day and its rounds;
  what a sale brought; a hired companion's attack, defense and hit points; what a healing gave). Under it is the page as it is
  now: the card, what's for sale, what you have left. The story is not told again. At 900px and below the menu, where a module
  adds one, stands under it, as after a fight.
  - **A weapon, a piece of armor or an animal withdrawn since the page was drawn** is answered on the shop: "Nothing Bought",
    the shop's own line (for a weapon or armor with "Try again?" as its last line; before: a link of that name) and the shop as it
    is now under it. Nothing changes.
  - **A press refused because something changed** says why, when the game has a reason that is true now: the status is 409,
    nothing changes and the way back is the shop (the small page). Out of reach now: the shop's own words for that (MightyE's
    and Pegasus's story of the theft, on a page of its own with no shop under it and the village as the way out, since it ends
    in the street; Merick's sideways look; the surgeon's three lines); for a companion you would now lead too many, "It seems no
    one is willing to follow you."; with no mercenary offered at all, the camp's line for that; no longer offered, when something
    of yours changed too, the shop's own line. With no reason true, the refusal is as before.
- **The question before a sale or a trade** (approved by Jim on 2026-12-22, maintenance task 58; `stables.php`; before: the
  page's picture, Merick's question, and "Yes" and "No" in the menu). A page without a picture, the card that asks
  (`.rz-ask`): "Sell Your Pony?" or "Trade Your Pony for the Gelding?", what you get or pay ("You get 4 gems.", "You pay 6
  gems."), how your forest fights a day change, then Merick's own question whole in `--text`; "Sell It" outlined in
  `--damage`, or "Trade", and "Keep Your Pony" back to the stables. The way out beside the title is "The Stables"; the village
  is not offered there. On a phone the two buttons are each across the card.
- **The weapon shop and Pegasus Armor** (approved by Jim on 2026-12-22, maintenance task 58; before: the story, then a table of
  Name, Damage or Defense, and Cost). The card: "Your Broadsword", "Damage 8. Worth 1,800 gold in trade.", and "6,000 gold"
  over "to spend, trade-in included"; an item worth nothing in trade says only its damage, and "4,200 gold" over "to spend".
  "Better Than Yours": each with more damage (defense) than yours, in the table's order, "Damage 9 +1" (`--health`); with none,
  "Nothing here is better than yours." Then "8 more that are no better than yours", folded closed with no script
  (`details.rz-weaker`): each says what you'd lose ("−1", `--damage`) and gives gold back where it does; every item that could
  be bought can be. `modify-weapon` and `modify-armor` hold as before: `skip` leaves the row out, `unavailable` shows it
  with no button, `alternatetext` stands in the price's place.
- **The stables** (approved by Jim on 2026-12-22, maintenance task 58; before: the story, the offer line, and the menu's
  "Examine" rows, a page of each animal, "Buy this creature" and a page with one button). The card, when you have an animal:
  "Your Pony" (or its own name), "1 more forest fight a day. Fights beside you for 20 rounds." (fewer fights, no extra fights,
  "Fights beside you all day." for rounds of -1; a stored buff that cannot be read says nothing), "Sell" over what you get,
  which asks first, and where feeding is on and the animal has not been fed today, "Feed" over its price, which can be pressed
  with too little gold, since Merick answers. The rows under their category ("Horses"), in the menu's order, with the
  description; "Prices have your Pony's 4 gems taken off." under them; then "Merick offers you ..." as before, then the story
  with what `stables-desc` prints in its place. The first animal is bought from its row; with one of your own the button is a
  link that asks, "Trade Up" when it costs more than yours did (gems, then gold), "Trade" when it doesn't. One you can't pay
  for is a quiet underlined link in the price's place to the same address, and the answer is Merick's sideways look, with
  nothing asked and nothing taken. The Examine page and the page with one button are gone: their addresses show the stables,
  for an animal not offered with "Ach, thar dinnae be any such beestie here!" over them. One of the Examine page's five
  remarks ends the answer after a purchase.
- **The Mercenary Camp** (approved by Jim on 2026-12-22, maintenance task 58; before: the hires and the healing as rows of the
  menu, each to a page with one button, and "Return to the camp"). The wounded stand first, only while someone is hurt: the
  heading "Heal a Companion", the surgeon's lines, then a row each, the name, "42 of 180 hit points" and "Heal" over its price;
  when one can't be paid, how short you are, and the surgeon's three lines for an empty purse under the rows. Where a module
  blocks the healing, as the dwarves' city does, none of that shows. Then the heading the menu had, "Hire a Mercenary" ("Buy a
  Beast" in the dwarves' city), the camp's own line, and a row each: "Knight. 21 attack, 17 defense, 180 hit points.", as a hire
  makes them at your level and as `alter-companion` changes them, the description, and "Hire" ("Buy" for the dwarves) over the
  price, or "Already with you" in its place. The page with one button and "Return to the camp" are gone.
- **The bank** (approved by Jim on 2026-12-22, maintenance task 59; `bank.php`, `lib/bank_page.php`; before: the story, a menu
  of "Withdraw", "Deposit", "Take out a Loan" and "Transfer Money", and a page each for a deposit and a withdrawal). One page,
  in this order: two tiles (`.rz-facts-two`), "3,741 gold" over "In the bank" and "1,457 gold" over "On you", in debt "You owe"
  in place of the first; the gold button "Deposit It All" over what's on you, not there with nothing on you, in debt "Pay Off
  the Debt" over the debt, or "Pay What You Have" over what's on you when that's less; "Or an amount", one box with "Deposit"
  and "Withdraw" beside it (`.rz-bankform`), in debt "Pay" alone; under it 1.1.2's "Enter 0 or nothing to deposit it all" and,
  out of debt, "Enter 0 or nothing to withdraw it all" (`.rz-bankhint`, one line where there is room); "Send Gold to a Player"
  and "Take Out a Loan" (in debt "Borrow More") side by side (`.rz-also-two`), each only where the menu had it; when the bank
  pays, in plain words, only what is true under the host's settings and this balance ("Gold in the bank is safe when you die.
  It earns interest each new day, if you had 4 forest fights or fewer left."; at or over the limit for interest, that the bank
  pays nothing on that much; in debt, "Your debt grows with interest each new day."); then the story, whole, in `--text`, ending
  with the deposit's line about your pockets and, out of debt, the withdrawal's question. The keys D, L and M stay with their
  buttons (W went with its page). Enter in the box deposits; either button spends the box's one token, which cannot borrow.
  The way out is the village, and there is no menu column unless a module adds a link.
- **The bank after a press** (approved by Jim on 2026-12-23, maintenance task 59; before: Elessa's words alone). The answer at
  the top: a headline ("500 Gold Is in the Bank", "700 Gold Is on You", "Your Debt Is Paid Off", "30 Gold Paid on Your Debt",
  "100 Gold Borrowed", "100 Gold Sent to Yeoman Corwin"), Elessa's words whole with their colors and every number with its
  comma, then the bank as it is now; the story is not told again. Too much on you or in the bank is an answer there too ("Not
  Enough on You", "Not Enough in the Bank"), ending with Elessa's balance line from that page, with what was typed still in
  the box. A press refused because the account changed since the page was drawn says "Your account changed. Return to the bank
  and try again." and leads back to the bank (409; before: "That action has expired" and the village).
- **Send Gold** (approved by Jim on 2026-12-22, maintenance task 59; `bank.php?op=transfer`; before: "Transfer Money:", the
  policy, two bare boxes and "Preview Transfer", and a menu). The title "Send Gold" and "The Bank" beside it; the two tiles,
  "On you" first; "To", with 1.1.2's words about partial names under it; "How much", with the limits as they are now under it
  ("From 8 to 200 gold today, and no more than 25 for each of their levels."); "Next"; then Elessa's policy lines, whole. What
  can be known before a name is looked for (debt, too little gold, over the day's limit, under your level), and nobody or
  more than a hundred found, is said on this page in Elessa's words, over it, with what was typed still in the boxes. In debt,
  opening it shows her refusal and no boxes, as before.
- **Who gets the gold** (approved by Jim on 2026-12-23, maintenance task 59; before: one name and "Complete Transfer", or a list
  to choose from). "You typed "co". Who gets the 100 gold?", then a player's row for each, without a link: the portrait, the
  name, "Level 9 Elf", and "Send 100". One who can't take that much has no button, and the row says why: "75 at most", or that
  they can't take more today. You are not in the list; when only you are found, Elessa's line says so on Send Gold. When one
  is found, it is this page with one row, and where they can't take it, her line stands under the row. Under the rows: "It
  leaves your hand, then your account. You can't take it back."
- **The loan** (approved by Jim on 2026-12-22, maintenance task 59; `bank.php?op=borrow`; before: the balance, the question and
  a box in a row, with a menu). "Take Out a Loan" ("Borrow More" in debt) and "The Bank": "At level 8 the bank lends you up to
  160 gold." (and, in debt, what you owe of it already) "You owe interest on it every new day."; "How much", a box that must be
  filled in, with what comes out of the account first under it where the balance is above 0; "Borrow"; then 1.1.2's three lines,
  whole.
- **Dag** (approved by Jim on 2026-12-22, maintenance task 59; `runmodule.php?module=dag`, `modules/dag/table.php`; before:
  his greeting with a menu, a page with a table of seven columns, and a page with the form, in violet). One page, under its
  title, with the inn beside it: his answer about the price on your head, whole; "Wanted", with "By Bounty" (the order it opens
  in) and "By Level" beside it when more than one is wanted: a player's row each, added up by player, the name a link to their
  page, the bounty a chip after it ("1,350 gold"), and one line, level, where they are or "online now", when they were last
  on, and "in the Shades" for the dead, gray; "Nobody is wanted."; "Set a Bounty": "Who", "How much gold", "Set the Bounty",
  and "50 to 200 gold for each of their levels, level 3 or higher. Dag takes 10% on top. You can set 5 more today." with the
  host's numbers (his line about today's bounties in the form's place once there are none left); then his talk, whole, from
  the three pages it came from. The whole name or the login, in any case, sets it at once. Part of a name shows who it is
  first, on a page whose way out is "Dag": his line, and a row for each with "Set 500" over "550 gold", what it really costs.
  After one is set: "A Bounty on Yeoman Corwin", his words whole, what you paid as a number, and the page without his talk.
  Each of his refusals is an answer at the top, with what was typed still in the boxes. A press after the gold or the day's
  count changed says "Your account changed. Return to Dag Durnick and try again." What a module adds in `dagnav` is in the
  menu.
- **The inn** (approved by Jim on 2026-12-22, maintenance task 60; `inn.php`, `lib/inn_view.php`; before: the groups "Other"
  with "Get a room (log out)" and "Things to do", sentence case, and the story in the inn's violet). One group, "Things to Do"
  (before: "Things to do" and "Other"), in today's order: "Converse with Patrons" (before: "Converse with patrons"), "Talk to
  Cedrik the Barkeep", what the modules add, then "Get a Room (Log Out)" last (before: "Get a room (log out)", in "Other", over
  the group). Every key is what it was: the room's link takes its key first, as it did, and only its row moves. The way out is
  the village. The story is whole in `--text` (before: `` `V `` violet), the time in bold; "You lose a charm point." keeps its
  red. What the `inn-desc` hooks print stands in the story, after its words; what `inn` hooks and the events print stays in its
  place. On a phone (`--breakpoint-phone`) the picture, then the links two across, each a 1px `--border` button on `--panel`
  without the card, the keys or, with one group, the heading (before: rows in the menu's card), then the story; on a desktop
  the menu stays at the left.
- **The barkeep** (approved by Jim on 2026-12-22, maintenance task 60; `inn.php?op=bartender`; before: his talk in violet and a
  menu with "Bribe", "Gems" and the drinks, each "Ale  (80 gold)" to a page that asked "Buy Ale for 80 gold?"). The title "Cedrik
  the Barkeep" (before: the inn's name), the way out "The Inn" (before: the village too). In this order: "Drinks", a row each
  (the shops' row) with its name, one line about what it does, and "Drink" over "80 gold"; one press buys it. One you can't pay
  for has no button: "80 gold", "75 short", a quiet link to the same address, whose answer is "Not Enough Gold" with the game's
  line. Over the host's limit, the words stand in the rows' place ("Pounding your fist on the bar, you demand another drink, but
  Cedrik continues to clean the glass he was working on. ..."); with nothing to serve, "Nothing is on tap here today."; after
  the day's hard drinks, his line once, under the rows. Then how drunk you are (`.rz-banknote`), "You now feel almost drunk. 33
  of 100.", the number only above 0. Then "What Else He Has": the links under his name in the menu, whichever module added them,
  as quiet buttons with their keys, the keys not shown on a phone (`.rz-also.rz-else`): "Magic Elixirs, 2 Gems Each" (before: "Gems"; without the price when
  they differ) with G, "Bribe Him to Talk" (before: "Bribe") with B. Then his talk, whole, in `--text`. A menu column only when a
  module adds a link elsewhere.
- **A drink's line** (maintenance task 60, `drinks_line()`): written from the drink's own row, so a host's drink describes
  itself. Attack, damage and defense more or less in percent, for how many rounds; "foes who hit you are hurt back"; whether it
  heals, hurts or may do either, and adds, costs or may do either to forest fights; "may" for a chance, and never the chances.
  A modifier that is not a plain number says nothing. The bundled three: "25% more attack for 10 rounds. May heal you or add a
  forest fight."; "10% more attack, 50% more damage and 10% less defense for 12 rounds. May heal or hurt you, and may add or
  cost a forest fight."; "30% more damage for 15 rounds, and foes who hit you are hurt back. May hurt you or add forest fights."
- **The bar after a drink** (approved by Jim on 2026-12-23, maintenance task 60; before: the pour alone, on a page with "Return
  to the Inn" and "Go back to talking to Cedrik"). The answer at the top: the drink's name; "Pounding your fist on the bar, you
  demand another drink." and his words whole; what it brought or cost as numbers with the game's line under each ("+10", "You
  feel healthy!"; "-1", "You feel lethargic!"), the box in `--damage` when it only cost. Under it the drinks as they are now,
  how drunk, then "Go Back to Talking to Cedrik" (before: "Go back to talking to Cedrik") in place of his other links, the way
  out "The Inn". His talk is not told again. At a module's bar (the dwarves' "Great Kegs of Ale"): its title, its rows, "Return
  to the Bar", the village as the way out. The dwarves' bar itself shows the rows, then its two lines of story (before: the
  story, then a menu), and its words for everything its `drinks-text` gives.
- **The elixirs** (approved by Jim on 2026-12-22, maintenance task 60; `modules/cedrikspotions.php`; before: one box "Give him
  how many gems?", five radio buttons and "Give", under violet). The title "Magic Elixirs" (before: the inn's name), the way out
  his bar, "Cedrik" (before: "Return to the Inn" and the village). His line about gems and the price, "You have 6 gems.", "And
  What Do You Wish For?", then a row each in today's order, only those the host has on: the name, what one does from the
  settings, "Drink" over "2 gems"; one press gives one. "1 more charm."; "1 more max hitpoint, permanent." (or "until you slay
  the Green Dragon."); "Heals you completely, then adds 20 hitpoints."; "You lose your specialty and choose another on your next
  new day."; "You lose your race and choose another on your next new day. You're sick for 10 rounds, with 25% less attack and
  25% less defense.". Forgetfulness and Transmutation ask first, in the row, in a `<details>` part that opens with no script:
  what you lose and until when, then "Yes, Drink It" over the price. One you can't pay for has no button: "2 gems", "1 short".
  Under the rows, closed, "Give Him More at Once": 1.1.2's box, "Give him how many gems?", the wishes and "Give". After a press
  the answer stands at the top ("A Vitality Elixir", his words whole, "+1" with "max hitpoint"; before maintenance task 61
  "max hitpoints" for one, and "temporary hitpoints" the same), then the rows as they are. A question opened in a row leaves its
  "Drink" button where it was pressed, at the row's end (before task 61 it jumped to the left, the row's button rule taking the
  margin that held it).
- **A room for the night** (approved by Jim on 2026-12-22, maintenance task 60; before: the story and two menu rows, each to a
  page with one button). The title "A Room for the Night" (before: the inn's name), the way out "The Inn" (before: the village
  too). "Sleep here and it's far harder for anyone to attack you than in the fields. Taking the room logs you out."; the gold
  button "Take the Room" over "97 gold" (G); "Pay from the Bank, 102 Gold" (P) where the bank holds enough, with "5% more, for
  the transaction." (a flat fee "10 gold more, for the transaction."; no fee, nothing), gold when only the bank does; then
  1.1.2's story, whole, in `--text` with its own numbers. Where the purse is short: "97 gold", "1 short", a quiet link whose
  answer is "Aah, so that's how it is". Already paid today: his line and one gold button, "Go to Your Room". What `innrooms`
  prints stands under the buttons, before the story. The page with one button is gone; its two addresses show this page.
  - **With nights paid for at the lodge** (approved by Jim on 2026-12-25, maintenance task 87; before: two ways to pay). "Use a
    Paid Night" over "10 left from the lodge" is the gold button (G); "Take the Room" over "97 gold" (T) and "Pay from the Bank"
    over "102 gold" (P) stand quiet beside each other under it, 56px high, each only where it can pay, across the page and one
    over the other at 600 wide and below. With none left the page is the one above.
- **The inn's presses** (maintenance task 60). Each form has a one-use token and a scope of its own, bound to the price its
  button says, is sent once, made last, and gets the page its first press gave when sent again. A press refused because
  something changed says why in the game's words (too little money, too drunk, too many hard drinks, "Your situation changed.
  Return to the inn and ask again."), 409, nothing changed, the way back to the place; where no reason is true, the refusal is
  the one of before.
- **A bribe** (approved by Jim on 2026-12-22, maintenance task 61; `inn.php?op=bartender&act=bribe`, `lib/inn_view.php`; before:
  1.1.2's lines in violet, six rows of the menu, "1 gem" to "800 gold", and a page with one button for each). The title "Loosen
  His Tongue" (before: the inn's name), the way out "Cedrik" (before: "Return to the Inn" and the village). "Pay Cedrik and he may
  tell you **who's sleeping upstairs**, let you **switch your specialty**, or teach you **colors**." with only what the host has
  on, then "More is better. He keeps it either way."; "How much would you like to offer him?"; "Gems, You Have 6" over "1 Gem",
  "2 Gems", "3 Gems" and "Gold, You Have 1,457" over the three amounts for the level, three across (`nextthree`), keys 1 to 6
  (before: the keys 1, 2, 3, 8, 4, 0). One press pays. An offer you can't make has no button: "3 Gems" over "1 short", a quiet
  underlined link to the same address (`.rz-inn-cant`), whose answer is "Not Enough Gems" (or "Gold"), "You don't have 3 gems!"
  and "Cedrik stands there staring at you blankly.". Under the offers his two lines, whole, in `--text`. The page with one button
  is gone; its six addresses show this page. The chances are shown nowhere.
- **What a bribe brings** (approved by Jim on 2026-12-23, maintenance task 61; before: the line alone, in violet, and what he
  offers as rows of the menu under "What do you want?"; a loss, his words and "Talk to Cedrik again"). Where he takes it: the
  title "Cedrik Will Talk", the answer "It Worked" with his words whole, then "What Do You Want?" over "Who's Upstairs?" ("Who
  sleeps here, and which key"), "Tell Me About Colors" ("For what you say and your name") and "Switch Specialty" ("Choose
  another, today"), two across (`.rz-inn-choices`), each only where the host has it on, with today's keys W, T and S; then "He
  answers one question.". Where he doesn't: the title stays, the answer in `--damage`, "Your Gem Is Gone", "Your Gems Are Gone"
  or "Your Gold Is Gone", his words whole, and the six offers under it.
- **Who's upstairs** (approved by Jim on 2026-12-23, maintenance task 61; `act=listupstairs`; before: the inn's name, a menu of
  "Refresh the list", the village and the inn). The title "Who's Upstairs", the way out "Cedrik", his line about the keys, the
  player fight's list as "The player fight's list" has it, then "Refresh the List", a quiet link in the page with R.
- **Colors** (approved by Jim on 2026-12-22, maintenance task 61; `act=colors`; before: 1.1.2's lesson in violet, a box and
  "Try" in the middle of it, under it "You entered" and "It looks like" even when empty). The title "Colors", the way out
  "Cedrik". "Put a mark before your words and they take its color. It works wherever you talk."; the fourteen as tiles
  (`ul.rz-colors`, `--raised`), the mark in `--text` and "Words" in its color, three across on a phone; "On a phone it's among
  the symbols. On an iPhone, hold the apostrophe key." (`.rz-hint`); 1.1.2's "You can practice below:" as the box's label,
  what was typed still in the box, "Show Me"; once something was typed, "You entered ..." and "It looks like ..." on
  `--raised`; then his lesson whole, in `--text`, with its two lines of samples in their colors. His line that the mark is found
  above the tab key stays.
- **A new specialty** (approved by Jim on 2026-12-23, maintenance task 61; `act=specialty`; before: the story in violet, then
  his question and a row of buttons, the player's own among them). The title "Switch Specialty", the way out "Cedrik". "What new
  specialty did you have in mind?"; a button for each but the player's own, two across, with D, M or T and one line: "The dead
  fight beside you", "Healing, an earthen fist and lightning", "Tricks, poison and a backstab"; with none, "There's no other
  specialty for you to choose."; then the story, whole. After the press: the answer "Your New Specialty: Dark Arts" with his
  words whole, and under it "Go Back to Talking to Cedrik". Each button is a form with a one-use token of its own.
- **Violet and Seth** (approved by Jim on 2026-12-22, maintenance task 61; `modules/lovers.php`; before: the inn's name, the
  story in violet, "Flirt" in the menu and a button each, sentence case, and the village). The title is her name, or his, the way
  out "The Inn". "She has a moment. You can try once a day." ("He"); the seven tries as buttons, two across on a phone and three
  wider (`.rz-inn-tries`), each over what it can cost: "Nothing to lose" (the first three), "Can cost you charm", "Costs 2
  fights, or charm", "A no ends your day's fights"; "Each one asks for more charm than the one before. Win her smile and you
  gain some."; then the story, whole (his page has none). Married: "Spend some time with Violet?", the gold button "Visit" over
  "Can cost you charm". The line about cost is the same for everyone: it never says how much charm the player has.
- **What either answers** (approved by Jim on 2026-12-23, maintenance task 61; before: the lines alone, under violet). The
  answer at the top, its headline the try's own name ("Kiss Her Hand", "Visit"), the words whole with their colors, then what it
  brought or cost as numbers with 1.1.2's line under each ("+1", "You gain a charm point!"; "-2", "You feel exhausted!"), gold
  where it went well, `--damage` where it didn't; under it "You think you had better not push your luck with Violet today.". A
  second visit that day is her page with that line and nothing to press (before: "Lovers is unavailable. Nothing was
  changed."); a press that comes too late gets the line with 409, and the way back to her.
- **A chat** (approved by Jim on 2026-12-23, maintenance task 61; `op=chat`; before: the story in violet, the questions as rows
  of the menu, and after one no more). The title "A Chat With Seth", or "Gossip With Violet" for a woman, the way out "The Inn".
  The two questions as links drawn as buttons, two across, with today's keys, "Ask About Your Manliness" over "He says what he
  thinks" ("Ask If Your Chain Mail Makes You Look Fat" over "She says what she thinks"), then the story. After one, what was said
  at the top, headed by the question, and the two questions under it. A chat changes nothing and stays a GET.

- **The pages of the dead** (approved by Jim on 2026-12-22, maintenance task 62; `lib/graveyard_view.php`; there was
  none). The Shades, the graveyard, a torment, the mausoleum and who to haunt. The markup is code's, not the template's, so a
  host's older template and the safe frame have it. The game's lines are all there; the stories are in `--text` with their
  color codes gone (before: red, violet and white as 1.1.2 coded them), and the lord of the dead's name keeps its own. Every
  form is made last and bound to the player as the page saves them. A refused press leads back to where it was pressed, the
  graveyard or the mausoleum (before: an expired form led to the Shades), and says why with one of the game's lines when one
  is true; the status is 409 and nothing changes. A form sent twice gets the page its first press gave.
  - **The favor bar** (`.rz-favor`, `--raised`, `--radius-control`, 14px 16px, a 36px favor icon): "40 favor with Ramius. 60
    more and he'll bring you back to life.", at 100 or more "140 favor with Ramius. He can bring you back to life now.", the
    first part bold, the name the host's, and under it a bar full at 100 that only pictures the words (`aria-hidden`).
  - **The Shades** (`shades.php`; before: the story, the talk, and every way as a menu row with "Return to the news" first
    under "Places"). No way out. "You're dead. Your next day begins in 1h 5m, and you wake up alive." ("5m" in the last hour);
    the favor bar; "Go to the Graveyard" in gold over "6 torments left. Each one you win earns favor" ("1 torment left",
    "No torments left today" alone), and beside each other "Daily News" and "List Warriors", keys G, N and L; the story,
    with what the `shades` hook prints; "Nearby, some lost souls lament." and the talk headed "Lost Souls Lamenting Nearby"
    (before: that line with a colon, over the talk); then "New Player Help" and "Log Out" as quiet links (before: menu rows;
    "Log out" had a key, now none). Staff links have a menu column, under "Superuser"; a player has none.
  - **The graveyard** (`graveyard.php`; before: the story, then "List Warriors", "Return to the Shades" and "Enter the
    Mausoleum" as menu rows, the search a small button over them). Way out: "The Shades". First the search, gold, "Look for
    Something to Torment" over "6 torments left", key L, one press; with none left, "Your soul can bear no more torment in this
    afterlife. Your next day begins in 1h 5m." (before: the first sentence under the story). Then the favor bar, "Enter the
    Mausoleum" (key M) with "Spend your favor." beside it (below it on a phone), the gold button where there are no torments,
    then the story and what the graveyard's hooks print. "List Warriors" is in the Shades now.
  - **A torment.** The buttons say "Torment" and "Flee", keys F and R, as 1.1.2 said to the dead (before: "Fight" and
    "Run"). A win, a loss and a flight look as the forest's ("A win, a loss and a flight" above), with the same parts; the
    graveyard's story does not follow a win or a loss, though its hooks run as before.
    - **A win**: the answer headed "You Have Tormented Decaying Skeleton!", the foe's last words, "You receive 14 favor with
      Ramius!", "+14 favor" large (before: the line "You have tormented ...! You receive 14 favor with Ramius." under the
      block headed Victory); the favor bar; the next search, gold, and the mausoleum, or at 100 favor the mausoleum first and
      gold with the search under it; on a phone, the mausoleum and the Shades over the tab bar, where Torment and Flee
      stood.
    - **A loss**: the answer in `--damage`, headed "You Have Been Defeated by Decaying Skeleton", 1.1.2's line with its
      "!!!", "You may not torment any more souls today.", "Your next day begins in 1h 5m."; then "Enter the Mausoleum" over
      "Spend your favor." in gold and "Return to the Shades" (before: a line under "Defeat" and the graveyard's menu).
    - **A flight**: "Ramius curses you for your cowardice.", then only when favor was lost "You have LOST 5 favor with
      Ramius." and "-5 favor" large (before: one line, "... You have LOST 0 favor." with none to lose); the graveyard follows,
      with the two places over the tabs.
  - **The mausoleum** (`graveyard.php?op=enter`, and `op=question`, `op=restore` and `op=resurrection` by GET; before: three
    pages, "Question Ramius", "Restore Your Soul (3 favor)" and the rest as menu rows). Title "The Mausoleum", way out "The
    Graveyard". After a restoration his words and what it brought, as numbers, stand on top ("Your Soul Is Restored"), or
    his curse or sigh where the address says why nothing can be restored. Then his answer to your worth, the heading "You
    Have 40 Favor With Ramius", and three rows (`.rz-wares`, as the shops'): "Restore Your Soul" ("Back to 70 soul points,
    your health down here.", "Restore" over "3 favor", or "Free"; with no torments left a note that it won't help until the
    next day, which fills it for nothing; a soul that's whole is a quiet link "Whole"), "Haunt a Foe" ("Try to haunt another
    player. If it works, they lose a forest fight.", "Haunt" over "25 favor"), "Resurrection" ("Back to life now, with 6
    fewer forest fights today.", from the host's setting, "Resurrection" over "100 favor"). What you can't afford has no
    button, "100 favor" and "60 short" in gray; for the soul that is a quiet link to the same address. Then his greeting and
    the chamber, and what the mausoleum hook prints; a module's link has a menu column.
  - **Haunt a Foe** (approved by Jim on 2026-12-22; `graveyard.php?op=haunt`, `haunt2` and `haunt3`; before: a page with a
    box, a table of names, a page with one button). One page, way out "The Mausoleum": his line about the power, "Who would
    you like to haunt?" over a box and "Find" (before: "Search"), the typed name kept in the box; then who was found as
    player rows ("A player in a list"), "Haunt" over "25 favor", one press; a haunted one has no button and the game's line
    says so. Under the rows: "If it works they lose a forest fight on their next day. If it fails, the favor's gone. Either
    way, it's in the news." With less than 25 favor the address shows the mausoleum.
  - **What a haunting brings** (approved by Jim on 2026-12-23; before: the game's line alone, under "The Mausoleum"). Title
    "The Mausoleum", the answer "You Haunted Yeoman Corwin" or "The Haunting Failed" (in `--damage`), the game's words
    whole, "-25 favor" large, then "Haunt Someone Else" while you can pay for it, and "The Mausoleum".
  - **Resurrected!** (`newday.php?resurrection=true`; before: a page of the ritual with a "Continue (100 favor)" button, then
    the day's lines in their colors). One press on the mausoleum's row. The page has the new day's look: "You are
    resurrected! This is resurrection number 1.", the day's first lines, the list ("A New Day" above; its reason says "6 lost
    to coming back", not "lost to low spirits"), "Go On to Degolburg" in gold; under it the ritual's words, then every other
    line of the day, a haunting's among them. The picture is the strip's height where the window is up to 700px high (64px on
    a phone), and the lines stand closer, so that the gold button is on the first screen.
  - **News and the warriors.** A dead player's news has "The Shades" beside its title ("The Daily News"), and the warriors' list leads the dead
    back to the Shades (before: to the graveyard).
  - **The first screen.** At 390 by 844, above the tabs: the Shades' gold button and the two under it, the graveyard's search,
    bar and mausoleum, a round's two buttons, after a win or a loss the answer and the gold button, the mausoleum's three
    rows, three players found, a haunting's answer and both ways on, and "Go On". At 1280 by 650 the same, two rows of the
    mausoleum. Where "The Mausoleum" and its way out share 320px, the title is 21px.
  - **In the text color** (maintenance task 63): the haunting's and restoration's lines and the flight's two were meant to
    stand in `--text`, and turned gray partway or stood gray whole; the number under a flight with them.
  - **The ritual's address** (`newday.php?resurrection=true`, maintenance task 63; before: no way back): the mausoleum's row
    with "The Graveyard" beside its title.

- **The pages of the Green Dragon** (approved by Jim on 2026-12-22, maintenance task 63; `lib/dragon_view.php`; before:
  `dragon.php` and the forest's answer to "Seek Out the Green Dragon"). Her cave, her fight, her fall, your loss, what she
  says and Dragon Points. The markup is code's, not the template's, so a host's older template and the safe frame have it.
  The game's lines are all there; the stories are in `--text` with their color codes gone (before: red, green, yellow and
  white as 1.1.2 coded them), and a name keeps its own. Every form is made last and bound to the player as the page saves
  them. A refused press leads back to where it was pressed: the cave's inside, the fight, her fall or the points (before:
  a press refused at the cave led to the village). A form sent twice gets the page its first press gave.
  - **The cave** (`forest.php?op=dragon`; before: titled "The Forest", with "Enter the cave" and "Run away like a baby" as
    menu rows over "The Forest" and "Return to the village"). Title "The Dragon's Cave", her approach whole in paragraphs,
    then "Enter the Cave" in gold (key E) and "Run Away Like a Baby" over "1 charm" (key R), with no charm no price. Side by
    side under the story; at 600 and below, on a screen 480px high or more, where Fight and Run stand, over the tab bar
    (`.rz-fightbar.rz-cavebar`, two of one width). Each is one press: the first starts the fight, the second lands in the
    inn. No menu, no way back to the forest or the village. `dragon.php` and `inn.php?op=fleedragon` by address are as
    before, each with its button.
  - **The fight** is the fight page ("The fight page" above), with the Dragon's taller picture and no Flee or Run. The first
    page of a fight begun has the story of the cave's inside under the round, after the abilities. "The creature's tail
    blocks the only exit to its lair!" stands last on every page of the fight (before: only for an address typed by hand).
    The special abilities are made last, as Fight is (in the forest and on the road too).
  - **Her fall** looks as a win in the forest ("A win, a loss and a flight" above): the answer headed "You Have Slain the
    Green Dragon!", her final blow and "All across the land, people rejoice!", then one gold button, "Go Closer" (key C),
    then the round (before: the blow under "Victory", and "Continue" both in the menu and as a button). Her address by GET
    shows the same answer and button (before: a page with "Continue" alone).
  - **Your loss** looks as a loss in the forest: "You Have Been Slain by The Green Dragon", 1.1.2's three lines, when the
    next day begins, the gold lost as a number when there was some, then "Go to the Land of the Shades" and "Daily News"
    (before: the three lines under "Defeat", with "Daily news" in the menu). No experience is lost, as before. Where the
    window is up to 700px high, and on a phone after a loss, her picture is shorter.
  - **What she says** (`dragon.php?op=prologue1`, pressed; before: titled "The Green Dragon!", the tale in colors, the extras
    under it, "It is a new day" in the menu). Title "Victory!", "~~ Flawless Fight ~~" under it when it was one, then the
    tale in `--text`, 18px (17px on a phone) with a line's height between its paragraphs and at most 68 characters a line
    (`.rz-tale`). Then what the `dragonkilltext` hook prints, then the answer: "You Are Now Known as Centurion Brannock!",
    the two sentences about the extras, the charm line, and as numbers what the kill gave, read from the account: the
    dragon point, the hit points and the gold you start with, the charm, and the gems when it gave some; then "You keep
    your 18 gems, your mount and your clan.", only what is true. Then "It Is a New Day" in gold (key I). No menu.
  - **Dragon Points** (`newday.php`; before: two lines, a button for each kind or a box of numbers with "Spend" and "Reset",
    and a table of what was spent). "You have 1 dragon point to spend. You earn one each time you slay the dragon, and what
    you choose is permanent." Then a row for each kind (`.rz-wares.rz-points`), its 32px icon, what it does ("+5 Hit
    Points", "+1 Forest Fight", "+1 Attack", "+1 Defense"), what it makes of your number ("32 becomes 37"; a forest fight
    "Every day, from today"), and how often it was chosen ("Chosen 2 times before", "Chosen once before", "Not chosen
    yet"). A module's kinds follow with their own labels and counts; a label a module or a translation changed shows as
    changed; a spend the game does not know stays listed. With one point each row has "Choose", one press. With several
    each row has a number, 0 to begin with, then "Spend 4 Points" in gold and beside it, with scripts, "4 left to place.",
    "All 4 placed. They are spent together." or "1 too many.", and without them "They are spent together.". A total too low
    or too high brings the form back as it was sent, "You placed 2 of your 4 points. Nothing was changed." on top, status
    400. After spending, the next page is the next question, the day or the ritual, with "Your Dragon Points have been
    allocated permanently." on top (before: a page with that line and "Continue").
  - **The first screen.** At 390 by 844, above the tabs: the cave's two buttons; a round's Fight and, under two lines, the
    first two abilities; after her fall and after a loss the answer and the gold button; four rows for one point. At 1280
    by 650: Fight, the answer and the gold button after her fall and after a loss, and three rows of the points. The cave's
    story comes first there, so its buttons stand below.

- **An event's page** (approved by Jim on 2026-12-22 and 2026-12-26, maintenance task 64; `lib/event_view.php`,
  `lib/event_security.php`; before: the search answered with "Something Special!" and a link, "Continue encounter", which led to
  "Continue this encounter?" with one button; the story came next with its choices as menu rows, and each choice led to that
  question again). The fairy, Foilwench, the glowing stream, the mine and Crazy Audrey, in the forest and on the road. The markup is
  code's, not the template's, so a host's older template and the safe frame have it.
  - **It opens by itself**: the search that meets an event leads to its page (before: the two pages between). What the search
    printed before it, the line of a drunk player who sobers up or a `forestsearch` hook's words, stands on top of that page in its
    own colors (`.rz-event-heard`; before: on the page that went). Gold and a gem have no page: the search's own answer is their end.
  - **Its title** is its own: "A Fairy", "Foilwench's Hut", "A Glowing Stream", "An Old Mine", "Crazy Audrey" (before: "The Forest",
    or the road's), and "Something Special!" is gone from it. A host's own event keeps the old title and that line; so did the
    Dark Horse until maintenance task 65 (below).
  - **The story**, whole, in paragraphs of `--text` (`.rz-tale.rz-cavetale`; before: magenta, green, aqua or yellow as 1.1.2 coded
    it); a name keeps its own color, and Audrey's verses keep their lines.
  - **Two presses** under it, side by side, the first gold; at 600 and below, on a screen 480px high or more, over the tab bar where
    Fight and Run stand (`.rz-fightbar.rz-cavebar`, as in the Green Dragon's cave). "Give Her a Gem" over "You have 5" or "You have
    none" (key G) and "Don't Give Her a Gem" (D), the fairy's and Foilwench's (before: "Give her a gem" and "Don't give her a gem";
    with no gem the button still works, since both have their words for it); "Drink" (D) and "Don't Drink" (O); "Mine for Gold" over
    "Takes 1 forest fight" or "No forest fights left" (M; before: "Mine for gold and gems") and "Back to the Forest" (B; before:
    "Return to the forest"); "Play Her Game" (P; before: "Play") and "Run Away" (R; before: "Run away from Crazy Audrey"). No menu
    and nothing beside the title.
  - **Gold or a gem that already waits** (stored before this task, or started by a developer's trigger): "Something Special!" and
    one gold button, "Look Closer" (L; before: "Continue").
- **How an event ends** (approved by Jim on 2026-12-22 and 2026-12-26, maintenance task 64; before: the event's lines in their colors
  over the searches, with the healer and the outhouse in the menu, and nothing of what it brought but in words). In the forest: the
  answer (`.rz-answer`), then the searches, then "Healer's Hut" and "The Outhouse" with what a module adds as quiet links, two across
  (`ul.rz-also.rz-also-two`; before: menu rows), and the village beside the title. The picture is the fight's strip
  (`.rz-event-over` marks the page). On the road "Continue your journey" stands in gold where the searches would.
  - **The answer** is a headline, the event's own words, and what changed as large numbers with their icons: gold, gems, forest
    fights, hit points, most hit points, charm and experience, each the difference in the account, and only what changed. The
    headlines: "Something Special!" (gold and a gem, titled "The Forest"); "A Gift from the Fairy", "Angry Red Fairy Dust", "You Walk
    Away"; "A Slip of Parchment", "She Throws You Out", "You Stomp Away"; "You Have Died", "You Narrowly Avoid Death", "You Feel
    Invigorated!", "You Feel Perceptive!", "You Feel Energetic!", "You Feel Healthy!", "You Let It Be"; "Worthless Stones and One
    Skull", "You Find Gold!", "You Find Gems!", "You Find a Gem!", "The Mother Lode!", "A Close Call", "Crushed Under a Ton of Rock",
    "Too Tired to Mine", "You Leave the Old Mine Behind"; "Two Alike!", "Three Alike!", "Hedgehogs!", "No Two Alike", "You Run, Very
    Quickly".
  - **What was lost** has the red answer, as a lost fight has: the red dust, a death and a near one, the skull, the cave-in either
    way, and no two alike.
  - **A long tale** stands whole under the searches as the page's story, and the answer has the ending's own lines: the stream's when
    it goes badly, the mine's cave-in, and Audrey's three thumps. Every other ending stands whole in its answer.
  - **Audrey's three baskets** (`ol.rz-baskets`) stand over the answer in the order she thumps them, each a picture
    ("Audrey's baskets" under Art) over its color's name in `--text` (before: the names in their colors, in the text alone).
  - **A death** has a lost fight's two ways on, "Go to the Land of the Shades" and "Daily News", and when the next day begins after
    the event's line about tomorrow, "That's in 1h 5m." (before: "Daily News" in the menu alone, and no time).
  - **The first screen.** At 390 by 844, above the tabs: both choices of every event, and the answer with Look for Something to Kill
    after gold, a gem, the fairy, the stream's good ends, the mine and Audrey. At 1280 by 650: the answer and that button after gold, a
    gem and the stream's good ends. A story comes first, so an event's choices may stand below at 1280.
- **The outhouses** (approved by Jim on 2026-12-22 and 2026-12-26, maintenance task 64; `modules/outhouse.php`; before: the story in
  green over a menu, "Toilets" with "Private Toilet: (5 gold)" and "Public Toilet: (free)", and "Hold it" under "Other", each to a page
  with one button, "Continue").
  - **The doors**: two rows (`.rz-doors .rz-wares`, the shops' row): "The Private Toilet", "The cleanest outhouse in the land.", "Go
    In" over its price, and "The Public Toilet", "Hold your breath.", "Go In" over "Free". One press goes in. A purse that is short has
    "5 gold" and "3 short" in place of the button, and the game's two lines about it after the story. Then "Wash your hands after. It
    pays.", while the host's settings make it true, then the story, whole. The way out is "The Forest"; "Hold it", which led there, is
    gone.
  - **Inside**: the titles as they were, the story, then "Wash Your Hands" (W, gold) and "Leave" (L), each one press, where an event's
    two stand (before: menu rows to a page with one button). The outhouses' address shows a visit that has begun (before: the lines of
    one that is over).
  - **After**: the titles as they were, the answer and the searches. "The Wash Room Fairy Blesses You!", "Clean Hands", "A Small Bag of
    Gold", "Soiled and Real Stinky", and "Thrown to the Floor" in red. The line about sobering up stands after it, where the hook prints
    it. A second visit the same day says one of its three lines over the searches.
  - **Gold that is gone** when the button is pressed: 1.1.2's words, "You reach into your pocket and find that your gold has vanished!
    Dejected, you return to the forest." (before: "Outhouse action rejected.").
- **Audrey in the village** (approved by Jim on 2026-12-22 and 2026-12-26, maintenance task 64; `modules/crazyaudrey.php`). Her tile
  on the map, with its price, is the press (before: a link to "Confirm your visit" and a button). The page is "Crazy Audrey's Zoo"
  (1.1.2's title; before: "Crazy Audrey"): the answer, headed with the buff's own name, says what it cost and what it gives, "-5 gold"
  and "+5% defense for 5 rounds", read from the module's buff; then "Look at Her Baskets" in gold (L; before: "Look at Crazy Audrey's
  baskets"), or, to a player who has played with her today, her words about it and the village in gold. With too little gold: 1.1.2's
  "Not having 5 gold, you wander sadly away." (before: "This visit is unavailable."). Her baskets are the event's page with "Play Her
  Game" and "Run Away", and her game ends as in the forest, with the village as the gold way on.
- **Seth's song** (approved by Jim on 2026-12-22 and 2026-12-26, maintenance task 64; `modules/sethsong.php`). "Listen to Seth the
  Bard" in the inn's menu is the press (before: a link to a page with one button). The title is his name, "Seth the Bard" (before: the
  inn's), the way out "The Inn", and no menu.
  - **The song** as the game prints it, whole, 18px: what 1.1.2 printed in its song's yellow is in italics, the rest in `--text`
    (before: all on a page turned violet, `#9900FF`, 3.2:1). A name keeps its color.
  - **What it did**: the answer under it, "It Lifts Your Spirits" or, in red, "That Did You No Good", with the numbers, and none when
    nothing changed (before: in words only). Then "He sings for you once a day.", or "He sings for you 3 times a day.", from the `visits`
    setting (`.rz-hint`). When he sings no more today: his two lines and that hint.
  - **His address** by GET keeps its question, "Listen to Seth the Bard?", and one gold button, "Listen" (L), under the new title.
- **A menu row that is a press** (approved by Jim on 2026-12-22 and 2026-12-26, maintenance task 64; `resurrection_nav_press()` in
  `lib/output.php`; there was none). A module, or the game, says that a link it added is a press. The row, or the map's tile, keeps its
  look, its words, its place and its key, and is a form with a button (`form.rz-navpress`), sent once, with a one-use token; its key is
  a `press` in the page's key map. It has its place in the inn's one group, on the map, on a phone's Go tab, in a host's older template
  and in the safe frame, with the translator's link right before it, and it works with no script.
- **The gypsy** (approved by Jim on 2026-12-22, maintenance task 66; `gypsy.php`; before: a story, a menu's "Pay to talk to
  the dead (160 gold)" leading to a page with one button, and "Forget it").
  - **The tent**: one gold button first, "Talk to the Dead" over "160 gold" (P), which pays in one press and opens the trance;
    then her story, whole, in two paragraphs, and what a module's `gypsy` hook prints. The village beside the title (before:
    "Forget it" in the menu). With too little gold the price over "60 short" stands in the button's place (`.rz-stead`), and
    1.1.2's "You offer the old gypsy woman your 100 gold for your gen-u-wine say-ance..." stands after the price she names.
    A GET of `gypsy.php?op=pay` shows the tent. A press whose purse has grown short gets the same tent, with status 409.
  - **The trance**: "In a Deep Trance" (before: "In a deep trance, you talk with the shades"), "Wake Up" beside the title
    (before: "Snap out of your trance" in the menu); the talk first, under "The Dead" (a place to talk), then 1.1.2's line
    with a period for its colon.
  - Whoever moderates the talk has "Superuser Entry" in the menu, as before.
- **The lodge's door and points** (approved by Jim on 2026-12-22, the door on 2026-12-25, maintenance task 66; `lodge.php`,
  `lib/lodge_view.php`; before: a heading under the title, the guard's story alone, and the Points page's text).
  - **The door**, for a player with no point, at `lodge.php` and its Points page: "A guard stops you at the door. The lodge is
    for members, and **one point** makes you a member. You have none yet."; "How to Get Points", a row each: "Invite a Friend"
    over "25 points when someone you invited reaches level 4." with "Invite" in gold (gone while `refereraward` is 0), and
    "From the Staff" over "They give points when they see fit."; "What Points Buy", what a module's `pointsdesc` hook lists,
    else "There's nothing to buy with points here yet." (before: "None -- Please talk to your admin about creating some.");
    then the guard's story and 1.1.2's words about points, whole. No heading under the title (before: "The Hunter's Lodge").
    No menu, and the village beside the title at every width (maintenance task 66b; before: "Invite Friends", "Points" and the
    way back); with `refereraward` at 0 there is no "Invite", and "Invite Friends" stays in the menu. A member's pages keep
    their menu.
  - **A member's Points page**: "You have 25 points to spend." ("1 point", "no points"), with "You have earned 100 points in
    all." when that is more; "The Lodge" beside the title; the two lists, then 1.1.2's words.
  - The menu's "Referrals" and "Describe Points" are "Invite Friends" and "Points". The room inside is as before (redrawn by
    maintenance task 87, below).
  - "Slay the Green Dragon" over "25 points for each one." is the first row of "How to Get Points" on both pages while The Lodge's
    Book is on and pays for a kill (approved by Jim on 2026-12-25, maintenance task 87; before: "Invite a Friend" was first).
  - "Colors in your name, 100." is the first line under "What Points Buy" on the door and the Points page while the lodge sells
    colors (approved by Jim on 2026-12-25, maintenance task 87b; before: "A name for your weapon, 50." was first).
- **The lodge inside** (approved by Jim on 2026-12-25, maintenance task 87; `lodge.php`, `lib/lodge_view.php`,
  `modules/lodgebook.php`; before: the heading "The Hunter's Lodge" under the title, the story, the talk under it, and "Invite
  Friends" and "Points" in the menu; with The Lodge's Book off the page is still that).
  - "Colors in Your Name" is the first row (approved by Jim on 2026-12-25, maintenance task 87b; before: "A Name for Your
    Weapon" was first): "Everyone sees them, in the talk, the lists and the news." and "Pick Them" over "100 points", or the
    price and what is missing. Once bought, the row's title is the player's name without the title, in its colors, over "Your
    name, in color.", with "Change Them" over "25 points"; bought and plain now, "Colors in Your Name" over "Your name is plain
    now." with "Change Them". A name with no room for a color: "Your name has no room for a color.", gray, and no button. Off
    the shelf at a price of 0.
  - "You have **75 points** to spend."; "What Points Buy", a row each (the shops' row), its line in `--text`: "A Name for Your
    Weapon", "A Name for Your Armor", "A Name for Your Mount" and "Ten Nights at the Inn", with "Name It" or "Buy" over "50
    points" at the end; once named, the row's title is the name, its line says what the shop calls the thing, and the button is
    "Rename It" over "25 points". With too few points the price and "25 short" stand in the button's place, no link. With
    nothing for sale, "There's nothing to buy with points here yet."
  - One line under them, `--muted`: "You get 25 points for each dragon you slay, and for each friend you invite who reaches level
    4.", only what is paid, a number each where they differ; then two links, "Invite Friends" and "Points", 44px high at 600
    wide and below.
  - "Rugged Hunters", the talk as a place to talk, 1.1.2's line under its box; then 1.1.2's story whole, in `--text`, the guard's
    greeting with the points earned and left among it.
  - No menu; a host's module that adds a link on the `lodge` hook brings one back with its link, and what it prints stands under
    the shelf.
- **After a purchase at the lodge** (approved by Jim on 2026-12-25, maintenance task 87; there was none). The shops' answer over
  the lodge's page as it is now: "Your Weapon Is Now Widowmaker" or "Ten Nights, Paid", what J. C. Petersen says, and "−50
  points" on one line, with no icon. A name for a thing the player does not have: "Your Next Weapon Will Be Widowmaker",
  "Your Next Armor Will Be Second Skin", "Your Next Mount Will Be Biscuit" (approved by Jim on 2026-12-25, maintenance task
  87b; before: "Your Weapon Is Now Widowmaker" whatever the player had). Colors: "Your Name Is in Color Now" or "Your Name Is
  Plain Again", what J. C. Petersen says, the name in it in its colors.
- **Colors in your name** (approved by Jim on 2026-12-25, maintenance task 87b; there was none). "Colors in Your Name", "The
  Lodge" beside the title and the lodge's scene.
  - "It costs **100 points**. You have 150." With too few points no link leads here, and the page's address says what is
    missing. A name with no room sells nothing.
  - "How It Looks" (`.rz-looks`), the title and the name as everyone sees them (`.rz-looksname`, `--font-display`, 26px). Right
    under it, only while what is shown is not what the player has, the gold button "Color My Name" over the price, or "Make My
    Name Plain" for no color, 56px high; it buys what is shown.
  - "One color for all of it": the barman's fourteen marks in their order, each a button with the name in that color
    (`.rz-swatch`, `--raised`, 48px high at least), the one shown with the gold edge; it says its color in words to a screen
    reader ("Rowan in light yellow") and whether it is the one shown. A name with color in it has "No Color" as one more. As
    many stand in a line as fit: three at 390 wide for a name of seven letters or fewer, and fewer the longer the name.
  - "Or a color for each letter", closed until used (`.rz-eachletter`, a line above and under it): the box "Your name", with
    the name and its marks; "Put a mark before a letter, and the letters after it take its color. There's room for one on
    every letter of your name." (or "There's room for 3 marks."); "Show Me"; then the fourteen marks, each beside the name in
    its color. What it cannot take stays in the box, edged in `--damage`, with why under it, and the part open.
  - "Only the colors change, never the letters. Your title keeps its own. Changing the colors later costs 25 points." (`.rz-hint`).
  - In a window 700px high or lower the scene is a fight's height and How It Looks is tighter, so that the gold button and
    every color are on the first screen at 1280 by 650; at 390 by 844 it shows the gold button and two lines of colors.
  - **A refused page opens at its reason** (approved with maintenance task 67; before: at its top, the reason 932px down on a
    phone). The box's form ends its address in the reason's id, which only a refused page has, with `scroll-margin-top` so
    that the label and the box stay in view above it; a name shown opens at the top. No script is needed.
- **A name to write** (approved by Jim on 2026-12-25, maintenance task 87; there was none). "Name Your Weapon", "Name Your Armor"
  or "Name Your Mount", "The Lodge" beside the title and the lodge's scene.
  - "It costs **50 points**. You have 75."; the box "Its name", across the page to its form's width, "Up to 30 letters. No
    colors." under it (`.rz-help`); "Show Me", gold. A name it can't take: the box keeps what was typed, edged in `--damage`, and
    what is wrong stands right under it (`.rz-bet-why`).
  - After "Show Me", "How It Looks" (`.rz-looks`: `--raised`, `--radius-control`, 14px 16px), a label in `--muted` and the words
    beside it, over each other at 600 wide and below; then the gold button "Name It Widowmaker" over the price, 56px high, and
    "Show Me Again", quiet, beside it, each across the page at 600 wide and below. The gold button buys the name it says.
  - What the name does for good stands under the buttons (`.rz-hint`). In a window 700px high or lower the scene is a fight's
    height once a name is shown, so that the gold button is on the first screen.
- **Lodge Names** (approved by Jim on 2026-12-25, maintenance task 87; there was none), the staff's, built as the gallery's
  Profiles is: each player's names, the latest first, "Clear" at each, asked on a page from the server. A player with colors
  from the lodge has one more line, "Name colors:" and the name in them, with "Clear" (approved by Jim on 2026-12-25,
  maintenance task 87b; before: the three things' names only).
- **Inviting friends** (approved by Jim on 2026-12-22, maintenance task 66; `referral.php` signed in; before: "Referral Page",
  a paragraph, the link in the text and a table of Name, Level and "Awarded?").
  - "Invite Friends", "The Lodge" beside it, the lodge's picture; "You get **25 points** for each friend who starts from your
    link and reaches level 4." (gone while `refereraward` is 0); "Your link" over a box that can be selected and not changed
    (`.rz-copy`), "Copy it and send it to a friend." under it (`.rz-copy-hint`).
  - "Who Came", a row each (`lib/player_row.php`'s): "Level 1. 3 levels to go", "Level 4. Your points come with the next
    level", "Level 9. Your points came"; with none, "Nobody yet." Then 1.1.2's words about the link, whole.
- **The hats** (approved by Jim on 2026-12-22, maintenance task 66; `modules/haberdasher.php`; before: a page for each of the
  greeting, buying, upgrading and every answer, and the list as a table with columns for the sex and the race).
  - **One page**, at the shop's address and at `op=buy` and `op=upgrade`: "You don't have a hat. They start at **1,000 gold**,
    and more gold makes a grander one.", or "Your size 2 hat is worth **1,200** gold. Deimos wants at least **120** gold to
    improve it."; the box for gold (`.rz-bet`, as the tavern's) under 2.6's question, with "You have 1,457 gold" beside it,
    the least in it, and "Buy a Hat" (B) or "Improve Your Hat" (U) in gold (before: "Buy Hat", "Upgrade Hat"). Where "spend
    all" is on, 2.6's "Enter 0 or nothing..." under it. With less than the least, the least over how short, in the box's place.
  - **A hat worth less than the starting price** (raised since it was made; maintenance task 66b): the least is the larger of
    the improve percent and what is missing to the starting price (before: the percent alone, which was refused). The size
    shown, first line and story, is the stored one (before: the size the worth gives, "size 0" here), and a purchase never
    makes a hat smaller.
  - **The grandest hats in town**: the first three, a row each with its place, portrait, name and "Size 14", the player's own
    marked; "The Whole List" (L) under them, its key badge 8px before its words and, at 600 wide and below, not shown (before,
    maintenance task 66b: against the words, at every width). Then 2.6's story whole, the first page's and the buying or upgrading page's, in the
    text color, Deimos' name in its own; the title is not said again.
  - **A purchase**: the answer over the page, "A Size 2 Hat", Deimos' words whole and the gold spent. **A wrong amount** is
    answered on the page: his words over the box, what is wrong under it in `--damage`, what was typed still in it, with status
    200 for too little, too much or no gold and 400 for what is not a whole number. A form sent twice gets its first page, 409.
  - **The whole list**: 2.6's two lines, "Deimos' Customer Listing", the rows, and "Previous 50", "Page 2 of 5", "Next 50"
    under them as the warriors' list has its pages (before: a link for each page in the menu). "The Shop" beside the title.
- **Travel** (approved by Jim on 2026-12-22, maintenance task 66; `modules/cities.php`; before: "Travel", 1.0's story over
  "Safer Travel" and "More Dangerous Travel" in the menu, each link to a page with one button).
  - "The Road from Romar", the village beside the title; "You have **3 free trips** left today. Something may stop you on any
    road.", with none "No free trips left today. Setting out takes 1 turn, and you have 20.", with neither 1.0's sentence about
    the prospect of walking and no rows.
  - **A row for each village** the travel hook links (`.rz-people.rz-roads`, two side by side from 601 wide): the portrait of
    who lives there, the name, "The elves" (the capital: a human's, "The capital"; a host's race: its word and the unknown
    portrait; a place with no race: no line), "A safer road" in `--health` or "A dangerous road" in `--damage`, told apart by
    their words too, and "Set Out" (its key above 600 wide), a press of its own that pays. A screen reader hears "Set Out to
    Glorfindal, a free trip". Then 1.0's story, whole.
  - The staff's free trip stays in the menu, a press too; no link leads to where the player stands. A module's other links stay
    in the menu.
  - **On a journey**: "The Road to Romar", "You are on the road to Romar.", "Continue your journey" across the page in gold,
    and nothing else to press.

- **The Dark Horse** (approved by Jim on 2026-12-22, maintenance task 65; `modules/darkhorse.php`, `lib/darkhorse_view.php`;
  before: the pages under "Something Special!" with the tavern's name under it, the story in color in a gray block, and every
  choice a row of the menu). The markup is code's, not the template's. The game's lines of story, talk and joke are all
  there, in `--text`; a name keeps its own color. No number, chance, roll, stake or payout changed.
  - **Title**: the tavern's name, as the host has it, outside and in the room; "The Old Man", "The Tables", "Ask About an
    Enemy", "Learn About Colors" on the pages inside. No "Something Special!" (before: it, and the forest's title).
  - **Outside**: the story, then "Enter the Tavern" (gold, E), a link, and "Leave This Place" (L), one press.
  - **The room**: the doors as rows (`.rz-tavern-doors`, each a name over a line, with its key), then the story. "Play the
    Old Man" over the games that are on ("Dice, stones, or five sixes, for your gold") or "Your 200 gold is on the table"
    (P); "Ask About an Enemy" over "The barman knows. 100 gold a name" (A); "Learn About Colors" over "For your name and what
    you say" (C); "Read the Tables" over "What others carved, and room for yours" (R), gone where the `blockcommentarea` hook
    blocks the talk. No menu. "The Forest" beside the title leaves in one press (on the road, "The Road"), and the page after
    says "The Mist Clears" with the game's words over the searches, or over "Continue your journey" on the road.
  - **"Take your Pony to Dark Horse Tavern"** is itself the press and the answer is the room. Its address by GET keeps the
    question and its button, with a way back to the forest.
  - **The tables**: the talk as task 55 draws it, both lines, "The Tavern" beside the title. Every page inside has it.
  - **The old man**: a row for each game, then the story (the shops' row, `.rz-wares.rz-tavern-games`): "Dice" and "Stones"
    with "Play" over "You set the bet", "Five Sixes" with the pot in its line and "Play" over its price. A game a host's
    module adds under "Old Man" has a row too, with its link's words and "Play". The `darkhorsegame` hook is asked as
    before; its links are drawn in the page (`resurrection_inn_pulled()`).
  - **A bet on the table** (another game opened, or leaving): "You have 200 gold on the table. Walk away now, and the old
    man keeps it.", then "Back to the Game" (gold, B) and "Walk Away" over "Lose your 200 gold" (W).
  - **The games** have their own pages: the fight's strip for a picture (the road's scene there), "The Tavern" beside the
    title, the game first, then what to press, then the words, and "Other Games" (O) as a quiet link. On a phone two
    choices stand where Fight and Run do (`.rz-fightbar.rz-cavebar`, 600 and below on a screen 480px high or more).
  - **The bet** (`.rz-bet`): "Your Bet" with "You have 1,000 gold" beside it, a box with number keys. A bet he cannot take
    is answered on the game's own page, with the box, what was typed and why, with status 400: "How much do you bet?" for
    nothing, zero or a word; his words about the coin purse for more than the player has; "Empty?!?!" in place of the box
    for no gold.
  - **Dice**: two dice (`.rz-dicetable`), each read as its number: yours "You rolled 4" over "First roll of three", his
    "Waits for you". Under them "For 200 gold", "Keep the 4" (gold, K) and "Roll Again" (R; not after the third roll), then
    1.1.2's lines. At the end both dice and how many rolls he took, the answer "You Beat the Old Man!", "The Old Man Wins"
    or "A Tie" with "+200 gold", "-200 gold" or "Your bet comes back", the next bet with the last in the box, then every roll
    of his as 1.1.2 told it.
  - **Stones**: the box, "Like Pairs" over "Same colors are yours" (L) and "Unlike Pairs" over "Different colors are yours"
    (U), then his rules (before maintenance task 89b: his rules first, which on a phone left the box behind its own two buttons):
    one press picks the side, bets and draws the first pair. A bet he cannot take: the box with what is wrong with it and both
    buttons, then his words about the purse (before: his words first). Then the pair, its colors in words and
    "A like pair. Yours." (`.rz-stones`), three tiles (your stones, his, "In the bag: 4 red, 8 blue"), the stake, "Draw the
    Next Pair" (D) and 1.1.2's four lines. The last pair ends the game at once. A game stored before with nothing left to
    draw has "See Who Won" (W). The end has the dice's three headlines with 1.1.2's words.
  - **Five sixes**: the pot large (`.rz-pot`), "Roll the Dice" over its price (R), then 1.1.2's talk. After a roll: five dice
    (`.rz-fivedice`, a six marked by its ring as well as its color), "Five Sixes!", "Four Sixes!" or "Three Sixes!" with
    what he hands you, or "Not Enough!" in red with the price lost, his words, the pot now and the button again. A purse
    that is short says how short in the button's place; the day's rolls used up says come back tomorrow there.
  - **The barman**: his greeting over a box, "Name" and "Find". Who he found, a row each (`lib/player_row.php`'s), "Level 15
    Dwarf", with "Ask" over "100 gold": one press. What he tells: portrait, name, "Level 9 Elf" and six tiles (hit points,
    gold on hand, attack, defense, weapon, armor), then the box again under "Ask About Someone Else". Under 100 gold the
    button works, and the joke is whole and free.
  - **Colors**: Cedrik's page's shape (tiles of the codes, a box, "Try"), with the barman's words.
  - **The first screen.** At 390 by 844, above the tabs: the room's four doors, the old man's first two games, both dice
    with the stake and both buttons, both dice with the whole answer at the end, the stones' box with both its buttons,
    after a refusal too (maintenance task 89b), the pair with its tiles and button, the
    five dice with the headline, and the enemy's name and six tiles. At 1280 by 650 the same, but three of the doors.

- **The gallery** (approved by Jim on 2026-12-22, maintenance task 67; `modules/gallery.php`; before: the title twice, the
  story and a menu of "The Rolls", "The Wall" and the way back). The markup is the module's, not the template's. The game's
  lines are all there, in `--text`; Odile Thornquill's name keeps its color. No page of the gallery has a menu.
  - "Thornquill's Gallery", the village beside the title (a redirect to it), the gallery's picture; "The Face You Show"
    beside the portrait the player shows, large (`.rz-master.rz-face`): "Your own." or a bought one's name, "It stands
    beside your name wherever you talk, fight or make a list.", then "You own 1 of 307 portraits.", counted as the player's
    page counts them. A race without a portrait shows the unknown one.
  - Two ways side by side, one over the other at 600 wide and below (`.rz-face-ways`): "Choose a Portrait" over "Anyone you
    have beaten" (gold, W) and "Choose a Title" over "5,000 gold" (R), or "None to take back yet". Then the story, whole.
  - **Leaving**: straight to the village, where "As you leave, Odile is already sketching your jaw from memory, and getting
    it slightly wrong." stands over the map once (`.rz-parting`). The next page of the village does not have it, and a page
    that shows something else first (an event, a new day, death, another page) drops it (`resurrection_village_leave()`,
    `lib/village_map.php`, for any place; before: a page of its own with that line and the menu's way on).
- **The wall** (approved by Jim on 2026-12-22, maintenance task 67; before: a table of one group at a time, "An empty frame"
  with "Ask about it" for each locked one, and the groups as rows of the menu).
  - "The Wall", "Gallery" beside it, the picture as low as a fight's. "Show" and its button, a form that changes nothing:
    "Races and Level 8" (the player's level; first, and when nothing was chosen), "Yours" once a second portrait is owned,
    "Masters, 3 of 14", each level as "Level 8 Creatures, 2 of 24" (the first number what the player has beaten) and "The
    Green Dragon". An address with `group=` still shows its group. At 360px and below the list has 8px at its left and none by its
    arrow, and the button 10px at each side, so that "Races and Level 8" stands whole beside the arrow (maintenance task 89b;
    before: 12px and 16px, and the words were cut).
  - Each group under its heading, its frames four across, two at 600 and below (`.rz-frames`, `.rz-frame-card`): the picture
    (loaded as it comes into view), the name, and "Buy" over the price; "Show This" for one that is owned, the player's own
    race too; "On your wall" and the gold edge for the one that is shown. A price the purse does not have stands in the
    button's place with what is missing, as in the shops.
  - What the player has beaten first, in the wall's order. The rest under "22 More to Beat" as small empty outlines
    (`.rz-outlines`), without a picture, a name or a button: nothing on the page says which creature each is. Odile's line
    about them stands once under them.
  - **The Green Dragon**: before a kill, her line about the curtain and no button; after one, its frame alone, large
    (`.rz-frames-one`), with her line and its price.
  - Under the frames Odile's line about the walls and, where something shown costs more than the purse holds, her line about
    the purse.
  - **After a press** the shops' answer over the wall, which shows the same group as things are now: "Elf, Yours for Good" with
    her words and "−1,000 gold", "Now Showing: Elf", "Your Own Face Again"; a short purse or a portrait that is not unlocked
    gets her line ("Not Enough Gold", "Not Beaten Yet", "Not Yet"). A price changed since the page: 409, "The price is
    1,100 gold now. Nothing was changed."
- **The rolls** (approved by Jim on 2026-12-22, maintenance task 67; before: her words, then a table of Title and Dragon kills
  with a "Read it out" button).
  - "The Rolls", "Gallery" beside it, the gallery's picture; "Take back a title you've earned. It's yours until your next
    dragon kill.", a row for each title (the shops' row): "What you were called at the start", "After 1 dragon kill" or
    "After 5 dragon kills", with "Read It Out" over the price, or the price and what is missing; then her words, whole.
    With none, and for a title the staff wrote, her line and no list.
  - **Read out**: "You Are Farmboy Rowan" (no colors in the headline) with her words and "−5,000 gold", over the rolls as
    they are now. The press, the second press and the refusals are the wall's.
- **Motto and links** is no page of the gallery's since maintenance task 98: "Edit Your Page", below. Its old address leads there.

- **The clan halls** (approved by Jim on 2026-12-22, maintenance task 68; `clan.php`, `lib/clan/`, `lib/clan_view.php`;
  before: a menu of the clan's options and a table in each page). No page of the clans has a menu of the game's: the way
  out stands beside the title, everything else is in the page as quiet links (`.rz-also.rz-clanlinks`, two a row on a
  phone) or buttons, and a link a module adds keeps its place in a menu. The dead keep their links (the Shades, the clans
  and the page's way back) in a menu, and where a module blocks a clan's address the way out is the village. A clan is a
  row (`.rz-clanrow`): its short name in a frame (`.rz-banner`), its name leading to its page, "4 members, 7 dragon
  kills" (without those who only asked), and at the end what can be done. What an officer wrote shows its colors, bold,
  italics and center, all of them closed with it (before: an open one ran on over the talk and the list). The clans'
  picture is low, as a fight's.
- **No clan yet** (approved by Jim on 2026-12-22, maintenance task 68; before: the lobby's story over a menu of "Apply for
  Membership to a Clan" and "Apply for a New Clan"). "Clan Halls", the village beside it. "You're not in a clan. Ask to
  join one, or start your own.", the clans, most members first, each with "Ask to Join" (without it where a module hides
  the clan from the applications), "Start a Clan" and "The Waiting Area", then the lobby's story, whole, what the
  clan-enter hook prints, and "You are not a member of any clan." With no clan at all the registrar's line about gumption
  stands in the rows' place and "Start a Clan" is gold. `op=apply` opened by its address shows this page.
- **Asking to join** (approved by Jim on 2026-12-22, maintenance task 68; before: a list to pick from, then a page with one
  button). "Ask to Join" is the press, one one-use token for the page, bound to the player and to the clans the page
  offered. "You Asked to Join" with her words of accepting it, "The Waiting Area", "The Clans" and "Take It Back", "An
  officer of Order of the Ember says yes or no. You get a letter.", then the story of the form, whole. Until they answer
  the lobby says so first, in her words, with "Take It Back", and no clan has a button. "Take It Back" is one press; "You
  Took It Back" and her words stand over the lobby. A GET of its address shows the lobby.
- **Starting a clan** (approved by Jim on 2026-12-22, maintenance task 68; before: her story, then "New Clan Application
  Form" with two boxes side by side of the words). "Start a Clan", "Clan Halls" beside it. The gold and the gems it costs,
  each with what the player has, a green edge where that is enough and a red one with what is short where it is not
  (`.rz-needs`); a fee of 0 is not shown. "The clan's name", "Its short name", each with what it may hold, "No colors in
  either.", "Start the Clan" gold, then her story, whole. With too little there is no form: her line for what is missing,
  or both lines. A refused name is the page at 400 with both boxes as typed and her words under the box they are about;
  the form's address ends in the reason's id (`rz-clan-why`), which only a refused page has, so it opens there. Started:
  "The Long Watch Is Yours", her words whole and "−10,000 gold" and "−15 gems" over the new clan's hall.
- **The hall** (approved by Jim on 2026-12-22, maintenance task 68; before: the story, the MoTD, the talk, the description,
  the counts by rank and a menu). The clan's name for a title. "Today's Word" with its author in a framed box
  (`.rz-clanword`), left out where there is none; the talk, "Clan Mates", with the clan's own word for speaking, and what
  the clanhall hook prints; the links "Members, 4", "Online Now, 2", "Waiting to Join, 1" (left out at none; it opens the
  members' page at those waiting), "The Waiting Area", "Change the Clan's Words" (officers and up), "Other Clans" and
  "Leave the Clan", each count as the page it leads to has it; "About the Clan" with its author; the story of the levers.
  When the hall finds no leader and makes one, its line stands over the page. In a low window wider than 600 there is no
  picture and today's word is closed up, so that the talk's box is on the first screen.
- **The members** (approved by Jim on 2026-12-22, maintenance task 68; before: a table with "Operations" cells reading
  "[ Promote | Demote | Remove From Clan ]"). The clan's name, "Clan Hall" beside it. "4 members, 7 dragon kills between
  them." "Waiting to Join" with those who asked, first come first, and for who may "Accept" and "Turn Down"; "Members" when
  someone waits, then the members, one across (`.rz-people-one`): the portrait, the name with the rank's chip in the rank's
  colors, "Level 12 · 2 dragon kills · online now" (or "last on: ...", the warriors' words) "· joined 2026-11-01", and "You"
  on one's own. "Manage" (`details.rz-manage`, no script) opens only the buttons allowed: "Promote to Leader", "Demote to
  Member" (the rank it gives, in its colors), "Remove from Clan". A founder's "Step Down as Founder" stands under the list.
  A press answers with a done note: "Page Maren is an Officer now.", "Farmboy Oswin is in the clan.", "Knight Brannock is
  out of the clan.", "Farmboy Oswin was turned down."
- **The clan's words** (approved by Jim on 2026-12-22, maintenance task 68; before: "Update Clan Description / MoTD", both
  texts shown over the boxes, "Updating MoTD" after a save and a text over 4,096 characters cut off without a word). "The
  Clan's Words", "Clan Hall" beside it, no picture. "Today's Word" ("Members see it first in the hall."), "About the Clan"
  ("Anyone who looks at the clan sees it.") and for a leader "How Members Speak", each with "Last written by ..." where it
  is kept, then "Save", gold. Saved: "The clan's words are saved." A text too long: 400, everything typed still in it and
  "That's 4,210 letters, and 4,096 fit." under its box. Saved over by another officer meanwhile: 409, what was typed still
  in the boxes, "Somebody changed the clan's words while you wrote. Theirs are in the hall now. Save puts yours in their
  place." and a form that does. A blocked description shows today's line in its box's place.
- **The clans and one of them** (approved by Jim on 2026-12-22, maintenance task 68; before: "Clan Listing", a list of
  "• <EMBER> Order of the Ember (4 members)", and "Clan Membership for Name <SHORT>" with a table). "The Clans", "Clan Hall"
  or "Clan Halls" beside it: the rows, "Your clan." on one's own, then the registrar's words; a player in no clan has "Ask
  to Join". One clan: its name for a title, "The Clans" beside it, "WATCH. 1 member, 12 dragon kills in all.", its own words
  or "They have written nothing about themselves yet.", "Ask to Join" for a player in no clan, then its members as rows
  with rank, dragon kills and when they joined, then who asked, as "Applicant" (before: counted among the members, their
  kills in the total). The moderator's form is under the page: "Edit Clan Info", a line that opens with no script, in this page's own
  style (approved by Jim on 2026-12-22, maintenance task 76; before: a link at the page's foot that a script made show the form). In
  it "Clan Name" and "Short Name", each over its box, "Save" in gold, and "Block the Description" or "Unblock It" (before: "Long
  Name:", "Short Name:", "Save & Block public description", "Save & UNblock public description"). It stands open after a name that
  was refused, with what was wrong over the page as before.
- **Leaving a clan** (approved by Jim on 2026-12-22, maintenance task 68; before: "Are you sure you want to withdraw from
  your clan?" with No in the menu and Yes, then "You have withdrawn from your clan." on a page titled with the old clan).
  The question that asks before anything that cannot be undone, with what will happen, read from the clan as it is: the
  rank that is lost; who becomes leader, for the only leader; that the clan is deleted for good and what starting another
  costs, for its last member. "Leave the Clan" and Cancel. Left: the lobby, "You Left Order of the Ember" over it with the
  promotion's or deletion's line and "You have withdrawn from your clan." Those who had asked to join a clan that goes with
  its last member get a letter, "The Clan Is Gone" (maintenance task 69; before: nothing), and since maintenance task 89
  wherever a clan ends: with its last member's character, whatever their rank (since maintenance task 89b; until then its last
  leader's alone), and when the list finds one with nobody in it.
- **The Crier's Board** (approved by Jim on 2026-12-22, maintenance task 69; `modules/criersboard.php`; before: the title
  again under the title, Barnaby's story over a one-line box, "Recent" and "Your notices" one under the other, and Read the
  board again, Following, Replies to your notices, Blocked players and the village in a menu).
  - **The board**: "The Crier's Board", the village beside it (the Shades for the dead) and no menu. The box first, "Pin a
    Notice", two lines, "280 letters at most" and "Post" in gold (before: one line, "Pin a notice (280 characters)"); below
    the level, today's line in its place. Then four tabs (`nav.rz-boardtabs`), "Everyone", "Following", "Replies" and
    "Yours", the open one in `--accent` and marked `aria-current` (before: links in the menu; Your notices under Recent on
    the front page, now at its own address, `op=yours`). "Replies" carries how many replies by others are new, in the
    circle Mail has (`.rz-badge`), none at none (before: a button, "New replies to your notices"). Then the notices, 16px
    under the tabs (before maintenance task 91: 12px), newest first, 25 to a page, and Older and Newer only where they lead; on Everyone, Barnaby's story whole after them
    (before: over the box), in `--text`, his name in its color. At the foot of each tab "Players You Blocked", a quiet link,
    then the line about Bonumark Stream. With none, today's line for each tab. The picture is the board's scene, the
    player's height, and none in a window wider than 600 and no taller than 700, so that the box, the tabs and the first
    notice are on the first screen at 390 by 844 and 1280 by 650.
  - **A notice** (`li.rz-notice`): the chat's row (portrait, name, clan, time, words), its replies set in behind a line
    (`ul.rz-replies`), each with its author's name, the time and the words, and then its buttons, none of them gold: "Reply",
    "Follow", "Report"; on one's own, "Reply", "Take Down" (before: a link to a box always shown, "Report" and "Delete"; no
    Follow on the board). A reply's "Report" or "Take Down" is a quiet button at the end of its first line, 44px at 600 wide
    and below. One reported shows "Reported" in the button's place; one staff removed, today's line with "Take Down".
  - **Reply** is closed until used (a `<details>` part, no script needed): its box under the notice's buttons, with "Send".
    Below the level there is none; a notice with 50 replies has none, and "This notice has no room for more replies."
    (since maintenance task 89; until then it said how many).
  - **Follow** is the press itself, and always says "Follow", its fields and address the same, whether or not the player
    follows the author. The page comes back with a line over it that only the player sees: "You now follow Page Maren.", or
    "You already follow Page Maren." with "Unfollow" beside it. On Following there is no Follow: the list under it has
    "Unfollow". Replies lists only the player's own notices, so none there has Follow.
  - **Pinned**: Everyone, Barnaby's line with a green edge (the done note). A reply comes back to Everyone, opened at the
    reply, with Barnaby's line there; one made on Replies or Yours comes back to that tab while its notice stands on it.
  - **Refused** for what was typed, or by the limit (429, `Retry-After`, "Breathe, friend"): the page a reply comes back to, at the
    refusal's status, what was typed still in its box and why under it, opened there (the form's address ends in an id that only an
    answered page has, `rz-board-answer`, the same for every notice). Where the box cannot stand any more (the notice gone
    or full, or below the level), the small page with what was typed to copy, as before. A line break typed becomes a space
    before anything is counted (before: refused); every other control character is refused as before.
  - **Take Down** asks first: "Take Down Your Notice?" or "Take Down Your Reply?" (before maintenance task 89b: in small letters but the first), its words with the letters the board
    shows, how many replies by others and by the player go with it, the ones that stand under it for the player (nothing at
    none), "Take It Down" and "Cancel". Then Barnaby's line where the press was, on
    Everyone, Replies or Yours; from Following and a player's page, on Everyone, and nothing says where the player was
    (before: "Delete", with no question).
  - **Report** (before: "Report this notice?", "Send the report" and "Cancel" under the board's title): "Report a Notice" or
    "Report a Reply", "The Board" beside it and no picture; the words and who wrote them (`.rz-reported`), "What is wrong
    with it?" with "You can leave this empty. 100 letters at most." under its box, "Staff read every report, and see who
    sent it. The player is not told, and the line stays on the board until staff decide.", "Report It" in gold and "Never
    mind". A refused reason comes back in its box with why. Sent: "Reported. Staff will look at it." on Everyone.
  - **Following**: the notices, then "Players You Follow", a row each (`lib/player_row.php`'s): portrait, name,
    "Unfollow"; with nobody followed, Barnaby's words. **Players You Blocked** ("The Board" beside it, no picture): the same
    rows with "Unblock". Both private, and a name on a private row leads to the player's page by a word only the session
    reads; one blocked has no link (before: "Players you follow" and "Blocked players", plain lists).
  - **All of one player's notices**: "Notices Pinned by Page Maren", "Their Page" beside it (before: "Return to the bio"
    and the village in a menu); Follow or Unfollow and Block as before, 16px over the first notice (before maintenance task 89b:
    4px); the notices to read, with "Report".
  - **Leaving** goes straight to the village, with "Behind you, Barnaby starts reading the board aloud to a pigeon." over the
    map once (before: a page saying it, then the village).

### One template (Phase 5 task 15)

`templates/resurrection.htm` is the game's only template (`PHASE5-TASK15-REMOVE-SKINS-20261105.md`). The 18 1.1.2 skins
and skin selection are removed: `prepare_template()` and `loadtemplate()` load this file and no other; the template
cookie is neither read nor set, so an old one is ignored; there is no skin chooser on the home page or in Preferences;
the `defaultskin` and `homeskinselect` settings and the `theme` field type are gone, and stored rows on an older
install are ignored. Every component in this spec is drawn on every page; no code path keeps 1.1.2's markup for a
template without a part. The required tags, the copyright tag enforcement and its XOR check, the license block and the
attribution line are as before: a template without `{copyright}` is still refused.

### Papers (Maintenance task 70)

Approved by Jim on 2026-12-22. The mail, the Message of the day, the petition, the help with its parts, the primer and
Multiple Cities' part of it ("Travel and the Other Villages" since maintenance task 72, before "Multi-Village Questions"), with
their refusals and the questions they ask, are **pages of the game** in its own frame (`paper_header()` and `paper_footer()`, `lib/pageparts.php`; before: windows, or tabs of their own, in the
windows' frame).

- **The frame** is a player's page's, or a visitor's, as it is: the header, the panel, the strip, the phone's header and
  the bottom bar. No menu column, so no "Go" in the bar, and no scene.
- **The way out** stands beside the title: "Back to the Game" (`badnav.php`), which shows the page the player left, with
  its links and its forms; for a visitor "Home". Inside the mail it is "Your Mail" (below). On a refusal it stands beside
  the title too, and the wide button leads back to the paper.
- **They open in the same tab**, on a desktop too: every link and key to one is an ordinary one, a module's own among
  them (`resurrection_paper_address()`). What still opens a window: the translator's tool, a link of a host's own module,
  and the links to other sites, which open a tab.
- **The feed** (`feed.php`) is a paper since maintenance task 97 ("The feed", below), with a picture and with ways out of its own: "The Game" and "The Crier's Board".
- **A player's page** (`bio.php`) is one from everywhere since maintenance task 98, and so is Edit Your Page (`bio.php?op=edit`): "The Game", "The Crier's Board" where it was
  opened from the feed, "The Message of the Day" from the talk there, and "Your Page" from Edit Your Page. Two presses on a player's page lead into the game ("A player's page", below).
- **They change nothing of the page the player left**: not its kept copy, the links it allows or where it leads back to.
  A due new day does not begin there, the confirm-your-address line does not show, and they count for nothing in the page
  statistics, whose line they leave out.
- **A page with a part that is the player's alone** (the Crier's Board's Follow and Block, its Following list and its
  count of new replies) is opened again by its own address where its kept copy would lack the part, once, when it was the
  answer to a GET (before: "A secret was shown here once" stood in its place).
- The Message of the Day and asking for help have sections of their own since maintenance task 71 (below; before: "as they were");
  the help since task 72 (below; before: "as it was").

### The feed (Maintenance task 97)

Approved by Jim on 2027-01-01, from the drawing (`feed.php`, `lib/feed.php`; before: no page showed what is said everywhere). A paper with the board's scene.

- **Its button** (`.rz-control-feed`): the first of the header's, in the look of Mail's, with two speech bubbles for its icon (24px grid, 1.8 stroke), "Feed", and the
  number of new replies, and since maintenance task 100 of new lines that name the player, in Mail's circle, `--accent` while there are any, none at zero. On the feed it is the marked one (`aria-current`, the word and the outline in
  `--accent`). On a phone it is a tab ("Tab bar"), and the header has Mail alone; a staff page, which has no bar, keeps both in its header. A visitor has none, and neither have a popup, an operator page and the safe frame's
  signed-out page. A template without a place for it (`{feed}`, a host's own) has it beside Mail's.
- **The page**: "The Crier's Board", with "The Game" beside it. In this order: the box, the tabs, the posts, the foot, and on Everyone Barnaby's story whole
  (`.rz-shop-story`); then "Players You Blocked", a quiet link.
- **The box** (`.rz-feedbox`): "Say something from **Degolburg Square**", in `--muted` with the place in `--text`, the 44px input and Post, one row on a phone too. The dead have one
  line in its place (`.rz-feed-dead`): "The dead can read and like here. You can post once you're alive again."
- **The four tabs** (`.rz-feedtabs`): Everyone, Following, Replies and Yours, outlined buttons 44px tall, the open one in `--accent`; "Replies" has the number of new ones. At
  320px they stay in one row, with less room at each side.
- **A post** is the talk's ("The post", above) with one more line under the name (`p.rz-post-from`, `--muted`, 13px): the place and the time, "The Forest · 25m". A reply has
  its time alone. The portrait and the name are links to the player's page (`a.rz-post-face`, `a.rz-comment-name`), in every talk since maintenance task 98 (before: here alone); for a visitor they are text. "See All 3 Replies" is a button. No line stands between new and old.
- **Replies** has the posts with an answer to the player, and since maintenance task 100 the posts that name them or have a reply that does, the one with the newest of these lines first. There, and nowhere
  else, "Named you" (`.rz-named`, `--accent`, 13px) follows the time of each line that does: "Degolburg Square · 4m · Named you", and beside a reply's name "15m · Named you", which stay together where the
  line breaks. A post with a reply that names the player shows all of its replies. With none: "Nobody has replied to you or named you yet."
- **Following** has under its posts "Players You Follow" (`h2.rz-feed-head`): a row each as every list of players has it, by name, with Unfollow. **Players You Blocked** is a page of its own
  with the same rows and Unblock, and "The Crier's Board" beside its title.
- **With nothing to show** (`.rz-feed-none`), a short line in `--muted` says what will stand there.
- **What a press says** stands over the post it was about, where the page opens (`li.rz-feed-said`, `#rz-feed-at`), and over the box where there is none.

### A player's page (Maintenance task 98)

Approved by Jim on 2027-01-01, from the drawing (`bio.php`, `lib/player_page.php`; before, maintenance task 57: the portrait and lines beside it, "Send Mail", tiles, the news, and the gallery's motto and links, a page of
the game with `ret` in its address). A paper. The name is the title, the way out stands beside it. In one card, from the top; a part with nothing in it isn't there:

- **The banner** (`.rz-cover`): one of the game's pictures, the card's whole width, 188px high (`--cover-height`; 128px on a phone), cropped to its middle, with an empty alt.
- **The portrait** (`.rz-profile-face`) at 132px (104px on a phone), its lower part under the banner's edge, and beside it, at the right, **the buttons** (`.rz-profile-acts`): "Follow" in gold, or
  "Unfollow", outlined; "Send Mail"; and the dots, the post's own, with "Block NAME", "Report This Page" and, for staff, "Edit User". One's own page has "Edit Your Page" alone. They never stand over the banner:
  where there is no room beside the portrait, at 320px, they stand under it. Where the reader blocks them, there is no "Follow" and no "Block", and under the row stands "You blocked this player." with "Unblock".
- **The motto**, Manrope 700 at 21px (19px); then the level, the race and the specialty; the rank and the clan, whose name is a button in the look of a link where it leads somewhere and text where it doesn't;
  "Online now" with a 10px `--health` dot, or "Offline", 15px `--muted`; **the words**, at most 62 letters wide; what the `bioinfo` hook prints; **the links**, each after a small chain.
- **The counts** (`.rz-counts`): "31 Posts 2 Following 12 Followers", the numbers in bold, the words in `--muted`. No links: who they are is on no page.
- **The tabs** (`.rz-pagetabs`): Posts and Honors, as the feed's.
- **Posts** is the feed's list, its presses and its foot. The pinned one stands first, on the first page, with a small pin and "Pinned · The Forest · 25m". With none, "You haven't said anything in the open yet.", or the
  same with the player's name.
- **Honors** has the tiles (`dl.rz-pagefacts`: on `--raised`, four a row, three where four would be under 122px wide, two on a phone), a module's among them, what `biostat` prints, and "Recent Accomplishments (and
  Defeats)" with its rows, as they stood since maintenance tasks 57 and 71.
- **Reporting it** is the asking page a post's report has, with the player's name, motto, words and links on the card.
- **What a press says** stands over the post it was about, as on the feed, and under the buttons where it was about the page (`.rz-boardline`).

### Edit Your Page (Maintenance task 98)

Approved by Jim on 2027-01-01, from the drawing (`bio.php?op=edit`; before: the words in Preferences, "About You", the motto and the links on a page of the gallery). A paper, "Your Page" beside its title, one form and one
"Save" in gold, in four parts with an `h2` each:

- **Your Portrait** and **Your Banner** are cards (`.rz-pickcard`) in a grid: the picture, its name under it, the whole card the label of its radio button. The one picked has `--accent` round it, and the one with the focus the
  focus ring. More than twelve portraits stand behind "Show All 61", a `summary`. A banner that isn't earned has a lock, what earns it in place of its name, and can't be picked. The pictures load as they come into view.
- **Your Words**: "Motto" and "A few words", each with its help under it. **Your Links**: five numbered boxes, the number beside each.
- What staff blocked, and links below their level, have a line in place of their box ("Links open at level 5.").
- **Refused**: the same page with everything typed and picked, each reason under its own box (`.rz-bet-why`), opened at the first. **Saved**: one's own page, with "Your page is saved."

### Your mail (Maintenance task 70)

Approved by Jim on 2026-12-22 (`lib/mail_view.php`; before: "Tabs in popups" and "The inbox", whose old values are named
at each part). Papers, with no menu, no picture, and one gold button each: what the page is for. Nothing is greyed: a link
stands only where it leads somewhere (before: Previous and Next, one of them marked unavailable at an end).

- **Your Mail** (`mail.php`; before: "Ye Olde Poste Office" over the tabs Inbox and Write and the heading "Mail Box"; the
  browser's tab still says "Ye Olde Poste Office"). "Write a Letter" in gold, the page's width on a phone, 48px. Then the
  letters (`ul.rz-letters`), the unread first and then the newest: each a row that is one link (`.rz-letter`, at least
  74px, a 1px `--border` between), with the sender's portrait as every list of players has it, 40px wide; the subject,
  17px, bold while unread; under it who and when in `--muted`, 15px; and on an unread one "New" at the row's end
  (`.rz-letter-mark`: `--accent` fill, `--ground` text, fully rounded; before: an outlined badge before the subject).
  Before, each row had a checkbox, and Check All and Delete Checked stood under the list.
  - The game's own letters have the star (`experience.svg`) and "The game" (before: "System"); a Game Master's under
    another name the star and that name; a player who is gone the empty frame and "A player who is gone" (before: nothing).
  - **When**, by the player's own offset as the chat's Real Time, in a `time` element: "6:09 pm" today, "Yesterday",
    "Dec 24" before that, with the year when it is not this one (before: "Dec 24, 06:09 pm").
  - Then "Pick Letters to Delete" and one line from the settings: "Letters are deleted after 14 days. With 50 unread,
    players can't send you more." (`.rz-hint`; before: three sentences, the count of letters among them). Without a letter
    "Aww, you have no mail, how sad." and nothing to pick. What a module adds stands at the foot as quiet links (before:
    tabs).
- **A letter.** Its subject is the title, "Your Mail" beside it; there, in the list and wherever else it stands it has the letters
  the letter's words show, a backtick that is no color code's among them (since maintenance task 89). Who wrote it (`.rz-from`: the portrait 48px, the name 18px
  bold, "Yesterday, 10:39 pm" in `--muted`; before: "From:" and "Sent:" with the date as the table stores it). Its words on
  the text color with their own color codes. "Reply" in gold on a player's letter; then "Delete", "Mark Unread" and
  "Report" (before: "Report to Admin"; since maintenance task 71 it leads to `petition.php?letter=` and the letter's number,
  before that to an address that held the whole letter), 48px, outlined, none of the last on the game's own; then "Newer Letter" and
  "Older Letter" as quiet links. A button's name says to a screen reader what it acts on ("Delete: Tonight's hunt").
- **Deleting asks** ("Asking first"): "Delete" with the asking card, the letter's subject, who wrote it, that it can't be
  brought back, "Delete It" and Cancel (before: it deleted). "Pick Letters to Delete" is a page of its own: the same rows,
  each a box (22px) in its label, "Check All" only where a script runs, "They can't be brought back." and "Delete the Picked
  Letters", outlined in `--damage`; that page is the question, and nothing asks again. At most 100 rows, then "Older" and
  "Newer".
- **Write a Letter.** First who it is for: one box, "Who is it for?" with "A name, or part of one.", and "Search" in gold; a
  Game Master's second box with its note. One player found: the letter's page. Several: a row each as a list of players
  has them, under the box (before: a select). Then the letter (`.rz-paperform`, 640px at most): the portrait, "To" and the
  name, "Change"; "Subject" and "Letter", each label over its box; "Up to about 1,000 letters."; the live preview of colors;
  "Send" in gold. The staff's words for a letter to a player who gives that warning stand over the boxes in a card with an
  `--accent` edge, from the server (before: shown by the page's script). In a reply the box is empty, and what it answers is
  folded under "Send", "The letter you're answering", with no script (before: it filled the box).
- **Refused**, while a letter can still be written to that player: the letter's page again with what was typed in its boxes
  and why in one line at the top (`.rz-refused`, the damage color's outline, `role="alert"`; before: the small page with the
  words to copy). Where none can be written, that small page, with "Your Mail". Picking none and a search that finds
  nothing say why in the same line.

### Popups and staff screens (Phase 5 task 11)

A window of a host's own module uses the same frame, cards and buttons as every page, in one column (the mail, the petition and the
MoTD too until maintenance task 70, and the translator tool until task 82b: all papers since, "Papers" above). No page of the game's own is one.
The 1.1.2 credit line (`{copyright}`) and the attribution line stay in `popupfoot`. Staff pages render in the staff
shell since maintenance task 13 (below, "Staff screens"); the popups do not change.

### Staff screens (Maintenance task 13)

Every page only staff can open renders in the staff shell (`lib/staff_shell.php`; `MAINT13-20261202.md`, with the map of
every staff page to its entry): the Grotto's pages, Settings with Account mail and Web maintenance, and the
modules' admin pages. It is the survey's direction B (`MAINT8A-20261201.md`, mockup B). The shell is not a second
template: it is `templates/resurrection.htm`, its `header` and `footer` parts checked by `prepare_template()` and
replaced by the safe frame exactly as a player page's are, with the parts below filled in.

- **Which pages.** A page is in the shell when it calls `superusernav()` for a signed-in account with a flag that gives
  the Grotto (any flag outside `SU_DOESNT_GIVE_GROTTO`, as `superusernav()` and the village decide it). Every staff page
  calls it, so it is the one switch. A player never sees the shell: a player a module lets open its editor (the drink
  editor's `canedit` preference) gets the player frame and `superusernav()`'s Return to the Mundane, as before. The
  papers and the popups never use it: a staff member's mail is in the player's frame.
- **Header.** The game's header: the wordmark, then a **Staff** mark (`staffmark` part, `.rz-staffmark`: `--accent`
  fill, `--ground` text, Manrope 700 at `--size-label`, caps, `--radius-badge`), then the Mail control. No race
  portrait, no MoTD or Petition for Help control, no petition badges (Petitions in the navigation says how many wait,
  in words), no phone header and no tab bar. The body has the class `rz-staff`.
- **Side navigation.** In place of the nav column, `staffnavstart` and `staffnavend` around the entries: a `details`
  element (`.rz-staffmenu`) whose `summary` is the **Menu** control (`.rz-staffmenu-toggle`, 44px tall) and whose
  content is `<nav class="rz-staffnav" aria-label="Staff">`, a `--panel` card. The entries, in this order, each only
  where the account's flags allow it:
  - **Staff Home** (`superuser.php`), alone at the top (before maintenance task 74: "Staff home");
  - **Players:** Accounts, Bans, Petitions ("Petitions, 3 waiting": the new petitions, in words), Moderation
    ("Moderation, 3 reported": what
    players reported, of what this staff member may moderate, and on the pages modules offer, the `moderatepages` hook, and staff have not answered, at 0 too; until maintenance task 99 only while a module offered one;
    for who has the Moderation audit flag alone "Moderation", which leads to the Record), Contributor Points (before maintenance task 77: "Contributor
    points"), Message of the Day (a paper, in the same tab, maintenance task 70; before: the MoTD window; "Message of the
    day" until maintenance task 89b);
  - **World:** Creatures, Masters, Weapons, Armor, Loot (only where `looteditor.php` exists), Mounts, Companions,
    Titles, Taunts, Rude Words (before maintenance task 82: "Nasty words"), then **Module editors**: one entry for each link a module adds in the `superuser` hook,
    named as the module named it;
  - **Game:** Settings, Modules, Web Maintenance, Account Mail (before maintenance task 78b: "Web maintenance" and "Account mail"; each
    keeps its key), Texts to Translate (before maintenance task 82b: "Untranslated texts");
  - **Records:** Game Log, Numbers, Referring Sites (before maintenance task 74: "Game log", "Stats" and
    "Referring sites"; each keeps its key). Bios and Mottos and Links under Players, and Moderation Record here, were entries until maintenance
    task 99; B, Bios' key, is the Bounties' since;
  - **Back to the Game** (`village.php`), last, set apart by a 1px `--border` line and outlined (before maintenance task 89b:
    "Back to the game").

  A section the account has no entry in has no heading. Section headings are `h2.rz-staffnav-head`: `--font-ui`, 15px, bold,
  `--muted`, no capitals (approved by Jim on 2026-12-22, maintenance task 74; before: Manrope 700, `--size-label`, caps); Module editors is `h3.rz-staffnav-sub`. Each entry is a nav row (the `navitem`
  part, 44px, the key badge and the label), and a page's title is its entry's label. The current page's entry has
  `aria-current="page"`: the row's `--ground` hover fill, a 3px `--accent` bar at its start and bold text. A page the
  `moderatepages` hook offers marks Moderation, and so does its record (Moderation Record until maintenance task 99).
- **Keys and forced navigation.** Each entry is offered through `private_addnav()`, so every page in the shell allows
  every entry it shows, and nothing else changes in what a page allows. Each entry keeps the key the Grotto gave its
  link at `b2780d0` for the same flags; the entries the Grotto did not have take keys after them, and Staff home takes
  G (the key of Return to the Grotto, which it replaces) where it is free. A page's own links are given their keys
  first, as before, and an entry whose key one of them took shows no key on that page, so no two links on a page share
  a key. `superusernav()`'s Return to the Grotto and Return to the Mundane fold into Staff home and Back to the Game at
  the same addresses; a module that handles the `mundanenav` hook replaces Back to the Game as it replaced Return to
  the Mundane.
- **This page.** The page's own links (its `addnav()` links, with their keys and section headings) go in the `pagenav`
  part above the content card: `<nav class="rz-pagenav">` labelled by its `h2` "This page", a `--panel` card holding
  the links as outlined chips in a wrapping row, each section's heading in `--size-small` above its links. A page with
  no links of its own has no panel: Staff Home, the staff chat, the Game Log, Numbers and Referring Sites have none since maintenance
  task 74, nor have Accounts and the pages under it since task 75, nor the moderator's pages since task 76, nor Petitions, Bans and
  Contributor Points since task 77, and a link a module adds there brings it back. A template without the `{pagenav}` tag shows them after the navigation's entries.
- **Desktop (above 900px).** The navigation is the left column, `--width-nav-min` to `--width-nav-max` wide, always
  shown: the Menu control is hidden and the `details` element's content shows while it is closed (`::details-content`,
  in a browser that has it; one that lacks it shows the Menu control, which opens the navigation, at every width). The
  content fills the rest; there is no character column.
- **Below 900px and on a phone.** The navigation is the Menu at the top, full width, above the page title. It is closed
  on every page and opens with a tap, with no script; open, it shows every entry. Below 600px the header is one row
  under the wordmark (Resurrection, the Staff mark, the Mail control), the open Menu's entries are full-width rows
  `--nav-tile-height` tall, and This page's links are tiles in two columns. Nothing is wider than the screen at 390px
  (`tests/browser/staff_shell.py`, a local check with a browser).
- **Footer.** The game's own footer, made by the same code as a player page's: the 1.1.2 credit line and license block
  (`{copyright}`), the View PHP Source link, the version, the next new day and the page time, and the attribution line
  on its own line. A template that fails a check gives the safe frame on staff pages too (`src/Ui/SafeFrame.php`, which
  carries the shell's parts), with the same notice to staff and the error log. A template made before the shell (no
  staff parts, no `{bodyclass}`, `{staffmark}` or `{pagenav}`) still passes the checks and gets the safe frame's staff
  parts.
- **Skip link.** The same "Skip to content" link as every page, to `#rz-content`, before the navigation.

### Staff screens: the parts (Maintenance task 74)

Approved by Jim on 2026-12-22. What a staff page is made of, each one function in `lib/staff_parts.php` that returns markup. Every
text it is given is plain and translated already, and is escaped there; every address of the game's own is offered to the navigation
check. The styles are in `assets/ui/staff.css`, which only a page in the shell links, after the game's own: `page_footer()` puts the link
in `{headscript}`, a tag every template must have, so a host's older template and the safe frame have it too. A player's page never
loads it.

- **A heading** (`resurrection_staff_heading()`, `.rz-shead`): an `h2`, 20px, 28px under what stands before it, with room at its end
  for one link, 15px and `--touch-target` tall.
- **A quiet line** (`resurrection_staff_note()`, `.rz-snote`): `--muted`, 15px.
- **A list of rows** (`resurrection_staff_rows()`, `resurrection_staff_row()`, `.rz-srow`): a 1px `--border` line over each and under the
  last, 64px tall or more. The name in bold, 17px, a link where the row leads somewhere; a line or more about it, `--muted`, 15px; a
  state in words, `--health` or `--damage`; a number, 22px in `--accent`, or `--muted` and not bold when it is 0, which a screen reader
  can hear in words; one outlined button for what is done most, 44px, whose name for a screen reader ends with the row's; and "More", a
  button that opens a small panel under it with no script (`details.rz-smore`). At `--breakpoint-phone` and below the words keep 110px or more,
  a button that does not fit beside them goes under them, and so do the buttons of a row with "More".
- **A find** (`resurrection_staff_find()`, `form.rz-sfind`): a GET form of a box, a choice and a button, 48px tall on one line, each label
  over its field; the box takes a line of its own at `--breakpoint-phone` and below. It may have the box or the choice alone, "Clear"
  beside the button, and a line that opens under them (`.rz-sfind-more`).
- **Log lines under their day** (`resurrection_staff_log()`, `.rz-slog`): the days "Today", "Yesterday" and "Monday, December 21", with the
  year when it is another. A line is the time ("6:09 pm", `--muted`), the entry in the text color, and under it who and what about,
  `--muted`, 15px. An entry's words are as they were written, its color codes taken out, the end of a line kept, everything else shown as
  text and a long word broken. The `time` element holds the exact time, and its title that and how long ago it was.
- **Tiles** (`resurrection_staff_tiles()`): the tiles of a player's page (`.rz-facts`), a number over its name, four to a line and two to 720px
  wide.
- **A bar for each day** (`resurrection_staff_bars()`, `.rz-bars`): the name, the bar (`.rz-need`), the number, which a screen reader hears
  in words ("8 accounts"), and a last number where there is one. A bar's length is a class (`rz-fill-0` to `rz-fill-100`), its number beside
  the largest; a number that is not 0 always has a bar.
- **A way out** (`resurrection_staff_way_out()`, `lib/staff_shell.php`): a page that belongs to another of the staff's has that one's name beside
  its title, as a player's page has its own way out (`.rz-wayout`), at every width. A template without the place for it has the link
  under "This page". It takes 45% of the line at most, so that a long name leaves the title its room.

Maintenance task 75 added these, approved by Jim on 2026-12-22 with the pages they are on:

- **A row that is the way in** (`'in'`, `.rz-srow-in`): its words are the link, whole, in the text color with no line under them; at
  `--breakpoint-phone` and below the name is in `--accent`, its one button is not shown, and "More" stays beside the words (before: a row
  with "More" had its buttons under its words, as every other row still has). It can have a picture, 40 x 48, and its state stands at the
  end of its first line.
- **What "More" holds** is links drawn as buttons and forms with one button, each as wide as the panel; what cannot be undone is in
  `--damage`, and still asks on a page first. A button many rows have says whose it is to a screen reader ("Ban: Yeoman Rowan").
- **A find that posts** (`'post'`), where what is typed may be somebody's: it stays out of the address.
- **A heading's link** can open in a tab of its own.
- **Who a page is about** (`resurrection_staff_who()`, `.rz-swho`): a picture beside what they are in bold and a quiet line.
- **Something to know first** (`resurrection_staff_warning()`, `.rz-warnline`): on `--raised` with a 3px `--damage` edge, what is so in bold.
- **Buttons side by side** under a part (`resurrection_staff_acts()`, `.rz-sacts`).
- **A form in lines** (`showform()`'s sixth argument, `.rz-sfolds`): a line for each section, 60px tall, its name in bold and what is in
  it now in `--muted` beside it, under it on a phone; it opens with no script. A field is a row with a 1px `--border` line over it: its
  label, 17px bold, with its help under it, 15px `--muted`, and its control beside them, 320px wide at most and 48px tall, under them on a
  phone. What has many boxes takes the width of the line. Every other form keeps `showform()`'s tabs.
- **What is wrong with a field** (`.rz-badfield`): a 3px `--damage` edge, the box outlined in it, and the reason under the box in words. The
  line it stands in is open, and one line at the top (`resurrection_staff_refused()`, `role="alert"`) links to each such box.
- **A long form's save** (`resurrection_staff_save()`, `.rz-ssave`): one gold button, 48px tall, on a bar at the foot of the screen for as long
  as the form is on it. What gets the focus scrolls clear of it (`scroll-padding-bottom`).
- **The asking card's gold button** (`.rz-askbar .rz-button-primary`), for a press that puts something right (before: every button there was
  on `--panel`).

Maintenance task 76 added these, approved by Jim on 2026-12-22 with the pages they are on:

- **A find's choice in groups**: an option whose words are a list is a group, its name over its own options (`optgroup`).
- **A heading's few words** at its end ("5 waiting"), 15px, in the text color, where a link may stand.
- **A row's button that opens** (`'opens'`, `details.rz-sopens`): drawn as the row's other buttons are, it opens with no script on something
  to fill in first, under the row's words and as wide as they are: a label over its box, 48px tall, and the button that does it. Its name for a
  screen reader ends with the row's. While it is open "More" stands at the end of its line, and under it on a phone.
- **A row with a picture** and more than one button has the buttons under its words at `--breakpoint-phone` and below, in line with the
  words, and at 360px and below under the picture too.
- **The save of ticked rows** (`resurrection_staff_save()`'s second and third): with a script the button says how many are ticked, "Delete 2"
  (`data-rz-ticked`), and may have one outlined button beside it, the two sharing the bar's width on a phone (`.rz-ssave-two`). With no
  script it has its words alone. Both are sent once (`data-rz-once`).

Maintenance task 77 added these, approved by Jim on 2026-12-22 with the pages they are on:

- **A line that opens** (`resurrection_staff_fold()`, `.rz-sline`): a form's line without a form, 60px tall, its name in bold and what is in it in
  `--muted` beside it, under it on a phone; it opens with no script.
- **Quiet links side by side** (`resurrection_staff_links()`, `.rz-slinks`), and **who a page is about** with them at its end, under it on a
  phone (`resurrection_staff_who()`'s fourth).
- **Names and their values** (`resurrection_staff_fields()`, `.rz-fields`): the name in `--muted` and bold, its value beside it, under it on a phone
  (before: `resurrection.css`'s, for a petition alone).
- **One box of a form** (`resurrection_staff_box()`): a form in lines' field by itself, its label with its help under it, the box beside them, under
  them on a phone, and what is wrong with it as any field has it.
- **A choice of cards** (`resurrection_staff_kinds()`, `.rz-kinds`): a card for each, on `--raised` with a 1px `--border`, `--accent` for the one that is
  chosen, the whole of it its radio button's label: the button, 22px, its name in bold and a line about it.
- **The page's own first press** (`resurrection_staff_title_act()`, `.rz-titleact`): one gold button beside the title, 44px, where a page has no way
  out. A template without the place for it has the button at the top of the page.
- **How long ago**, to stand in a line (`resurrection_staff_ago()`): "just now", "a minute ago", "3 hours ago", "2 days ago"; and the first words of
  something, 40 letters at most, cut between two words (`resurrection_staff_first_words()`).
- **A row's state** can stand at the end of its first line in any row, not only in one that is the way in, and a row can say whose it is to a
  screen reader where its name does not (`'about'`).
- **Lines in "More"** (`.rz-smore-line`), 15px, beside its buttons; the panel is 300px wide then.

Maintenance task 78 added these, approved by Jim on 2026-12-22 with the pages they are on:

- **One setting of a form** (`resurrection_staff_field()`, `.rz-sfield`): a form in lines' field with any control, or with a value that is only
  read. A word or two can stand beside its label (`.rz-smark`, a 1px `--damage` border, `--size-small`), and why in a line of its own under its help, in
  `--damage`. `resurrection_staff_told()` ties the help, that line and a refusal to the control for a screen reader. "One box of a form" is
  made of it.
- **What is not saved yet**, beside a long form's save (`resurrection_staff_save()`'s fourth, `.rz-ssave-said`): "Nothing changed yet", "1 change not saved", "2
  changes not saved", 15px, `--muted`, there when there is a script. The form says so with `data-rz-changes`; a changed line has a 3px
  `--magic` edge and "Unsaved" beside its label (`.rz-sunsaved`), and the browser asks before the page is left.
- **A line that opens** can have an id, so that a link leads to it.
- **The first words** of something can keep a color code's own letters, where the codes are what is set.

Maintenance task 78b added these, approved by Jim on 2026-12-22 with the pages they are on:

- **Steps, one after the other** (`resurrection_staff_rows()`'s second, an `ol`; `resurrection_staff_number()`, `.rz-stepn`): a row whose picture is its
  number, 17px in a circle of 36px, `--accent`, or `--health` once the step is done. On a phone two buttons of a step stand under its words, in line with them.
- **Something to type**, such as a command, stands in a row's line in `code`, in the text color.
- **Something good to know first**: the line that warns, with a `--health` edge (`resurrection_staff_warning()`'s third, `.rz-warnline-good`).
- **A button that does something that cannot be undone** (`resurrection_staff_button()`'s and `resurrection_staff_press()`'s), in `--damage`, in "More" and among several;
  and **a press that goes once** (`resurrection_staff_press()`'s last, `data-rz-once`).
- **A box for each of several things** (`resurrection_staff_ticks()`, `.rz-sticks`): a line each, 44px tall, the whole of it the box's label: the box, 22px, the
  name, and its state in `--muted`.
- **The question for several** (`resurrection_staff_question()`): one of its lines may be a list (`.rz-ask-list`), one of its hidden fields may have several values, and its
  button may go once.
- **The line of a refused form** (`resurrection_staff_refused()`): the comma or the period after a name is in its link, in the text color and not underlined, at the end of its last line (before: after a long name
  on a phone it stood alone on a line of its own).

Maintenance task 80 added these, for the pages Jim approved on 2026-12-22 and 2026-12-23:

- **A list to choose from in a form's line** (`resurrection_staff_choice()`): a form in lines' field with a `select`. A value that isn't one of its
  options, one that was sent, stands first as it is: "99 (not a valid choice)".
- **A box of several lines in a form's line** (`resurrection_staff_lines()`), three tall.
- **What there is to know about a box** (`'why'`, of the two and of `resurrection_staff_box()`; `.rz-swhy`): a line of its own under the help, tied to the box for a
  screen reader. A choice of cards (`resurrection_staff_kinds()`) can have it too, and what is wrong with what was chosen under its cards.

Maintenance task 81 added no part to `lib/staff_parts.php`. A form in parts (`lib/editor_pages.php`, "An editor's form in lines that open", below) is made of the
line that opens and the form in lines there were. Task 82 gave the line that warns a link at its end (`resurrection_staff_warning()`'s fourth), to where what it warns of can be changed, 44px tall on a phone.

### Staff Home (Maintenance tasks 14 and 74)

As approved by Jim on 2026-12-22 (`superuser.php`, `lib/staff_home.php`; `MAINT14-20261203.md` and `MAINT74-20261228.md`). What needs
staff, in place of 1.1.2's Grotto flavour text. Every part shows only to staff whose flags open the page it comes from. Before task 74 it
had a lead line, four "Server health" tiles (Daily maintenance, Account mail, Update check, Sign-ups), "Waiting for staff" beside "Recent
changes", and Staff chat under This page.

- **Order.** The update notice, as before (`.rz-update-notice`); "Waiting for You"; "The Server Needs These"; "Changed Lately"; the
  translator's part; what a module's `superuser` hook prints.
- **"Waiting for You"**: a row each for "Petitions" (how many wait, when the oldest came, how many are being worked on; the Petitions flag),
  "Reported by Players" (how many wait in Moderation for this staff member, "The oldest came 2 hours ago." or "Nothing reported."; the Moderation flag; since maintenance task 99), every page the
  `moderatepages` hook offers, by its name (the Moderation flag), "Bans Ending This Week" (the Accounts flag), "Said
  Today" (in how many places; the Moderation flag; it opens Everything Said) and "Staff Chat" (when its last line was said, or that nobody has said anything; everyone
  here). A number that is 0 is quiet and has no button, but for what players reported and the page a module offers, which can always be opened. Before: petitions
  waiting and in progress were two rows, a row was a link, and the module's was "Reported on The Crier's Board".
- **"The Server Needs These"** (the Settings flag): a row for each thing the checklist in Settings finds wrong
  (`resurrection_game_settings_checklist()`, the one place that decides it), what is wrong and why, with "Fix", which leads where the
  checklist's own link leads. With none, one line: "Nothing right now." Under them one line on what works, and one on what is off by choice
  (Account Mail, Web Maintenance, sign-ups, each a link; before maintenance task 78b: "account mail", "web maintenance"), with the number of accounts, a link to them, for the Accounts flag.
- **"Changed Lately"** (the Settings flag): the game log's last ten entries, as the log shows them, the days one heading lower, with "Game Log"
  at the heading's end.
- **Nothing here.** An account whose flags open none of these pages sees the staff chat's row and one line saying so; the navigation lists the
  pages it can open.

**Staff Chat** (`superuser.php?op=chat`): the talk first, with its own line over the box, then the cave's story, every word, in the text
color, then "Only staff read this." Staff Home is its way out and stays marked in the navigation (before: "Staff chat", the story in its
color first, no way out). Where a module closes the talk, neither it nor the last line shows.

### Staff screens: the players' pages (Maintenance task 15)

The Players section's pages (`MAINT15-20261203.md`), each in the staff shell, each list an admin table (above, "Admin
tables") until the task its own section names. Every address, op, field name, token and flag check is as before; the old links
(`sort=`, `duration=`, `page=`, `area=`) still work.

- **Accounts** (`user.php`), an account's page and what is under it are below, "Accounts" and the three sections after it, since
  maintenance task 75.
- **Bans**, **Add a Ban** and **Petitions** are below, "Petitions" and the four sections after it, since maintenance task 77, with
  Contributor Points.
- **Moderation** (`moderate.php`) is below, "Moderation" and the three sections after it, since maintenance task 76, and since task 99 one page with
  what were Bios and Mottos and Links (`bios.php`, which leads there).

### Accounts (Maintenance task 75)

As approved by Jim on 2026-12-22 (`user.php`, `lib/account_list.php`; `MAINT75-20261228.md`). The list of accounts, made of the staff's
parts. Before: an admin table of nine columns, each heading a sort, with a card a row on a phone.

- **The find**: "Name, login, email or number", "Order" and "Find", with "Clear" while something is sought, in one POST (before: the box
  alone, "Find accounts by name, login, account ID, email, IP or browser ID" and "Search"). The orders are "Last On", which the list opens
  with, "Number", "Login", "Name", "Level", "Longest Away", "Pages Seen", "Network Address", "Browser" and "Email", each sorting as
  the table's heading did. A name is found by its letters in order, an accented one among them (before: by its bytes).
- **One line** says how many there are, or match what, and which are shown: "101 accounts. These are 51 to 100." (before: "101 accounts,
  most recently on first. Showing 51 to 100."). The pages are under the list, 50 accounts each.
- **A row** is the way in: the portrait as mail shows it, the name, and "Level 14, hespera, today", or "Level 8, rowan. Playing now" while
  the player is on. Then "Edit", and under "More" "Ban", "Debug Log" and "Delete" (before: four in an Actions column). Ordered by pages seen,
  network address, browser or email, the row ends with that value on a line of its own; the list shows none of them otherwise.
- **After "Delete"** the list says who was deleted, or that nothing was, and why (before: "1 user deleted." or "0 user deleted.").
- Gone: the three totals under the table, which Numbers has for every account.

### One account (Maintenance task 75)

As approved by Jim on 2026-12-22 (`user.php?op=edit`, `lib/account_page.php`, `lib/user_editor.php`; the fields, with 1.1.2's labels, are in
`MAINT21-20261204.md`). Before: "Accounts", ten tabs, two buttons "Save", three buttons at the top, the player's last page in a frame at the
foot, and everything else under "This page".

- **Its title** is the player's name, title and all, its color codes out; the way out is "Accounts", or "Petition 12" when a petition led
  here, whose number every page under the account keeps. Under it the portrait beside "Level 8 Human" and "Number 2, last on today".
- **While the player is on**, a warning: "Rowan is playing right now. If something you change here has changed for them since you opened this
  page, nothing is saved, and the page says so." (before: "Warning: This user is probably logged in at the moment!").
- **One form in ten lines**, the first open: Account, Character, Numbers, Gold and Gear, Today, While Dead, Clan, Staff Powers, Modules and
  Stored Records (before, as tabs: Account, Character, Stats, While dead, Gold and gear, Daily and personal, Clan, Staff flags, Records and
  stored values, Companions and fight). Race and Specialty are under Character, and the turns and player fights left under Today (before:
  Stats). Every label, help line, name and value is what it was. What each line says is in it: "1,457 gold, 6 gems, Broadsword".
- **Staff Powers** offers only the flags that guard something, in the navigation's groups, each named by what it opens; one the staff
  member cannot change is greyed out (maintenance task 15).
- **Modules** lists each module with something to set for a player, by name, a link to its page; one that is off says "Turned off" (before:
  links under "This page").
- **Stored Records** says "For repairs only" and leads to the repair. When a stored value can't be read it says how many instead, and
  stands open. The values are text, a line or a list, never a field: "5 links", each buff with its rounds left, "Unreadable" with its size.
- **A title a module adds** (`modifyuserview`) is a line of its own after these, its fields under it.
- **"Save the Account"** is the long form's save. A done save gives the page again with one line at its top on what was saved; a refused one
  has what is wrong beside each field, everything that was typed but a password, and a link to each at the top.
- **"Help Them"**: "Give a new day", "Get them unstuck" and "Let them in without confirming", a row each with "Give", "Unstick" and "Allow"
  (before: "Grant New Day", "Fix Broken Navs" and "Allow sign-in without confirmation"). Each asks first, as before.
- **Then** "Their Page", "Debug Log", "Last Page They Saw" when one is kept, in a tab of its own, "Contributor Points" for its flag, and "Ban".

**A module's preferences** (`subop=module`): the module's name is the title, the player's the way out, and one line says whose they are. The
form is `showform()`'s, as it was. A module with nothing to set says so. Refused (400, maintenance task 94; before: the small page,
with what was typed gone), the page again with everything typed: one line at the top that links to each refused box, and why under
each box, as a module's own settings page has it. What the module's own check refuses stands at the top, with everything typed
kept. The tab that opens holds a refused box.

### An account's record (Maintenance task 75)

As approved by Jim on 2026-12-22 (`user.php?op=debuglog`). "Rowan's Record", with "Rowan" the way out: the account's debug log as log lines under
their day, an entry's words as they were written. Under one, when there are any, its field and value ("gems, 1"), "by" whoever did it when that
isn't this account, and "to" whom; an account that is gone is named as the Game Log names it. 100 a page with "Newer" and "Older" (before: 500,
the field and value first, the two names of an entry somebody else made the wrong way round). Then "Last Page They Saw": the kept page's own
title, when they were last on, and "See It", in a tab of its own.

### The repair (Maintenance task 75)

As approved by Jim on 2026-12-22 (`user.php?op=repair`, `lib/stored_state_repair.php`). "Repair Oswin's Record", with "Oswin" the way out, and an
asking card for each value that fails: its name in plain words ("What Helps Them in Fights"), what is stored in a box in the ground's color, why
it fails in a quiet line, what the fix does, and "Fix It" in gold (before: "Stored state repair", a box each with "Buff list", "Fails its
check:" and "Repair"). Then one line that everything else is sound, or, with nothing broken, one that says so.

### Moderation (Maintenance task 99)

As approved by Jim on 2027-01-01 (`moderate.php`, `lib/moderation_list.php`; `MAINT99-20270101.md`). One page, "Moderation", with four tabs. Before: four pages, "Moderation",
"Moderation Record", "Bios" and "Mottos and Links" (approved on 2026-12-22, maintenance task 76; `MAINT76-20261228.md`), and nothing for what players reported.

- **The tabs** are the board's (`.rz-boardtabs.rz-modtabs`), on a phone two by two: "Reported", with how many wait in `.rz-badge` while there are any, "Everything Said", "Players' Pages"
  and "Record". Each is there for who may open it; the title stays "Moderation".
- **A row** of Reported, Players' Pages and the Record (`.rz-modrows`): a 1px `--border` line over it and under the last, the player's picture 40 by 48px, and beside it a line in `--muted`, 15px, whose name
  is bold, 17px, `--text`, with the clan's tag, how long ago and where; what was said, 18px (17px on a phone), or the page's parts, "Motto", "Words" and "Links", each on a line, a part with nothing in it left
  out; what else there is to know, `--muted`, 15px; who reported it, behind a 2px `--accent` line (`.rz-modwhy`), the name in `--text`; then its buttons, side by side.
- **"Take It Down"** opens in its place, a `<details>` (`.rz-modopen`), over the width of the row and in place of its other buttons: a `--raised` card (`.rz-modask`) with, for a page, a box to tick for each
  part that is there, "The motto", "The words", "The links"; "Why? The player reads this." over one line filled in with "It broke the game's rules."; for a line and the Accounts flag "Ban them for 3 days
  too"; then "Take It Down", gold, and "Cancel", which closes it. With a script the line has the focus and Cancel gives it back to the button. What is wrong stands under its box in the damage color, the box's
  border too, with a link to it at the top of the page, and what was typed and ticked is kept.
- **The dots** of a row (`.rz-moddots`, a post's, 46px wide): "Their Page", and for the Accounts flag "Their Account" and "Ban", which opens Add a Ban with its reason filled in: the line, or what the page says.
  The game's own line and a character that is gone have none.
- **After a press** the same tab with one line at the top: "Taken down. A letter tells Knight Wystan why." and what came of a ban, "Kept. Its reports are closed.", "Back in its place. A letter tells
  Farmboy Oswin.", or why nothing was done.

**Reported** (`moderate.php`, 25 to a page): lines and players' pages in one list, the most open reports first, then the oldest. A reply has 'A reply to Farmboy Oswin: "..."' under it; a page whose part was
something else when it was reported 'When it was reported the motto said: "..."'. Under it each reporter and "why" in quotes, or "gave no reason."; of what is one's own "A player" in place of the name. Then
"Take It Down", "Keep It" and the dots. With nothing: "Nothing reported." Under the list a row for each page a module offers (the `moderatepages` hook, before this task on the moderator's list): its name,
"Reported by players." or "Nothing reported.", how many wait, and "Open".

**Everything Said** (`op=said`) is the moderator's list as it was:

- **"Where"**, a choice, and "Show": "Every Place", then the places in three groups, "The Game", "Modules" and "Clan Halls", each only the
  places this staff member may moderate. It posts, and the answer is the place's address. A place the page does
  not offer them, asked for by the choice or by an address, is the small page.
- **The talk** is one list in the order it was said, the newest last, 25 lines a page, "Older" and "Newer" under it. A row is the chat's own, all of it the label of its box, 68px tall or more, on `--raised` while it is ticked: the box, 22px, then
  the portrait, the name in `--accent` for one's own, the time and the place, `--muted`, 15px, and under them the words, 17px. On one place's
  page the place isn't said. The name leads to the player's page. "Ban", for the Accounts
  flag, at the end of the first line, leads to the ban form with the line as its reason, as plain text: a clan's tag is `<EMBER>` before the name.
- **The box that asks why**, the same words and the same line as above (before: a ban's reason alone, "A ban lasts 3 days. The player reads this reason:", and only for the Accounts flag), stands in the
  bar (`.rz-mreason`, `resurrection_staff_save()`'s `$over`), on a row of its own over the buttons and at most 640px wide. It is there while a line is ticked, and after a press that was refused for its
  reason, with what is wrong under it; with nothing ticked the bar is the buttons alone. The stylesheet does it (`:has()`), so it holds with no script, and a browser without `:has()` shows it always.
  (Until the task's follow-up it stood under the last row, and with a long list nobody saw what the letter would say.)
- **The bar** is the save of ticked rows: "Take Down", with a script "Take Down 2", and "Take Down and Ban" for the Accounts flag (before: "Delete" and "Delete and Ban"); on a phone each is as wide as its words need, and with lines ticked their words are 16px, so that "Take Down 12"
  and "Take Down and Ban" stand in one row down to 375px wide; narrower, one over the other. What gets the focus scrolls clear of the bar with the box in it (`scroll-padding-bottom`), and a line ticked at the
  bar's edge with the mouse is brought over it by the script, since the bar grows.
- **After a press** the same place and the same page of it. Nothing ticked: it says so. Without a reason: 400, the ticks as they were, what is wrong under the box and a link to it at the top.
- **"Say Something as Staff"**: the talk's own form, with a choice of place on "Every Place". Then, there, one line
  on where the clan halls' and the petitions' talk is.
- A clan hall is named by its clan, as text (maintenance task 20): "Clan hall: Order of the Ember", or "Clan hall of a clan that no longer
  exists (clan 3)"; in the choice, "<EMBER> Order of the Ember". A petition's notes are "The notes on petition 4" wherever a row names them (before: the key).

**Players' Pages** (`op=pages`; before: Bios, and Mottos and Links): "What players put on their own page, newest first.", a row a player with the three parts together, at most 100, "New" beside the time
when it was written after the viewer's last page before this sign-in, how many open reports the page has, what the word filter says of the motto or the words to a moderator, "Take It Down" and the dots (before:
"Block", "Block Motto" and "Clear Links", each of which asked on a page of its own). Then **"Stopped by Staff"**: "can't write a motto", or "can't write words on their page", "Farmboy Keeper took it down 4 days ago."
where the record knows, and "Let Them Write Again", which asks nothing (before: "Blocked", "Unblock" and "Unblock Motto").

### The moderation record (Maintenance task 99)

The tab "Record" of Moderation (`moderate.php?op=audit`), as approved by Jim on 2027-01-01. Before: "Moderation Record", a page and an entry of its own (maintenance task 76), a list of lines with a box each
and "Put Back" in a bar. Its own flag opens it, with the moderation flag or without (since maintenance task 89).

- **"Show"**: "Everything, Last 75", then a group "By Moderator" with one for each, and a group "Modules" with each module's own record,
  which leads to its page. The addresses are what they were. An author who took down their own line isn't a moderator there.
- **A row** is Moderation's: whose, and where, or "the motto and the links on their page"; what it said; 'Taken down by Farmboy Keeper, 2h ago. "No lists of names."', the exact time its title, with "and banned for
  3 days" where it was; and "Put It Back". One from before this task has no reason. One that can't be read says so and has no button, and neither has a line its author took down: "Its author took it
  down 2h ago, while it was reported. It can't be put back."
- **After a press** the record again, with one line: that it is back and who was told, that a reply waits for its post, that a part written anew since stays, or why it can't be put back.

### Taking a post down from its dots (Maintenance task 99)

As approved by Jim on 2027-01-01. "Take It Down", for a moderator on anybody else's post, opens a page in the frame the talk stands in, "Take Down a Post" or "Take Down a Reply", as "Report a Post" is one: the line
with its author, when and where in a `--raised` block (`.rz-reported.rz-modline`), who reported it if anybody did, then the box of Moderation (`.rz-modask-page`) with "Cancel" the way back to where it was
pressed. Afterwards that place again, with what was done over its box. Before: "Delete", which took it down at once and said nothing.

### The Crier's Board's two pages (Maintenance task 76)

As approved by Jim on 2026-12-22 (`modules/criersboard.php`, `op=staff` and `op=staffaudit`). Before: "The Crier's Board: reports" and "The Crier's
Board: audit", three admin tables with a reason box and "Remove" in every row, "Keep", "Restore", and links to each other under "This page".

- **"Crier's Board Reports"**, with "Moderation" the way out. "Reported", with how many wait at the heading's end, the most reports first, 25 a
  page: a row with the portrait, the name, the words in quotes, "A notice, pinned 2 hours ago." or "A reply, pinned 1 day ago.", "3 reports:" and
  a line for each with who made it and why, or "no reason given". "Take It Down" opens on "Reason", which is needed, and its button; under
  "More" are "Keep It" and, for the Accounts flag, "Their Account". Then "Newest on the Board", the same rows with "Take It Down" alone, and
  "What you take down goes in the moderation record, and you can put it back.", which stands there for the record's flag (since maintenance
  task 89).
- **"Crier's Board Record"**, with "Moderation Record" the way out: a row for each line that was taken down, or that its author deleted while it
  was reported, with who did it, why, when and how many reports it had, and "Put It Back" where it can be. One that is back already says who
  put it back; one that is gone says so.
- After a press the page it was made on, with one line on what was done.

### Petitions (Maintenance task 77)

As approved by Jim on 2026-12-22 (`viewpetition.php`, `lib/petition_pages.php`; `MAINT77-20261228.md`). Before: an admin table (Number, From, Sent,
Staff notes, Last updated by, Updated, Actions), grouped by status, with "View", a choice of statuses with "Set status", and "Close" in every
row, "What each status means" under it and "Refresh" under "This page".

- **The groups** in the statuses' order, each status its heading: "Top Level", "Escalated", "New", "Being Worked On", "Bug or Suggestion",
  "Awaiting Points", "Informational", "Closed" (before: "Top level", "Unhandled", "In progress", "Bug or suggestion", "Awaiting points").
  "New" and "Being Worked On" are always there, with "None." when there is none and "On an older page." or "On a newer page." when theirs
  are on another; the others when something is in them.
- **A row** is the way in: the portrait, the name, the first words of what they wrote in quotes and how long ago; under them, where there are any,
  "2 staff notes. Last touched by Farmboy Keeper, an hour ago." A visitor has the plain picture, the name they gave and "Not signed in.",
  and an account that is gone "Their account is gone."
- **Under "More"** "Take It", which makes it Being Worked On, on every petition that isn't that or closed, and "Close", on every one that isn't
  closed. Any other status is set on the petition. After a press the same page of the list, with one line on what was done.
- **"The Statuses"** is a line that opens on what each is for, then what a module says there. Under it "A closed petition is deleted after 7
  days.", and what this list deleted, or that it couldn't.
- **50 a page**, the oldest first, with "Older" and "Newer" (before: a link for each page under "This page"). The page is
  remembered, as before.

### One petition (Maintenance task 77)

As approved by Jim on 2026-12-22 (`viewpetition.php?op=view`, `lib/petition_pages.php`). "Farmboy Oswin Asks", with "Petitions" the way out. Before: "Petitions",
its record as a list of names and values, a choice of statuses with "Set status" and "Close", "What was sent" with every field under its label, the
staff's notes, and its links under "This page".

- **Who asks**: the portrait, the name, the address they gave and how long ago; "Their Account" for the Accounts flag, "Their Page", and "Contributor
  Points" for its flag, quiet links at the end, under it on a phone.
- **Their words**, 19px, each line's end kept. Then "The Letter They Reported" as a report shows it, when they reported one, "What They Sent With It"
  the same way for what a module's link or an older petition holds, and a module's own fields under their names. A letter reported from its own page stands in a petition
  under a field of its own.
- **"Status" and "Set"** on one line. The petition again with one line on what was done; closing goes back to the list.
- **"Answer"**: a box and "Send", in gold, with "Goes to Oswin as mail in the game. Their petition goes under it." (before: "Write mail", which
  opened the mail). "Write It in the Mail" beside it, a quiet link, leads there still. What the mail refuses stands under the box, with the words
  as they were typed in it. For a visitor "Answer Them by Email" is a link their own mail program opens, or a line says that they left no
  address; a line says so too when an account is locked or gone.
- **"Staff Notes"**, "Only staff read these.", the notes as before and "Add a Note" (before: "Add information").
- **"More About It"** is a line that opens: its number, when it was sent, who last touched it and when, the address it came from, the name they
  had then when it is another now, and "The Page They Were On", with "Show It" and "Hide It" (before: "Show Details" and "Hide Details").
- **At the foot** the one before and the one after with the same status, "Previous: New" and "Next: New" (before: "Previous
  Unhandled" and "Next Unhandled" under "This page").
- **Its first screen** at 390 x 844 has the words and the status.

### Bans (Maintenance task 77)

As approved by Jim on 2026-12-22 (`user.php?op=removeban`, `lib/ban_pages.php`). "Add a Ban" in gold beside the title. Before: thirteen chips over an admin
table (Banned, Reason, Ends, Affects, Banned by, Last refused, Actions), and "Add a ban" and "List/Remove bans" under "This page".

- **"Show"**: "Every Ban", or ending within one of twelve spans from 1 week to 4 years. It posts, and the answer is the span's address.
- **A row**: whom it stops ("Farmboy Grub", "Farmboy Grub and 3 more", "Nobody Yet"), the reason in quotes, who set it, and when it ends: "Ends today",
  "Ends in 2 days", in `--health`, or "For good", in `--damage` (before: "Through Dec 05, 2026 (in 2 days)", "Never (permanent)"). "Lift", which asks
  first. Under "More" five of those it stops, each to their account, "And 3 more.", who is matched and let in all the same ("1 more is on
  the staff, and no ban stops them."), "The address 198.51.100." or "One browser, " and its number, the last day it holds and when it last
  stopped somebody.
- **Whom a ban stops** is what the login does: an account that a flag of the staff's or its own setting lets in is not counted (before: it was).
- **"Lift"**'s question says how many bans go when more than one stands on the same address or browser (before: it said nothing of them). Then
  the list, with one line (before: nothing said).
- **Under the list**: "A ban stops an address or a computer, and everyone who uses it. It stops them at the login: whoever is in the game stays until
  they log out."

### Adding a ban (Maintenance task 77)

As approved by Jim on 2026-12-22 (`user.php?op=setupban`, `lib/ban_pages.php`). "Add a Ban", with "Bans" the way out; from an account "Ban Farmboy Grub",
with "Their Account". Before: two radio buttons with a box beside each, and under the form an admin table for the browser and one for each
start of the address that somebody had, a letter shorter each time.

- **"What to stop"**, two cards: "An address", everyone who comes from it, and "A browser", one browser, whoever uses it. Only the box of the card that is
  chosen stands under them, by the stylesheet alone (`:has()`); a browser that doesn't know it has both.
- **The box**: "The address", 40 letters at most, or "The browser", 32. From an account it holds theirs. Of an address with colons it holds the first four groups, one
  home's, and the hint says so.
- **"How many days"** (14), with "0 means for good.", and **"Why"**, which is empty but for the reason a moderator's link brings, with "The player sees it."
  Then **"Ban"** on the long form's bar.
- **Refused**, the form again as it was sent with what is wrong under each box and one line at the top that links to them (before: only a missing
  reason was; the rest was a plain page). **Saved**, the list, with one line on whom it stops and until when, or that it stops nobody yet.
- **"Who Else Is Near"**, from an account, is a line that opens on the accounts with the same browser, then those whose address starts the same, each range with
  "Use This", which puts it in the form by a script. An address with dots is cut at its dots, the whole, three parts and two; one with
  colons after four groups and after three, never past a "::". 25 accounts a range at most, then "And 12 more."
- **For an account no ban stops** a line over the form says so.
- **Its first screen** at 390 x 844 has the two cards and the first box.

### Contributor Points (Maintenance task 77)

As approved by Jim on 2026-12-22 (`donators.php`, `lib/points_page.php`). Its way out, when it was opened from an account or a petition, is that page by its name; else it
has none. Before: "Contributor points", "Character", "Points" and "Reason", with "manual entry" in it, over a table of who has points, and "Return whence you came" under
"This page".

- **The form**: "Who", part of a name is enough; "How many", a minus takes points away; "What for", which may stay empty, "The player reads it in a letter.";
  "Next" on the long form's bar. What is wrong stands under its box.
- **"Who Has Points"**: the 25 with the most, a row each with the portrait, the name, "50 points, 20 spent" and "Give More", which fills in the name.
- **After "Next"** a page of who the name fits: "Give 5 Points" its heading, the reason under it, a row each with what they have and the button, "Give 5 Points" or
  "Take 5 Points", or that they don't have that many. "Change It" goes back to the form with what was typed.
- **Afterwards** the page again, with one line.

### Staff screens: the World pages (Maintenance task 16)

The World section's pages (`MAINT16-20261203.md`), each in the staff shell, titled as its entry, each list an admin
table (below, "Admin tables"). Every address, op, field name, token and flag check is as before; the old links
(`level=`, `id=`, `op=`) still work. Creatures, Masters, Weapons and Armor are redrawn since maintenance task 80: "The editors' pages" and the
sections after it, below; Mounts, Companions and Drinks since maintenance task 81, and Titles, Taunts and Rude Words since task 82, in the sections after those.

- **The lists.** Until maintenance task 80 Creatures (ID, Name, Level, Weapon, Win message, Death message, Author, Actions), Masters ("Training
  masters, by level"), Weapons and Armor ("Weapons for N dragon kills, by damage", "Armor for N dragon kills, by
  defense"); until maintenance task 81 Mounts ("Mounts by category, cheapest first": Name, Cost, Features, Owners, Actions), Companions
  ("Companions by category, then name") and the Drink Editor ("Drinks at the inn, by ID"); until maintenance task 82 Titles
  ("Titles, by dragon kills") and Taunts ("Taunts the monsters say when they kill a player"); until task 82b Dag's bounty lists ("Bounties", below). Actions
  are named: Edit, Delete, Close (and, until task 81, Activate, Deactivate, Give, Take). Each Delete and Dag's Close ask first, on a page
  from the server since maintenance task 20 ("Staff screens: the pattern", "Asking first").
- **Filters on the page.** Until maintenance task 80 Creatures had its search ("Find creatures by name, weapon, death message or author") and the
  level filter ("Level (creatures):", a chip a level naming its count); Weapons and Armor the dragon kill filter
  ("Dragon kills (weapons):", "Dragon kills (pieces of armor):"), 0 to one past the highest. A `--muted` line over each
  list gives its count. From maintenance task 20 to 82b Dag's bounty lists had "Show:" (All bounties, Open bounties, Closed
  bounties) on every page of the lists and, on a list, "Order by:" (the columns the list showed) and "Direction:"
  (Descending, Ascending), each chip at 1.1.2's address; the list's caption named its order ("Open bounties, by amount,
  descending").
- **The codes help** (Masters on a line that opens since maintenance task 80, and Taunts, its list and one taunt, since task 82; `lib/content_editor.php`, `div.rz-codes`). A plain line saying where the codes
  work and that case matters, then a definition list: each code in `code` (`--accent`), what it gives beside it; on a
  phone the meaning goes under its code. The pronouns are named by what `lib/substitute.php` gives (%s him or her, %o
  he or she, %p his or her).
- **The mount and companion forms**, until maintenance task 81 ("One mount" and "One companion", below). Grouped under plain headings (`h3.rz-form-group`, 20px above and 8px below),
  each group a stacking label-and-field table as before. Availability is a
  select of the places the game has; a stored place it lacks is the first choice, chosen, "Available nowhere: Qexelcrag
  is not a place in this game", with a `--muted` note under the select (`p.rz-form-note`) saying that saving keeps it.
  The list names the same under the mount's or companion's name (`span.rz-cell-note`). A yes-or-no field is a Yes or No
  select (the mount's "Player is invulnerable:"), or a checkbox in its own label (the companion's, as before).
- **A mount's owners**, until maintenance task 81 (under "More" since, "Mounts", below). The Owners cell is a list (`ul.rz-affects`, as Bans' Affects was until maintenance task 77): the first five owners by login,
  each a link to the account for staff who may open Accounts, then "and N more" in `--muted`; "No owner" when none.
- **Nasty words** (`badword.php`), until maintenance task 82 ("Rude Words", below). A `--muted` note named the setting as Settings does, with a link to its place; Test a word; Find a word in the lists; then Good
  words and Nasty words, each a plain heading, its add form and its remove form, and its list closed: a `details.rz-word-list` whose `summary` named the count ("62 words: show them"), opening without script. A find
  opened both lists with only the words that held it.
- **Players follow-ups.** A quick ban with its reason emptied is refused above the comments in a `p.rz-form-refused`
  (`role="alert"`) and nothing is deleted. A section's own moderation page showed 25 comments a page, as the overview; since maintenance task 76 "Moderation", above.
  A comment's section is named as the place names it ("(Dark Horse Tavern)"). The Message of the day window is titled
  "Message of the day", and its staff actions are the named buttons Add a message and Add a poll.

### The editors' pages (Maintenance task 80)

What Creatures, Masters, Weapons and Armor have in common (`lib/editor_pages.php`), as approved by Jim on 2026-12-22 and 2026-12-23. Before: each list was an admin table with its links under "This page", and each form `showform()`'s table, or,
for a master, five boxes one under the other.

- **A list**: titled as its entry, "Add One", gold, beside the title (before: "Add a creature" and the like, under "This page"), and a row for each thing, the whole row the way in. "Edit" beside
  it where there's room, 601px and up; the rest under "More", with "Delete" in `--damage`. A name is shown without color codes, and one that is none is "No name".
- **A thing's page**: titled by its name (before: "Creatures"), or "A New Creature", "A New Master", "A New Weapon", "A New Piece of Armor". Its way out is the list, at the level or the set it was
  opened from. A form in lines' field for each box, its help under its label, "Save" in sight. From 601px on a box takes half the line at most, 320px at most, so that the help has room.
- **A portrait over the form** (`.rz-sfoe`) is 88 x 106 in the parts' "Who a page is about", and in a list 40 x 48: the one the fight shows (`resurrection_editor_portrait()`, `Art::foe()`), by the row's number, else by the type a
  module names through `creatureportrait`, else the unknown one.
- **Saved**, the list at the level or the set the thing is in now, by a 303, with one line in the done note (z30, 2026-12-23): "Saved: Big Hairy Spider.", "Added: Big Hairy Spider.", "Nothing was changed." (before: the form or the list
  again on the answer to the POST, with a bare line, "Creature saved!").
- **Refused** (z31, 2026-12-23): 400, the page again with everything typed, "Nothing was saved. Look at:" with a link to each box in the refusal box at the top, and why beside each, all at once (before: "Invalid request." on a white page, and what
  was typed was lost). Why is what to do: "Too long. It holds 50 letters, and this has 53.", "Give it a name.", "Choose a level from 1 to 18.", "Write a % twice, %%, when it is no part of a code: this speech has a
  code in it.", "That couldn't be read. Type it again." The browser checks nothing (`novalidate`).
- **Changed meanwhile by somebody else**: 409, the page again with everything typed, on the same box at the top "Somebody else changed this since you opened it. Nothing was saved. What's stored now stands beside each box that differs. Save again to
  put yours in its place:" with a link to each, and under the help of each such box, in `--magic` like what is changed on Settings, "Stored now: Sticky webs", with the same 3px edge (before: "Expired or repeated action." on the small page or "This changed. Reload the creature editor before acting." on a white one, and what was typed was lost).
- **Every other refusal** is the small page, "Not Now", with one button, the way back to the list (before: a bare line).
- **"Delete"** asks on the asking card (y25, 2026-12-22), titled by the name, "Delete Big Hairy Spider?" (before: "Delete this creature?" over the name), with the lines it had, and what it means for the players where it's the last one of its kind. Answered, the list as it was with "Deleted: Big Hairy Spider."

### Creatures (Maintenance task 80)

As approved by Jim on 2026-12-22 (`creatures.php`, `lib/creature_pages.php`).

- **The find**, in one form: "Name, weapon or author", "Level" and "Find" (before: a search of its own, and a chip for each level). The choice has "Every level, with 288" and each level with how many it has, "1, with 20". It posts, and the answer is the list's
  own address by a 303. It opens on level 1. The box has a line of its own up to 760px and from 901 to 1,000, where the menu stands beside a narrow page.
- **The line under it** (`--muted`) says how many fit, and how many more do on other levels, with "Show them all": `8 creatures at level 1 match "hank". 80 more do at other levels.`; `No creature at level 2 matches "silence". 2 do at other levels.` A level alone has none: the choice has its number.
- **A row**: the portrait, the name, "Level 1, Blunt Horn. By Appleshiner", without the last part when nobody is named (before: eight columns, among them the ID and both messages). "More": "Copy" and "Delete".
- **Fifty to a page**, with the shared page links and "These are 51 to 100." (before: a find was one page of up to 288).
- **Its first screen** at 390 x 844 has the find and the first rows, from 420px (before: 830px; the page was 393px wide there).

### One creature (Maintenance task 80)

As approved by Jim on 2026-12-22.

- **On top** its portrait, its level and its numbers as they are stored: "12 hit points, 2 attack, 1 defense, 14 experience, 36 gold. Set by its level.", or "Its own numbers. Level 17 has 178, 33 and 24." (before: neither was on the page).
- **The boxes**: "Name", "Weapon", "Level" (1 to 18; a level of a host's own stands first until another is chosen), "Lives in", "When it dies" and "When it wins" (before: "Creature Name", "Weapon", "Win Message (Displayed when the creature kills the player)", "Death Message (...)", "Level", "Creature is in forest?" and "Creature is in graveyard?").
- **"Lives in"** is one choice: "The forest", "The graveyard", "Both", "Nowhere" (before: two choices of "Yes" and "No", which it is still stored as).
- **"How it fights"** is a line that opens, for staff whose flag sets it, with two cards: "The usual way" and "It steals gold" (before: "Creature's A.I.", a box for a script). A script the game doesn't know, which only a host's own hand can have
  stored, is a third card, "A script of its own", until another is chosen. Staff without the flag have one quiet line where a creature steals.
- **"Copy"** is a new creature's page with everything filled in from the other; a way of fighting that isn't copied is said in a quiet line on top.
- **A module's settings** for the creature are a line each under the boxes, as "An editor's form in lines that open" has them (maintenance task 94; before: "The Modules' Settings" under the form, a row for each module that led to a page of its own, and until task 80 links under "This page"). Saved with the creature, in one press; the old address leads to the module's line. What is told under the boxes about a way of fighting stands over those lines.

### Masters (Maintenance task 80)

As approved by Jim on 2026-12-22 (`masters.php`, `lib/master_pages.php`). A row each, by level: the portrait, the name, "Level 1, Small Dagger" (before: a table). "More" has "Delete".

- **A level without a master** is named at the top in the line that warns: "There is no master for level 5. Players there challenge the nearest one below.", as training picks one, or, where there is none below, "Players there have nobody to challenge, so they can't go on." (before: nothing).
- **Under the list** the two sentences that were under the table, in one quiet line.

### One master (Maintenance task 80)

As approved by Jim on 2026-12-22. The drawing has no portrait; the task's brief has.

- **On top** the portrait, the level and the numbers as they are stored, "12 hit points, 2 attack, 2 defense" (before: none).
- **The boxes**: "Name", "Level", a choice of 1 to 14 (before: a box for any number), "Weapon", and "When the player wins" and "When the player loses", three lines each (before: "Master's speech when player wins:" and "... loses:", five lines each).
- **"Words That Stand for Others"** is a line that opens, with "%w is the player, %x their weapon" beside it, on the codes with their meanings whole (before: under the form, always open).

### Weapons and Armor (Maintenance task 80)

As approved by Jim on 2026-12-22 (`weaponeditor.php`, `armoreditor.php`, `lib/equipment_pages.php`). Armor looks as Weapons does.

- **"For players with"**, a choice, and "Show": "No dragon kills (15)", "1 dragon kill (15)" and so on, and the next one after the last, "13 dragon kills (none)" (before: a chip for each).
- **A row**: the name, "5 damage, 1,575 gold" or "5 defense, 1,575 gold" (before: a table). "More" has "Delete".
- **A set with nothing in it** says who is sold what: "There is nothing here yet. Players with 13 dragon kills or more are sold what those with 12 dragon kills are, until there is."

### One weapon (Maintenance task 80)

As approved by Jim on 2026-12-22; one piece of armor has "Defense" for "Damage".

- **"Damage"** is a choice of 1 to 15, each with its price, "5, 1,575 gold", so that it's right with no script (the drawing had the price in the help). A price of a host's own stands with its number as it's stored.
- **"For players with"** is a choice of the sets there are, the next one and the one the address names, with what a set is in its help (before: "Weapons for 5 dragon kills." over the form, and no way to change it).
- **The first of a set**, after a save: "Added: Dragon Tooth. It's the only one players with 13 dragon kills or more are sold."

### An editor's form in lines that open (Maintenance task 81)

What the pages of a mount, a companion and a drink have beside "The editors' pages" above, as approved by Jim on 2026-12-22 (`lib/editor_pages.php`, for the editors after them too). Before: a mount's form was 33 boxes in five tables, 5,438 pixels
tall at 390 wide; a drink's one table of 25, with 26 lines of notes under it, 6,352.

- **The parts** are lines that open (`resurrection_staff_fold()`, `.rz-sline`), the first one open: the part's name, and beside it, under it at 600px and below, what it holds now, in `--muted`: "6 gems, and 20 gold a level to feed", "Pony Attack: hits 1.2 times as hard, for 20
  rounds", "2 of 5 written". Nobody has to open a line to see what's in it. Before the script and without it a line opens with a press; nothing is loaded for it.
- **The save button has its own words**, "Save the Mount", and stands in sight over every line.
- **A line with something wrong in it** is open and says so in place of what it holds: "1 thing to look at", "2 things to look at". A line with a box that somebody else changed meanwhile is open too. What is named at the top stands in the page's order.
- **A module's settings** for this one thing are a line each, after the page's own, named as Modules names the module ("Dark Horse Tavern", "Gold Mine", "Race - Dwarf"). What it holds is up to two of the settings that aren't what the module declares, in its own words, or the
  first when there is only one ("Can this mount find the tavern: No"), or "Nothing set". A module that is off says "Turned off", to staff who may not manage modules with why there is nothing to change. One press saves them with the thing (before: a link under "This page" to a page of
  their own for each module, with a save of its own).
- **A module that went meanwhile**: 409, "What Gold Mine had to set isn't all here any more, and what was typed for it isn't either. Nothing was saved. Save again to keep the rest."
- **In the player's frame**, for a player whom a module lets open its editor, the page has the staff's styles, its way out is the list, "Add One" is the first thing on the list, and at 600px and below the save button stands over the tab bar.

### Mounts (Maintenance task 81)

As approved by Jim on 2026-12-22 (`mounts.php`, `lib/mount_pages.php`).

- **A heading for each kind**, in `<h2>`, and "No Kind" (before: "Category: Horses", a row of the table). The kinds and the mounts stand in the order they had, by price.
- **A row**: the name, "6 gems, 1 more forest fight a day. No owner.", and its state, "For sale" in the good color or "Not for sale" in the bad one (before: "Cost", "Features" with "FF: 1", "Owners" and four or five actions, a card of each at 600px and below). A price is "6 gems and 200 gold" or "Free". A
  place the game doesn't have is a line of its own: "Available nowhere: Romar is not a place in this game."
- **"More"**: "Give Me One" (before: "Give"); "Stop Selling" or "Sell It" ("Deactivate", "Activate"); "Delete" once it's off; its owners, "Its owner:" or "Its owners:", the first five by login, each a link of 44px for staff who may open Accounts, "and 2 more" (`.rz-sowners`; before: a cell of the table); and what
  modules say of it, "Travel: 0, Darkhorse: 0." (before: in "Features").
- **Under the list**, quiet: "To delete one, stop selling it first. Anyone who owns it then gets the whole price back." (before: two sentences, and "Deactivate first to delete" in each row).
- **A press answers** with one line on the list: "You have the Stallion now. Your Pony is gone.", "Pony isn't for sale any more.", "Deleted: Pony."
- **The question** is "Delete Pony?", its kind under it (before: "Delete this mount?" over the name).

### One mount (Maintenance task 81)

As approved by Jim on 2026-12-22. "The Mount", "Price", "Each New Day", "In a Fight", "What It Says", and a line for each module (before: "The mount", "Costs", "Each new day", "The buff in fights", "The buff's effects"). The drawing has no help under the boxes and no texts of the day in what a
line holds; the task's brief has the first, and "3 of 3 written" is the task's own.

- **"The Mount"**: "Name", "What the stables say" (three lines), "Kind", "Sold in" (before: "Mount Name:", "Mount Description:", "Mount Category:", "Mount Availability:").
- **"Price"**: "Dragon kills", "Gems", "Gold", "Gold a level to feed". Under "Gems" stands what a delete does with the price.
- **"Each New Day"**: "Forest fights", "When the day begins", "When it was tired and rests", "When it wasn't tired and rests" (before: "Delta Forest Fights:", "New Day:", "Full Recharge:", "Partial Recharge:").
- **"In a Fight"**: the buff's name, its rounds and its numbers, each named for what it does: "The player's attack", "Extra blows a round", "Hit points for damage done", "Damage turned back" (before: "Player Atk mod:", "Minion Count:", "Lifetap:", "Damage shield:"). "The player can't be hurt" is Yes
  or No, as "Player is invulnerable:" was.
- **"What It Says"**: "Each round", "When it wears off", "When it does something", "When there is nothing to do", "When it comes to nothing", and over them what the words in braces stand for. Before: "Each round:", "Wear off:", "Effect:", "Effect No Damage:", "Effect Fail:".
- **The text "On Dynamic Buffs" is gone**: a box takes a number. A stored formula of the game's own two stands in its box and stays until it's changed; its line says "hits (by a formula) times as hard".

### Companions and one companion (Maintenance task 81)

As Mounts and one mount (`companions.php`, `lib/companion_pages.php`).

- **A row**: "3 gems and 1,000 gold." and "For hire" or "Not for hire". **"More"**: "Take It Along" (before: "Take"), "Stop Hiring It Out" or "Hire It Out", "Delete" once it's off.
- **The page**: "The Companion", "Price", "Strength" ("20 hit points and 20 a level, 5 attack and 2 a level, 1 defense and 2 a level"), "What It Does", "Rules" ("Can die, can be healed, goes to the Shades, doesn't fight players, doesn't fight masters") and "What It Says".
- **"Strength"** is six boxes with a name each (before: three rows of two boxes, "Maxhitpoints / Bonus per level:"). A new one starts with 10 hit points and 10 a level, 1 attack and 1 defense (before: empty).
- **"Fights or defends"** is one choice: "Neither", "Fights", "Defends", and "Both" where that's stored (before: two boxes to tick, one of which the script took off again). "Heals" and "Casts" are choices of up to 30 hit points (before: "Healer level:" and "Magician?:", 0 to 30).
- **"Rules"** are five choices of "No" and "Yes" (before: boxes to tick).

### Drinks (Maintenance task 81)

As Mounts, in one group (`runmodule.php?module=drinks&act=editor`, `lib/drink_pages.php`). The page and its entry in the menu are "Drinks" (before: "Drink Editor").

- **A row**: "10 gold a level, 33 of 100 drunk. Hard drink." and "On tap" or "Off" (before: the ID, the name, "Drunkenness" and "Hard alcohol"; the price wasn't there). **"More"**: "Stop Serving It" or "Serve It" ("Deactivate", "Activate"), and "Delete", on tap or off.

### One drink (Maintenance task 81)

As approved by Jim on 2026-12-22: "The Drink", "Hit Points" ("2 times in 3, heals 10%"), "Forest Fights" ("1 time in 3, 1 more"), "In a Fight" ("Buzz: hits 1.25 times as hard, for 10 rounds"; the drawing's "hits harder" says less), "What It Says", and a line for each module.

- **The 26 lines of notes are gone** from under the form: what of them is true stands under the box it's about.
- **"How drunk it makes you"** is a choice of 0 to 100, "33 of 100"; "Hard drink" says how many a player gets a day, as the module's setting has it; the chances are choices of "None" to 10.
- **The modules' lines**, "Multiple Cities" ("Is this drink served in the capital?") and "Race - Dwarf" ("Is this drink served in the dwarven inn?"), are there again (before: two links that answered "No supported drink object preferences. Nothing was changed.").

### Titles (Maintenance task 82)

As approved by Jim on 2026-12-22 (`titleedit.php`, `lib/title_pages.php`). An editor's page as the ones above. A row each, by dragon kills: "Farmboy, Farmgirl", or one word where both are the same, and under it "No dragon kills", "1 dragon
kill" or "2 dragon kills" (before: a table of four columns). "More" has "Delete".

- **Under the list** the two sentences of help, in one quiet line (before: two paragraphs in color, under the form too).
- **No title for no dragon kills** is said at the top, in the line that warns: "There is no title for no dragon kills. Until there is one, a new player is called Farmboy, a woman too. "Give" calls everybody with no dragon kills God or Goddess." (before: nothing).
- **"Put Them Right"** is a part under the list with one row, "Give every player their title again", and its button "Give" (before: a link under "This page", "Give players the titles of their dragon kills"). It leads to the asking card,
  "Give Every Player the Title of Their Dragon Kills?", with its words whole and "Cancel" (before: a heading and a form with no card).
- **What it did**: "3 Titles Changed" and a row for each player, "Squire Bob" over "Was Farmboy Bob. Now Squire, for a man with 2 dragon kills."; "Left as They Were" and a row for each whose name would be too long; "No Title Changed" and "Everybody's
  title fits their dragon kills." A run that stopped has the line that warns, "It stopped before the end.", with how many players were looked at, and a button, "Give Them Again" (before: a line of text for each player, 395px wide at 390).
- **"Delete Farmboy, Farmgirl?"** (before: "Delete this title?"). The only one for its number says what players with that many get from then on: the nearest one below by name, God or Goddess, or, for no dragon kills, what the line that warns says.
- **Its first screen** at 390 x 844 has nine rows, from 252px (before: 514px).

### One title (Maintenance task 82)

By Titles' approval of 2026-12-22; it looks as one master does. "Dragon kills", a number from 0; "For a man"; "For a woman"; each with its help (before: "Dragon Kills", "Male Title", "Female Title" in `showform()`'s table under a tab, with no help).
Titled by its words, or "A New Title". A box that needs words says so: "Give it words. Spaces and color codes alone are none." A number below 0, or none: "Use a whole number, 0 or more, with no commas." (before: a title without words and one for -5
kills were saved).

### Taunts (Maintenance task 82)

As approved by Jim on 2026-12-22 (`taunt.php`, `lib/taunt_pages.php`).

- **On top** the quiet line "What a monster says over a dead player. It goes in the news.", then the find, "Find in the words" and "Find", on one line on a phone too (before: neither).
- **A row** is the words themselves, with their codes and without their colors, in the regular weight and `--text` at every width, and "By Bluspring" under them, without that when nobody is named (before: the words in their colors, in a table).
  By their number. "More" has "Delete".
- **A find** looks in the words as they stand in the rows, and says "3 taunts have "sure" in them.", with "Clear". A `%` and a `_` stand for themselves.
- **"Words That Stand for Others"** is the line that opens under the list, as on a master's page.

### One taunt (Maintenance task 82)

By Taunts' approval of 2026-12-22; it looks as one weapon does. "The words", three lines tall, with its help (before: a box of one line, "Taunt:"); under it "How It Reads", the taunt in its colors against the made-up monster on a `--raised` box
(`.rz-tried`; before: "Preview:" over the box); and the codes on their line. Titled "One Taunt" or "A New Taunt". A stored one with a stray `%` has the line that warns in place of how it reads. "Delete This Taunt?" has its words under it.

### Rude Words (Maintenance task 82)

As approved by Jim on 2026-12-22 (`badword.php`, `lib/word_pages.php`). "Nasty words" before, on the page and in the menu; the address is the same.

- **On top** one quiet line, "The filter is on, for talk, bios, player mail and new names.", with "Settings" for staff who may open it; or the line that warns, "The filter is off, and nothing is masked." and how it's turned on (before: "These words are filtered
  only while Filter bad words is Yes in Settings (Talk and Player Mail).", whether it was or not).
- **Words the filter can't use** are named under it: the line that warns, "The filter can't use 2 of its words.", and a row for each with what is wrong with it and "Remove" (`.rz-sunread`; before: nothing, and no line of talk could be said). One with `\K` in it is
  such a word since maintenance task 89.
- **"Try some words"** and "Try", on one line on a phone too. The answer is on a `--raised` box under it (`.rz-tried`): "Passes. Nothing in it is filtered.", or "Masked. A player reads: ...", and a line for each word that was caught, by which word of the
  list, and for each that an allowed word saved (before: "Test", which printed the pattern).
- **"Filtered" and "Always Allowed"**, each with how many it holds at its heading's end, "181 words" or "None", one box, "A word", and "Add" and "Remove" beside it, under it on a phone (before: "Nasty words" and "Good words", a box for each of the two presses). A word stored twice counts once.
  The help is under the box, 72ch wide at most: what a `*` does, and which other marks mean something.
- **A press** ends in the done note, "Added: ..." or "Removed: ..."; what can't be done stands under its box in `--damage`, on a 3px `--damage` edge, with what was typed, and the refusal box at the top leads to it.
- **"See All 181"** is a line that opens, "Hidden, so nobody reads them by accident", with "Find a word in both lists" and "Find" in the first of the two, and the words by their first letter (`.rz-swordlist`; before: two boxes that opened, a find over them, and `strtoupper()` letters with two empty lines before each).
  With a find both lines are open and each has the words that hold it.
- **Its first screen** at 390 x 844 has "Try some words" and the box of "Filtered". No word of a list is in sight on it (before: the page was 400px wide there).

### A message (Maintenance task 82b)

As approved by Jim on 2026-12-22 (`motd.php?op=add`, `lib/motd_pages.php`), drawn in the staff's frame. It stays a paper, in the player's frame, with the staff's styles, since it opens from any page, a fight too ("Papers", above); "Messages" is its way out
(before: "Back to the Message of the day" under the form). An editor's page as the ones above.

- **"Write a Message"**, with two tabs at the top, "Message" and "Poll" (`.rz-pickrow`: outlined buttons of 44px, the one that is open outlined in `--accent` with its words so and `aria-current`; before: "Add a message", with no way to the other).
- **"Title"** and **"What it says"**, six lines tall, with "Message of the Day carries a mark for every player until they read it." (before: "Subject:" and "Body:" over boxes of 50 and 37 letters).
- **"Post It"**, gold, and **"See It First"** beside it, half of the bar each on a phone (before: "Submit" and "Preview"). What it would look like stands above the form as the list shows it, on `--raised` (`.rz-motd-seen`).
- **"Change a Message"** has no tabs, who wrote it and when in `--muted` on top (before: "Originally by ..."), and two ticks (`.rz-stick`): "Put my name on it" and "Put today's date on it", with "Every player gets the mark again." after it in `--muted`, or, for a
  message that is not the last one written, "It goes to the top of the list. Nobody gets the mark again." (before: "Change Author", "Change Date (force popup again)"). The gold button says "Save".
- **What is refused** stands beside its box, and at the top a line leads to each: "Give it words. Spaces and color codes alone are none.", "Too long. It holds 200 letters, and this has 201." (before: the form again, without a word).
- **After it** the list has one line, "Posted: ...", "Saved: ...", "Deleted: ..." or "Nothing was changed." (before: nothing). "Delete This Message?" has its title on the asking card.
- The list's own buttons, "Add a message", "Add a poll", "Edit" and "Del", are as they were.

### A poll (Maintenance task 82b)

As approved by Jim on 2026-12-22 (`motd.php?op=addpoll`, `lib/motd_pages.php`), a paper as a message is. "Write a Poll", the two tabs, "The question" (before: "Subject:"), "More about it", three lines tall, "You can leave this empty." (before: "Body:", which had to be filled).

- **"The answers"** is one group with its name, "Two or more. Empty ones don't show." and a box for each, its number before it in `--muted` (`.rz-sanswers`; before: five boxes named "Option"), 640px at most with it.
- **"More Answers"** under them gives five more, with no script, everything typed kept, and the page stands at the first new one; at a hundred it is gone (before: "Add Poll Item", a script's, up to the hundredth box).
- **"A poll can't be changed once it's up"** stands beside "Post It", in `--muted` (before: a paragraph in yellow over the form).
- "Give it two answers with words. Spaces and color codes alone are none." under the group, each box of it in `--damage` (before: a poll without an answer was posted).
- "Delete This Poll?" says that its votes go with it.

### Bounties (Maintenance task 82b)

As approved by Jim on 2026-12-22 (`runmodule.php?module=dag&manage=true`, `modules/dag/bounty_pages.php`). "Dag's Bounty Lists" before, on the page and in the menu; the addresses are the same.

- **The find**: "Target, who set it or who won it", "Show" (Open, Closed or All) and "Find", as Accounts has it (before: "Setter", "Winner" and "Target", an order and a direction with "Search", and chips for the list, its order and its direction). What it found is said under it: "2 open bounties fit "Rowan".", with "Clear".
- **A row**: the target's portrait, their name, and "3,000 gold. Set by Yeoman Rowan, today." with "Close"; newest first, 25 a page. A closed one has "Won by Knight Brannock, 3 days ago." or "Nobody won it. It was closed yesterday." and no button. One that a player set says "It counts from
  4:12 pm today." until it does. "a deleted player", with the empty frame for a portrait, and "the Green Dragon" (before: a table of up to nine columns, and "`Deleted Character`" in it).
- **"3,900 gold on them in all"** is a second line of an open one whose target has more than one open (before: a table of its own as the page opened, "The Bounty List", with where each target was and whether they were alive, which their account's page has).
- **"Set One Yourself"**: "On whom", "How much gold" and "Set It" (before: "Target:", "Amount to Place:" and "Finalize Contract"). With a name that fits several, "Whom Do You Mean?" has a row for each, with their portrait, level and login, and "Set It" on it (before: a choice of all their names).
- **"Tidy Up"** has one row, "Clear the closed ones", which says how many can go and from how many days on, with "Clear" only where there is one (before: "Clean up", with how many there were).
- **The questions**, "Close the Bounty on Knight Brannock?" and "Clear the Closed Bounties?" with its count, on the asking card; after them "Closed: 3,000 gold on Knight Brannock." and "Cleared: 2 closed bounties." (before: "Close this bounty?", "Delete the old closed bounties?", and a page that only said it was done).
- **Its first row** at 390 x 844 is at 420px (before: 991px as the page opened, 1,084px on a list).

### Texts to Translate (Maintenance task 82b)

As approved by Jim on 2026-12-22 (`untranslated.php`, `lib/translation_pages.php`). "Untranslated texts" before, on the page and in the menu; the address is the same.

- **On top** one line: "340 texts wait in Français." with "Start", which opens the first of them; or, with nothing, "Nothing waits. The game runs in English, the language it's written in." or "Nothing waits in Français.", and how many wait in other languages (before: a panel for it, or one text at random with its form).
- **"Translate Where You See It"**: a row, "Put a T beside every text", "It opens that text here. It stays until you turn it off or log out.", with "Turn On" or "Turn Off" and "On" in `--good` while it is. The same row is on a translator's Staff Home, under "Translation", with a row for this page over it.
- **"Collect What Has No Translation"** (maintenance task 91; before: nothing in the game turned it on): a row like the one over it, "Collect the texts players meet", "A text that has no translation waits here once a page has shown it. Pages are slower while this is on.", with "On" and "Turn On" or "Turn Off". It is for the whole game, so the button is for
  staff who may change Settings; any other translator has the row and its state without it, and the line goes on: "Somebody who can change Settings turns it on."
- **"Translate a List"**: "Part of the game", each with how many wait ("village, 3 wait"), and "Show". Under it the part's texts, 25 a page, the whole row the way in: those that wait, then "Translated Already" with how many, each with its translation and who made it (before: a table of the texts that waited,
  and those that were translated only at an address no page led to).
- **Its first screen** at 390 x 844 has all three parts (four since maintenance task 91, whose last, "Translate a List", begins on it).

### The T's that stand beside no text (Maintenance task 91)

On every page of a translator who has turned the T's on, a paper and the staff's frame among them (`resurrection_translator_line()`, `lib/pageparts.php`; before: loose T's in rows wherever the page stood when it translated a text, two rows of them over the first line of Preferences).

- **One line** at the end of the page's content, 28px under it: the game's own line that opens (`.rz-folds.rz-loose`, `details.rz-fold`), closed, "Texts in This Page's Buttons and Labels" with how many at its end, 16px in `--muted`, before the caret. No script.
- **Open**, a row for each text, two columns and one on a phone (600px and below): its T, 44px wide and tall at every width, and the text's first words, 15px, as the page shows them, without their colors, 120 letters at most. Each text once; the same words in two parts of the game are two texts.
- **It is made last**, so that what the frame translates (the header, the character panel, the footer) is in it, its own name too. No line where there is nothing for it, and nothing of it while the T's are off.
- **A T beside its text** stays there: before a line of the story, a link of the menu, and the page's title, whose T is the first thing under it. Over "Staff Home" in the staff's menu stands its own alone: those of "Menu" and "Staff", a button's and a label's, are in the line.
- **A refusal's page** has the T's of what its sentence was made of ("Your comment was not posted: you can post %s comments in %s. ...", "%s seconds"), and none for the finished sentence.

### One Text (Maintenance task 82b)

As approved by Jim on 2026-12-22 (`untranslated.php?op=text`, and `translatortool.php`, which the T beside a text opens; `lib/translation_pages.php`).

- **"Part of the game"** and **"In English"** are shown, not boxes; the text as it is stored, its codes and line breaks too, and one of more than 320px scrolls in its own place (`.rz-stext-words`), by the keys too (before: boxes that could not be typed in).
- **"Your translation"**, six lines tall, with "Keep marks such as `@ and %s where they belong."
- **"Save"**, gold, and **"Save and Do the Next"** in the bar; "Skip This One" under it, and "Delete", outlined in the damage color, where there is a translation (before: "Save Translation", "Skip Translation"; emptying the box deleted without a word).
- **What is refused** stands beside the box, with everything typed kept: "Write a translation first."; "Write a translation. "Delete" takes the one there is away."; "The text has 1 mark such as %s, and this asks for 2. Write %% for a % of its own."
- **From the list** it is in the staff's frame, with "The List" as its way out. **By the T** it is a paper over the page that was left, "Back to the Game" its way out, with "Save" and, where there is one, "Delete" alone (before: "Translator Tool", a window with "Save & Close" and "Save No Close").
- "Delete This Translation?" has the text's first words, and says that the game shows the English text again.

### Staff screens: Game and Records (Maintenance task 17)

The Game and Records pages (`MAINT17-20261203.md`), each in the staff shell, titled as its entry, each list an admin
table (below, "Admin tables"). Every address, op, field name, token and flag check is as before; the old links (`cat=`,
`start=`, `op=stats`, `op=referers`, `op=graph`, `op=rebuild`) still work.

- **Modules** (`modules.php`), until maintenance task 78b ("Modules", below). A filter, "Show": All installed (N modules) first and the default, then each category
  with its count ("Forest (1 module)": one module in the singular), then Not installed (`show=uninstalled`). All
  installed is one list of every installed module, active and inactive, grouped by category (Module, Category, Status,
  Author, Installed, Actions; the headings sort). A category's list adds a Select column and, under the list, "With the
  checked modules:" and its four buttons (Deactivate and Uninstall ask first: since maintenance task 18 on a question
  page, as a row's do, below). A row's actions are named: Deactivate or
  Activate, Reinstall, Uninstall, Settings (or the `--muted` note "No settings"). Deactivate and Uninstall open a
  question page (`section.rz-module-confirm`, the settings confirmation's `--accent` box): its heading asks ("Uninstall
  this module?"), the module's name and file, what happens in plain lines (Uninstall: "Uninstalling deletes, for good:"
  and a list with counts, then what the module's own uninstall step does, then that it cannot be undone and that
  Deactivate keeps everything), then the button that does it ("Uninstall Dag Durnick Bounties") and Cancel, side by
  side, 44px on a phone.
- **A module's settings** (`configuration.php?op=modulesettings`), until maintenance task 78b ("One module's settings", below). A `--muted` line names the module ("Settings of the
  module Dag Durnick Bounties.") and, for staff who manage modules, a Back to Modules button opens its category.
- **Game Log**, **Numbers** and **Referring Sites**: rows, lines and bars since maintenance task 74, below ("The records").
- **Untranslated texts** (`untranslated.php`) and **the T links switch** (`lib/translator_switch.php`), until maintenance task 82b ("Texts to Translate", below).
  The switch was first, a panel with the state in words ("T links are off." / "T links are on.") and one button, "Turn T links on" or "Turn T links off"; then one text at random with its translation
  under it, or a namespace's texts in a table (Text, Actions: Translate); with nothing waiting a panel said so. Since maintenance task 20 the language is named as players choose it in Preferences
  ("English", "Français"), and "English (the game's default)" for an account that never chose one, as it still is.
- **Text.** The drink editor said "Drunkenness" until maintenance task 81 ("33 of 100 drunk" and "How drunk it makes you" since); the Message of the day's add forms ended with "Back to the Message of
  the day" (`p.rz-admin-back`) until task 82b; the title editor's reset was "Give players the titles of their dragon kills", which asked
  first on a page of its own, until maintenance task 82 ("Titles", below).
- **Game Settings follow-ups** (until maintenance task 78; "One group of settings", below). A setting marked Not saved had the Unsaved row's layout (`.rz-set-marked`: the inset
  bar, `--damage`, and the 12px indent), so a setting refused only because of its pair lines up with the edited one.
  On a phone the setup checklist's links and the links in a locked setting's help are 44px tall, as they still are.

### Staff screens: the records (Maintenance task 74)

As approved by Jim on 2026-12-22 (`MAINT74-20261228.md`), made of the parts above. Until then each was an admin table (task 17).

- **Game Log** (`gamelog.php`, `lib/gamelog_view.php`). The find: "Find in the log", "About", a choice of "Everything" and every category, each
  with its number under the find and the dates, and "Find" (before: a row of chips, and a form with "Show entries"). "Between Two Dates" is a
  line that opens, and stands open while a date is set. "Clear" when anything is; it takes the category away too (before: "Clear the find
  and dates"). It opens from anywhere, as Texts to Translate does, but with a fight or an event open both answer with the page that was left
  (since maintenance task 89). One line says how many match and which are shown; then the entries under their days, 50 a page, and the pager, whose ends
  are "Newer" and "Older" (before: "Previous" and "Next"; every other staff pager keeps those).
- **Numbers** (`stats.php`; before: "Stats", three views behind a filter). Four tiles, "Accounts", "Pages shown", "To make a page" and "Size
  of a page", with "None yet" while no page has been shown, and one line with the total time and size. "Last Here, by Day": a bar for each of
  the last 7 days, "Today" and the days' names, a day nobody came among them, and "Each account counts once, on the day it was last here."
  "Every Day", at the heading's end, leads to the whole list (`op=graph`) with the running total: every day of the last 3 years, "Before that"
  in one line under them, and how many accounts have no last-here date (since maintenance task 89; before: every day since the oldest date). "Who Brings Players": a row for each
  player who brought others, how many, and who they are, "Earned the reward:" and "Not yet:" apart in words (before: by color).
- **Referring Sites** (`referers.php`). "Order", a choice of the six orders, with "Show" (before: chips). A row for each site: its name,
  how many addresses, when the last visit was, its visits, and "See", which leads to the site's own page (`site=`): its addresses, up to 25
  in that order, each with where it led, when the last visit was and from which network address, and its visits; those not seen for a week
  counted, not listed; "Referring Sites" is the way out (before: every address of every site in one table). "Put Them Right" has one row,
  "Sort the Addresses Again" with "Sort", which asks on the asking card (before: "Rebuild Sites" under This page, on the `--accent` box).

### Settings (Maintenance task 78)

As approved by Jim on 2026-12-22 (`configuration.php`, `lib/settings_pages.php`, `lib/game_settings.php`; `MAINT78-20261228.md`). Before: one page with every setting of the core on
it, 127 of them, under a lead line, the links to Account mail and Web maintenance, the setup checklist beside the updates, a find box that needed the script, and a list of the
groups; "This page" held the other settings pages.

- **The find** comes first: "Find a setting, such as mail or day" and "Find". The server finds, so it works with no script. A setting is found when every
  word sought is in its label, its help or its key, whatever the capitals. A row each: the label, what it is set to, its group and its key; the row leads to the setting.
  "Nothing has those words." when none has them, and "Show Every Group" beside the button. What is sought is in the address, so that it can be gone back to; a
  setting's value never is.
- **The ten groups**, a row each (`ul.rz-topics`, as the help's topics are): "Server and Mail", "Sign-In and Security", "Sign-Ups and Accounts", "Talk and Player Mail", "Home Page and Names", "Game
  Day", "Gameplay", "Economy", "Housekeeping", "Languages" (before: "Server and mail", "Sign-in and security", "Sign-ups and accounts", "Chat and player mail", "Home page and
  names", "Game day", "Gameplay", "Economy", "Housekeeping (deletes data)", "Languages and translation (advanced)"). Under the name "2 things need you" in `--damage`, when the checklist
  finds that many wrong with settings of the group, or one fact in `--muted`: "4 new days a day", "Bank interest 1% to 10%", "All good".
- **Three lines that open** under them: "Setup Checklist", a row for each check with "Passing" or "Needs attention", why, and the link that puts it right; "Updates"; and "The Modules'
  Settings", a row for each module that has any, under its kind, with "Turned off" for one that is. The first stands open while something needs attention, the second
  while a newer release is out, the last check failed or the check is off. What each says about the state is beside its name.
- **There is no "This page".** Web Maintenance and Account Mail are in the staff's menu, and in the checklist.
- **A module that is turned off** leads staff who don't manage modules nowhere (maintenance task 78b; before: to a refusal).
- **Its first screen** at 390 x 844 has the find and five groups.

### One group of settings (Maintenance task 78)

As approved by Jim on 2026-12-22 (`configuration.php?group=day`). The group's name is the title, "Settings" the way out. Before: a group was a `details` on the one page, with a "Save" at its
end, a line about the group, each setting's key under its help, "Asks first" beside a label and a floating bar with "Discard" and "Save".

- **A setting** is a form in lines' field: its label, its help, and its control beside them, under them on a phone. A setting that asks first says so at the end of its
  help, "Asks you first, and shows what changes." The key is not on the page; the find shows it.
- **Two labels are new**: "New days in a real day" (before: "Game days per real day") and "Start each day later by", a choice of times (before: "Move the start of each game day by this many
  seconds"). Every other label and every other help are the words they were.
- **Every number is a plain box** with the phone's number keys, so that whatever is typed comes back with the form; the range is in the help and is checked
  by the save (before: the browser's number field, which can refuse to send the form).
- **In Gameplay** each of the ten headings is a line that opens, with how many settings it has. Everywhere else the headings stand open. The one that holds a setting that was asked for, that
  was refused or that is not valid stands open.
- **Game Day** has its two settings first and, under "Right Now", the five times the game says.
- **`set=`** in the address puts the page at a setting, its line open and its box in focus.
- **Beside a label**: "Needs attention", with the checklist's reason under the help; "Locked", with why and where it can be changed; "Outside the range", "Too long", "Not a valid
  choice" or "Not a valid value" for a stored value the setting can't take, which is shown as it is and kept until another is saved.
- **"Save"** on the long form's bar, with how many changes are not saved. With no script it is the button alone. "Discard" is gone: the browser's own reload does it.
- **Refused** (400), the form again with everything that was typed, everything that is wrong at once, each beside its box, and one line at the top that links to each (before: the first
  thing that was wrong, in one line, and nothing beside the others). **Saved**, the group again by a 303 with "Saved: New days in a real day." or "Saved: New days in a real day and 2 more.";
  "Nothing was changed." when nothing was. Where one of the saved settings had changed since the page was opened, by another's save
  or by play, the later save still wins, and after the line comes what it replaced (maintenance task 94): "Saved: Forest fights per
  day. It had changed to 12 since you opened this page."; among several saved, that one by name ("Cost to pet had changed to 9 ...");
  for more than one, their names alone ("Cost to pet and Chance had changed since you opened this page.").
- **Its first screen** at 390 x 844 has Game Day's two settings, their help and the save.

### The question before a save (Maintenance task 78)

As approved by Jim on 2026-12-22 (`configuration.php?op=confirm`). Before: "Confirm these changes" with a list, "Confirm and save" and "Cancel", on the settings' own box.

- The asking card: "Save This Change?" or "Save These Changes?"; each change that asks first in bold, "New days in a real day, from 4 to 2", with what it will do and its counts, in the words they had; the
  save's other changes in a line each; "Nothing is saved yet."; "Save It" in gold and "Go Back".
- "Go Back" is the group's form again with what was typed still in it and one line that says so.
- Its title is "Settings" and its way out the group.

### Modules (Maintenance task 78b)

As approved by Jim on 2026-12-22 (`modules.php`, `lib/module_pages.php`, `lib/module_manager.php`). Before: a filter of chips over an admin table whose headings sorted, a box for each
module of a category with four buttons under the table, the module manager's own question on the `--accent` box, and an answer that was a page of what the press printed ("Performing
activate on goldmine", "Deleting module hooks").

- **"Show"**, one choice: "All 29, by kind", "All, by name", "Turned off first", "Newest first"; under "One Kind" each kind with how many it has ("Forest Specials (8)"); and "Not installed (0)". It
  posts, and the answer is the list's address, the one the chips and the headings had (`cat=`, `show=`, `sortby=`, `order=`, `sorting=`). An address with another order that a heading had still gives it, and
  the choice names it ("All, by author"); no link leads there.
- **A row**: the name and the version in bold ("Gold Mine 1.0"), who made it and "On" in `--health` or "Off" in `--damage` (before: "Active" and "Inactive"), and what it says of itself where it does, as text: a color code and a `<br>` leave
  no mark. By kind the rows stand under their kinds' headings.
- **A module with settings** is the way in to them, with "Settings" beside it to staff who may change settings (before: "Settings" among a row's actions, and the `--muted` note "No settings"). For
  every other the row leads nowhere.
- **"More"**: "Turn Off" or "Turn On", "Reinstall" and "Uninstall", in `--damage` (before: "Deactivate", "Activate", "Reinstall", "Uninstall" in a column), and one quiet line: "goldmine.php. Installed 3 days ago by
  Admin." (before: columns). A module that isn't one of the game's own has "Turn Off" alone, and says "Not one of the game's own modules: it can only be turned off."
- **Not Installed**: a row each with who made it, "Needs ..." for each module it needs with whether it's on, off or not there, and "Install". A file that can't be installed says why in its row
  (before: "Not a bundled module: it cannot be installed" in a cell). "Every module is installed." when there is none.
- **"Several at Once"**, a line that opens at the foot of one kind's list and of Not Installed: a box for each module and "Turn On", "Turn Off", "Reinstall" and "Uninstall", or "Install".
- **"Turn Off" and "Uninstall" ask** on the asking card: "Turn Off Gold Mine?", "Uninstall Gold Mine?", "Uninstall These 3 Modules?" (before: "Deactivate this module?", "Uninstall these modules?"), with the lines
  and the counts they had. For several each module is named, and an uninstall says of each what it deletes. The way back is the list as it was.
- **What a press answers**: the list as it was, by a 303, with one line by the module's name: "Gold Mine is on.", "3 modules are on." What it needs and isn't there is in that line. What a module prints
  is not shown. An uninstall that stopped halfway is the small page, 500, with what was kept and how the module is now.
- **Its first screen** at 390 x 844 has "Show" and the first rows.

### One module's settings (Maintenance task 78b)

As approved by Jim on 2026-12-22 (`configuration.php?op=modulesettings&module=...`, `lib/module_settings_page.php`), made of the parts of "One group of settings". Before: titled "Settings", with "Settings of the module Gold Mine.",
"Back to Modules" and the disclosure of every module's settings over the form; several sections were tabs, "Gold Mine - Costs" each; a range was the browser's number field; a note the module wrote was left out; the first
thing that was wrong stood in one line over a form that had lost what was typed; "Settings saved." after a save.

- **Its title** is the module's name and its way out the list of Modules it was opened from, or "Settings" for staff who can't open Modules, under whose entry it stands then.
- **A setting** is a line: its label in the module's own words, "From 1 to 10." under it, or "0 or more." where the module's top is PHP's own number (before maintenance task 89b: "From 0 to 2147483647."), and its box. "Yes" or "No" and a list are a choice.
- **Several sections** are headings, each without the module's name in front of its own ("Costs"). A note stands where the module wrote it, `--muted`.
- **"Save"** stays in sight, with how many changes aren't saved.
- **Refused** (400), the form again with everything typed, everything that is wrong at once, each beside its box, and one line at the top that links to each. **Saved**, the page again by a 303: "Saved: Cost to pet.",
  "Saved: Cost to pet and 2 more.", "Nothing was changed." The later save still wins over what changed
  meanwhile, and the line says what it replaced (maintenance task 94), as on a group's page ("One group of settings").
- **A module that is turned off** says so in a line at the top, to staff who manage modules. Other staff get the small page, 403 (before: one bare line).

### Web Maintenance (Maintenance task 78b)

As approved by Jim on 2026-12-22 (`configuration.php?op=webcron`, `lib/webcron_page.php`). Before: "Web maintenance", three paragraphs, four names with their values ("Web maintenance", "Address made", "Address last used", "Last
maintenance", each a date in UTC) and "Turn on web maintenance", or "Make a new address" and "Turn off".

- **How daily maintenance stands** comes first, by the setup checklist's own rule: the line that warns when it has never run, when the last run failed or when it's late; else one quiet line, "Daily maintenance ran 2
  hours ago, by the command."
- **"Pick One"**, two numbered rows. "A schedule on your server", with the command: "Never seen" while nothing has ever run, "Working" while the last run came from it, didn't fail and isn't late, "The Last Run Failed" while the last run came from it and failed (before maintenance task 89b: "Working", or nothing once it was late), and nothing otherwise. "A web
  address": "Off" with "Turn On", or "On" with when it was made, when it was last used, "Make a New One" and "Turn Off".
- **"Make a New One" and "Turn Off" ask** on the asking card, "Make a New Address?" and "Turn Off Web Maintenance?" (before: "Make a new maintenance address?", "Turn off web maintenance?"). After "Turn Off" the page
  again by a 303: "Web maintenance is off. The address doesn't work any more."

### The maintenance address, shown once (Maintenance task 78b)

As approved by Jim on 2026-12-22: the page that answers "Turn On" and "Make a New One", and nothing else. The setup page's last screen has the same card and words since maintenance task 79 (before: its own, `.rz-webcron-once`). Before, that one stood here too, over the page's
paragraphs, names and buttons.

- **"Copy This Now"**, the asking card with an `--accent` border: that it's seen once, the address in a box as wide as the card allows, and under it "Copy It", gold, 52px, which says "Copied". Then when to ask for it.
- **"Your Scheduler Can Send a Header"**, a line that opens: the header's name, the address without the key, and the key alone with a "Copy It" of its own.
- **With no script** the boxes can be selected, and there is no button.
- **Under it** the page says how daily maintenance stands. It has no form: read again it answers 409 on the small page, and makes no other address (before: it made another one, and the address just copied was dead).

### Account Mail (Maintenance task 78b)

As approved by Jim on 2026-12-22 (`configuration.php?op=accountmail`, `lib/account_mail_admin.php`). Before: "Account mail", paragraphs on what it is and what was missing, nine names with their values, and up to three buttons in a
row.

- **How it stands** comes first: "Off. Nobody can get back in by email until these four are done.", "Off. Everything is ready.", "On." with what players can do, or, switched on with something missing again, that nothing
  is being sent.
- **Four steps**, "Done" or "To do" each: "Give the game its address" and "Give mail a real sender", what Settings has and "Settings", which leads to that setting; "Send yourself a test" with "Send", or a link to
  Preferences without an email of one's own; "Turn it on", "Opens when the first three are done.", then "Turn On", then "Turn Off".
- **The test** says what became of the last one: when it was sent, and "Open it and press Confirm.", that the mail program refused it, when and by whom it was confirmed, or that the address or the sender has changed since.
- **"How It's Doing"**: how many went out in the last day, of how many an hour, and how many were refused, with a link to the limit; how mail leaves the server; "Staff can get back in by mail" with "Stop That" or
  "Allow It". What a confirmed test proves and doesn't is a line that opens.
- **Every press** ends on the page, by a 303, with one line on what happened, or that nothing changed.

### Installing and upgrading (Maintenance task 79)

As approved by Jim on 2026-12-22, from the drawings y26 to y29 and z37 to z40 (`setup.php`; `lib/setup/page.php`, drawn by `lib/operator_page.php`). In the page's words the token file is "the setup file" and the configuration
file "the settings file"; a folder of the server's is named only when the setup file goes beside the `LOGD_DBCONNECT` file, and when something can't be written, read or deleted (before: always).

- **The frame**: one column of 860px at most in the middle, nothing beside it, no picture. Titles in title case: "Install the Game", "The Game Is Installed", "Upgrade the Game", "Upgrading", "The Upgrade Is Done", "Daily
  Maintenance" (before: "Install the game" and the like). The styles are `assets/ui/setup.css`, which only these pages and the ones of the next section link, after `resurrection.css` (before: `.rz-setup` rules in
  `resurrection.css`, on every page).
- **Four steps** at the top of every screen: "Checks", "Prove It's Yours", "Fill In", "Done", and for an upgrade "Upgrade" in the third place. A 3px bar over each: `--health` when it's done, `--accent` where the host is
  (`aria-current="step"`, the name bold), `--border` to come; a screen reader hears "(done)". Without HTTPS the host is on "Checks" (the drawing had it passed). Before: none.
- **The checks** (y26) are a row each: the name, 17px, what was found under it in `--muted`, 15px, and "Good" (`--health`), "Look at this" (`--accent`) or "Fix this" (`--damage`) at the end. Before: names and values in two
  columns with "OK", "Note", "Check" and "Fails" in capitals; `max_execution_time` and `set_time_limit()` were two and are "Time for one page", the worse of them. Over the rows "All good. Nothing is changed yet."; with a
  warning, that one can go on and what to look at; with a failure "Fix what's marked in your hosting panel, then load this page again." and no button.
- **The setup file** (y27): three numbered steps, its lines in a `--ground` box in the monospace face, 14px, that is as tall as they are, "Copy Both Lines", the box to paste the second line in, "Continue", and "If It Says No", a line
  that opens, with the rest of the help. Refused, the reason stands in the refusal box at the top (`.rz-refused`) and beside the paste box, and that line is open. Before: the reason at the top alone, over the help in full.
- **The form** (y28) is the narrow form, 640px: "Your Database" with "Made in your hosting panel, and empty" at the heading's end, "The database is shared", a line that opens, with the prefix, "You, the First Administrator", and one
  box to tick, a `--raised` card, "Turn on the usual modules" (before: two radio buttons, "The recommended modules" and "None"). With a settings file there the first part says so and asks for nothing.
- **A refused form** is as at sign-up and on the staff's pages: everything typed but the passwords, "Nothing was installed. Look at:" with a link to each box, the comma or the period inside the link, and why beside each, all at once
  (before: the first thing that was wrong, at the top). The border of a refused box is `--damage`.
- **Done** (y29): two cards, each its radio button's whole label, the picked one with an `--accent` border, "Save the Choice", "Log in as" with the login beside it, and "What It Did" in one quiet paragraph (before: a list first, then
  the choice). A setup file PHP couldn't delete is a warning at the top, a 3px `--damage` edge, that names it. After the choice: the schedule in one line, or the address as the staff's page shows it ("The maintenance address, shown once").
- **An upgrade** (z37) is one page in this order: what changes, in the dry run's own lines, "Back It Up First", "Prove It's Yours" with the setup file, then the form with "I took a backup just now" (the drawing left the setup file out).
- **Under way** (z38): how many are done of how many, a `progress` element 10px tall in `--accent` on `--track`, this part's lines, "Continue". **Done** (z39): "Back to the Game" over the lines.
- **Without HTTPS** (z40): the refusal, two steps, and "HTTPS Is Already On, in Front of This Site", a line that opens, with the file of three lines.
- **Every other refusal**: its words in the refusal box, and "Start Again".

### The game that is down (Maintenance task 79)

As approved by Jim on 2026-12-22, from the drawings z25 and z26 (`lib/game_down.php`, drawn by `lib/operator_page.php`), in the frame and the styles of the section before. Every state has the same three parts: the title, a sentence or
two for whoever comes to play, and "I Run This Game", a line that opens, with "What failed:", what to check or do, and a link to the host guide's place for it. No character, mail, Message of the day, petition or list of
players, and nothing about the next new day in the footer: no setting is read (before: the default clock's time on the pages without a database).

- **"Back Soon"** (z25; before: "Upgrade Needed"): the database is behind. The line is closed. The page looks again every 30 seconds and goes back to where the player was.
- **"The Game Is Down"** (z26; before: "The game cannot read its configuration", "Database Connection Error", "Game Unavailable", and a blank page for a server without the database): the line is open.
- **A table the game can't read** when it looks whether it can start (its settings, its modules), damaged or missing, is a state of its own there (before: a blank page, then the words of an unfinished install). **No page tells a host to empty a database without saying first what it may hold**: here and for an
  unfinished install the first thing to do is "If people have played here, don't empty the database: their characters are in it. ...", and only the unfinished install's page names emptying it, after that (before: "Empty the database, then install again").
- **"Not Installed Yet"** (before: "The game has not yet been installed"): there is no settings file, or, since maintenance task 89, the database it
  names has no table at all (before: "The Game Is Down"). The line is open, and says which of the two it is.
- **"Your Character Can't Be Opened"** (`lib/stored_record.php`; before: one bare line on a white page): a stored part of the character's record is damaged. What is true, which part in `--muted`, "Tell the Staff", gold, and "Front Page".
- **"Something Went Wrong"** (before: a blank page): an error nobody caught. What it means for what was just done, and "Back to the Game". When not even this can be drawn, its words alone, as plain text.

### Staff screens: the pattern (Maintenance task 18)

What every staff screen is built from, in one place (the survey's eighth step, the admin docs; `MAINT18-20261204.md`).
The sections above give each part in full and each page as built; this is the contract a new staff page, or a
module's admin page (`MODULE-AUTHOR-GUIDE.md`, section 3), builds to.

- **The shell** ("Staff screens", task 13). Every page only staff can open calls `superusernav()` and renders in the
  shell: the header with the Staff mark, the side navigation (Staff Home; Players, World, Game and Records; Back to the
  Game; only the entries the account's flags allow; the current one marked), This page above the content, and the
  game's own footer with the credits, the license block and the attribution line. The page's title is its entry's
  label. Below 900px the navigation is the Menu at the top, closed, opening with no script.
- **The parts** ("Staff screens: the parts", task 74; `lib/staff_parts.php`). A heading, rows, a find, log lines, tiles and bars:
  what a staff page is made of as each is redrawn. The admin table below stays for the pages that still are one.
- **Staff Home** ("Staff Home", tasks 14 and 74). What waits for staff, what the server needs and what changed lately, each part
  only for the flags that open its page. Staff Chat is its own page.
- **The admin table** ("Admin tables", task 15; `lib/admin_table.php`). Every staff list that is not yet a list of rows is a table with a caption
  (what it holds and in what order), header cells with their scope, a line over it with the count in words, cells
  named for their columns, and an empty state in words. A grouped list has one `tbody` a group.
- **Filters on the page** ("Admin tables", "Filters and pages"; tasks 15 to 17). A row of chips (`nav.rz-filter`), All
  first where there is an All, each chip at an address the page always answered, the chosen one `--accent` filled
  with `aria-current`, a count after its name where it helps. A filter replaces navigation links that chose rows; a
  long list has the pager; a search is a GET form that keeps the filter and the sort.
- **Row actions** ("Admin tables", "One Actions column, last"). One Actions column, last: named buttons and links,
  never bracketed text or a bare icon; a POST for anything that changes data, with its CSRF and one-use intent fields;
  a `--muted` note where an action is missing, saying why.
- **Asking first** (maintenance task 20, Jim's rule of 2026-12-04; the whole game's since maintenance task 21). Every
  action that cannot be undone, a staff member's or a player's, asks first on a page from the server, never in a
  browser dialog: the press shows a question and changes nothing, so it asks with JavaScript off. An action that can be
  undone does not ask. The question (`section.rz-ask` from `resurrection_staff_question()` in `lib/admin_table.php`, the asking card below; until maintenance
  task 78b the module manager had its own, `section.rz-module-confirm`, on the `--accent` box): a heading that
  asks, in title case ("Delete This Account?"; before maintenance task 89b: "Delete this
  account?" on most), the thing it acts on named in bold, what changes and what is lost in plain lines with counts where they
  are cheap, then the button that does it, named for what it does ("Delete the account"), and Cancel, a link back to
  where the staff member was, side by side, 44px on a phone. The answer posts back to the same address with the
  action's own fields, a fresh CSRF token, a fresh one-use intent for the same action and state, and `confirmed=1`; a
  used intent is refused, and nothing changes until the answer. It is used for: every Delete on the content lists
  (Creatures, Masters, Weapons, Armor, Titles, Taunts, Mounts, Companions, Drinks), a translation's since maintenance task 82b, the Message of the day's
  Del (on its own page), the Daily News' Del, an account's Delete (with `HOST-GUIDE.md`, section 7's account of what is
  deleted and kept), Grant New Day, Fix Broken Navs and Allow sign-in without confirmation, Lift (a ban), Close and Clear on Bounties (before maintenance task 82b: Dag's Close and
  Clean up), Block on a bio and on a clan's description, Web Maintenance's Make a New One and Turn Off; and, from earlier
  tasks, Modules' Turn Off and Uninstall (from a row or among several; before maintenance task 78b: "Deactivate"), sorting the referring addresses again, "Give" on Titles (on the card itself since maintenance task 82; before, the title reset had a heading and a form of its own), and
  the nine settings that ask first ("The question before a save", below). The player's own (maintenance task
  21): deleting one's character in Preferences (while `selfdelete` is on; the question says what goes and what stays, and what
  is deleted and kept, as `HOST-GUIDE.md`, section 7 has it, under a line that opens since maintenance task 73), and a clan leader's Remove From Clan (naming the member); since maintenance
  task 22, a founder's Step down (the new rank, and whether another founder can make them founder again); since
  maintenance task 68, turning down an application and leaving a clan (before: leaving asked "Are you sure you want to
  withdraw from your clan?" with No and Yes and nothing about what would happen); since maintenance task 69 (approved by
  Jim on 2026-12-22), Take Down on the Crier's Board (before: Delete asked nothing); since maintenance task 70 (approved by
  Jim on 2026-12-22), deleting a letter (before: it asked nothing), and picking several, whose page is the question. A question
  names every thing it acts on: the question for several modules lists each (`.rz-ask-list` for Turn Off; its name in bold with its own losses under it for Uninstall). An action
  that can be set back asks nothing: a petition's Close (Set opens it again), Moderation's Take Down and Take Down and Ban, which ask why all the same
  (Put It Back in the Record; Lift), a ban of any length, Let Them Write Again, a mount's or companion's
  Activate and Deactivate, a module's Turn On and Reinstall, Web Maintenance's Turn On, Account Mail's buttons; a clan's Promote and Demote. No page asks in the browser:
  maintenance task 21 removed the browser question (data-rz-confirm, in `assets/ui/behaviors.js`).
- **The asking card** (approved by Jim on 2026-12-22, maintenance task 48; before: the `--accent` box, its button
  outlined like any other). `resurrection_staff_question()`'s, for players and staff: at most 640px wide, on `--raised` with a 1px
  `--input-border` border, the question a 24px heading, what it acts on in bold, the lines, then the button that acts
  (`.rz-button-danger`: `--damage` text and outline) with Cancel beside it, both on `--panel`, 52px tall, and both as
  wide as the card on a phone. Its words, fields, tokens and addresses are as before. Settings' question is this card since maintenance task 78, and the
  module manager's since task 78b.
- **Phone cards** ("Admin tables", "On a phone"). At 600px and below each row is a card, each value under its
  column's name; actions, chips, page links and linked names are `--touch-target` tall; nothing is wider than the
  screen at 390px.
- **Text.** Plain words, the page's own names (the entry labels, the flag editor's labels), ages and sizes in units
  ("2 days 7 hours ago", "6.28 MB"), no 1.1.2 shorthand ("1d6h", "Logon Graph").

### The Daily News (Maintenance task 71)

Approved by Jim on 2026-12-22 (`news.php`; before: "LoGD News", with the whole newest message or its poll over "News for Tue,
Dec 22, 2026", lines in color between rules of green dashes, and Previous News, Next News, Preferences, About this game and the
pages in the menu).

- **The page.** "Daily News", the village beside it, for the dead "The Shades", for a visitor "Home" (before: "Login Screen" in
  the menu). The picture is the board's (before: the fallback). No menu but for the staff's links and a module's.
- **The day** (`.rz-daynav`), one row: the day before by its weekday, a quiet button (44px, 1px `--border`, 15px); the day's
  own date in words as the heading, 18px, "Tuesday, December 22", with its year when it is not this one, in a `time` element; the
  day after, up to today. A neighbor stands only where there is one: the day before while an older line is stored. The buttons'
  names say the whole date. At 360px and below the date has a row of its own over them.
- **The lines** (`ul.rz-newslist`), the newest first, 17px, 13px over and under each and a 1px `--border` line under it. A
  comment moderator has "Delete" at each line's end (`.rz-newsdelete`, `--muted`, 1px `--border`), named with the line's first
  words (before: "[ Del ]" before the line). At most 50; then the pages as the list of warriors has them: "Previous 50", "Page 2
  of 3", "Next 50" (before: "Page 1", "Page 2" in the menu, and the count in the heading). Without a line: "Nothing of note
  happened this day. All in all a boring day."
- **"From the staff:"** and the newest message's title, a link to the Message of the Day; nothing without one.
- **For the dead** "You're dead, Jane!" or "You're dead, Jim!" stands over the news in bold, in the text color.
- **The quiet links** at the foot: for the dead "The Graveyard" first and "Log Out" last, then "Preferences" and "About This
  Game".

### A line of news (Maintenance task 71)

Approved by Jim on 2026-12-22 (`lib/news_line.php`; before: 1.1.2's colors, most of the line in one of them). One function draws
a line for the Daily News and for a player's page.

- It stands in `--text`. Its sentence's color is the one that most of its own words that begin with a small letter have; what it
  colors apart from that and has a letter in it (a name, a place, a thing) is bold, in the text color too. A number is not.
- A value keeps the colors it brought along, a player's own name among them, and they end with it. A color left open ends with
  the line.
- What the winner or the loser says, after the line's end, is a paragraph of its own under it (`.rz-newssaid`): italic,
  `--muted`, 4px under the line, its own colors out.

### The Message of the Day (Maintenance task 71)

Approved by Jim on 2026-12-22 (`motd.php`, `lib/motd.php`; before: Phase 5 task 11's items, whose old values are named at each
part). A paper, titled "Message of the Day" (before: "Message of the day"; the header's "MoTD" keeps its
word, and the staff navigation says the title since maintenance task 89b), with no picture.

- **A message** is an `article.rz-motd`, a 1px `--border` line under each. Its title in Manrope (`--font-display`), 22px
  (before: `--size-heading`, 18px); who wrote it and when on a `--muted` line, 15px, "Farmboy Keeper, December 19", "today" for
  this day, with the year when it is not this one, in a `time` element with the exact time, by the server's clock as the months
  are (before: 13px, the date as the table stores it after a middle dot); the body in Inter (`--font-story`), its line breaks kept.
- **A poll** is the same item (before: with "Poll:" in `--accent` before its title). Its question is the legend of a fieldset, and with nothing more said
  about it the title is, for a screen reader alone (since maintenance task 89);
  each answer is a row, 520px at most (before: 480px), the whole of it the answer's label, at least 54px tall: the radio, 22px,
  the answer, 17px, "1 vote" or "3 votes" in `--muted` at the end, and under them a bar (`.rz-need`) as long as its share of
  all votes (before: "Friday (1 - 20%)" and a 6px bar against the most any answer had). "Vote", gold. Nothing is picked for a
  player who has not voted (before: the first answer); one who has sees theirs picked and "Change Your Vote", outlined. After a
  vote the page comes back with the done note "Your vote is in: Saturday." A visitor sees the rows without a ballot, and a poll
  that cannot be read is its title and its writer.
- **The months** (`.rz-motd-months`, a select of 48px beside "Show"): "Older messages" under the messages, every month that has
  one, the newest too, "November 2026" (before: "MoTD Archives:", "Nov, 2026 (3)" without the newest month, opened by the
  page's script when picked, and two buttons, ">" and "Submit"). A month's page has the list first, "Messages from" with it
  picked, then its messages, then "The Newest Messages", a quiet link. "No message from that month."; without any message "The
  staff haven't written a message yet." and no list.
- **The talk** last, as "A place to talk" has it, under "Commentary".
- **The staff's** "Add a message" and "Add a poll" at the top, "Edit" and "Del" at an item's end (before: under its title), are
  quiet: 1px `--border`, 15px, named for their item. Del asks first, on a page from the server since maintenance task 20.
- Opening the page clears its unread mark as 1.1.2 did (the account's `lastmotd` becomes the newest item's date).

### Asking for help (Maintenance task 71)

Approved by Jim on 2026-12-22 (`petition.php`, `lib/petition/petition_default.php`; before: "Petition for Help", two red lines
over the form, its name and address as text, "Description of the problem:", "Submit" and four sentences under it). A paper,
titled "Ask for Help"; the header's "Petition for Help" keeps its words.

- **Over the form** two lines (`ul.rz-before`): "A question about how to play? The New Player Help answers most of them." and
  "Something broken? See if the Message of the Day already says so.", each with its link.
- **The form** (`.rz-paperform.rz-petition`): "From" (`.rz-from`), the player's portrait, name and email address, or "No email
  address"; "What's wrong?", a box 176px tall, its help "Say where you were, what you pressed and what happened."; what a
  module prints; "Send to the Staff", the gold button. A visitor has "Your character's name" and "Your email address" as boxes in
  place of "From", with "Without an address the staff can't answer you."
- **Sent**: a page of its own that a reload shows again: the done note "Your petition has been sent to the server admin." and
  the sentence after it (before: the answer to the form itself).
- **Refused** for what was written: the form again, as a refused letter is, with why in one line at the top, and by how many
  letters it is too long (before: the small page with the words to copy). Past the day's five, refused by a module, or a form
  that is too old: the small page with the words to copy.
- **A reported letter** stands quoted over the box as a reported notice does (`.rz-reported`): its subject, who wrote it and
  when, its words. The way out is "Your Mail" until it is sent.
- The help's own pages have a section of their own since maintenance task 72 (before: "plain readable text").

### The help (Maintenance task 72)

Approved by Jim on 2026-12-22 (`lib/petition/petition_faq.php`, its three question files and `petition_primer.php`,
`cities_faq()`, `lib/help_view.php`; before: "Frequently Asked Questions (FAQ)" and its parts, 1.1.2's colored lines between two
rules with "Return to Contents" over and under them). Papers, with no picture. Every word is 1.1.2's but for the lines named in
`CHANGES-FROM-1.1.2.md`; the strings keep their codes and their numbers for a host's translation, and lose both when shown.

- **"New Player Help"** begins with its topics (`ul.rz-topics`; before: the story first, then "Contents:" with bullets). A topic is
  a row that is one link, 14px over and under, a 1px `--border` rule over each and under the last: the title in `--accent`, 18px
  bold, over a line in `--muted`, 15px. Multiple Cities' is the fifth. What a host's module prints stands under them. Then "Still
  stuck? Ask the staff.", then the story in paragraphs, its signature in two lines.
- **"New Player Primer"** has a quiet link to each of its parts, two in a row at every width (`.rz-parts`, 44px or more), then
  the parts under headings of 22px in title case (before: yellow lines). At its foot "Help" and "Back to the Game", or "Home".
- **The questions** ("How the Game Works", "How the Game Works, with Spoilers", "Technical Questions", "Travel and the Other
  Villages"): each is a `details.rz-fold`, its line 18px bold and 56px tall or more, with a caret in `--muted` at its end and a
  1px `--border` rule over it; the answer opens under it with no script (before: all of them one long text, numbered). The first
  of "How the Game Works" stands open.
- **The text** is a story's (`.rz-tale`): `--text`, 18px, at most 68 letters a line. The way out of each part is "Help" (before:
  "Back to the Game" beside the title).

### About (Maintenance task 72)

Approved by Jim on 2026-12-22 (`about.php`, `lib/about/`; before: "About Legend of the Green Dragon" with the fallback picture and
a menu of "About LoGD", "Game Setup Info", "Module Info", "License Info" and "Return to the news" or "Login Page"). Pages of the
game's own frame, with no picture and no menu but for a link a module adds.

- **"About Resurrection"**: four choices in a row, as the board's tabs are (`.rz-boardtabs`, the open one in `--accent`), "The Game",
  "Its Settings", "Its Modules" and "License"; two in a row at 360px and below. Then what the game is now, without a heading of its own
  (before: "About Resurrection" again), "Who Made Resurrection" and "The Original Game, in Its Authors' Words". The way out is
  "Daily News", or "Home"; on the other three pages "About".
- **The authors' text** (`.rz-about-authors`) is in `--text`: its code and its markup are 1.1.2's, colors too, and the stylesheet
  leaves them out (before: greens). The server's own words stand under a rule in the host's colors, and without any there is no
  rule (before: a rule with nothing under it).
- **"Its Modules"**: Jim's paragraph, "See Their Source", one link (before: "Core Distribution" on each row), then a heading for each
  category and a row for each module (`ul.rz-mods`, a 1px `--border` rule over each; before: 1.1.2's table of four columns): its
  name, 16px, its version in `--muted`, "Download" or "Contact Admin for Release" at the end, and the author's credit under them in
  `--muted`, 15px.
- **"Its Settings"**: headings with rows of a name and its value, the value bold at the right (`dl.rz-vals`; before: a form of tabs
  that nobody could change). It shows what the game uses, also for a setting with no stored row; what modules add as text; and
  "The Clock" last.
- **A link in running text**, here and in the help, reaches 13px over and under its line on a phone, so that it is 44px tall
  where it stands and the line does not move (before: an exemption of the tap targets' check).

### Preferences (Maintenance task 73)

Approved by Jim on 2026-12-22 (`prefs.php`, `lib/prefs_view.php`, `lib/prefs_email.php`; before: the address in a section of its
own over one long form of three tabs, "Account Preferences", "Display Preferences" and "Game Behavior Preferences", with one Save).
A page of the game's own frame, with no picture and no menu but for a link a module adds (before: the fallback picture, and a menu
of "View Bio" and the village). The way out is the village, or "The Shades" for the dead (before: "Return to the news").

- **The parts** are the help's lines that open (`details.rz-fold`, here `.rz-prefs-part`), with no script: the name, 18px bold,
  and beside it, from 200px on, what it is set to in `--muted`, 16px; the line is 60px tall or more. At `--breakpoint-phone` and
  below what it is set to stands under the name, 15px. In their order: "About You" (since maintenance task 98 a line and the link "Edit Your Page", with no box and no "Save"; before: one's own words), "Talk", "Mail", "Email Address", "Password",
  "Language", "Staff Pages" for whoever has a staff page, a part for each title of a module's preferences, with the module's
  name beside it, and "Delete Character" where the host allows it, for the living. "About You" stands open, or the part that was
  just saved or refused.
- **A part** is the narrow form (`.rz-paperform`, at most 640px) with its own gold "Save", 44px; the password's is the wide one,
  52px and as wide as the form on a phone. The labels are bold over their boxes, the help under them in `--muted`, 15px.
- **A choice** and **a box to tick** are rows (`.rz-prefs-row`), 48px tall and as wide as the form, the whole of which is the label
  (before: lists of "No" and "Yes"). A choice shows what it looks like now at the row's end, in `--muted`, 15px: "How long ago" "1h,
  42m", "The time" as the player has it written, "Nothing".
- **What was saved** is the done note at the top of the open part (before: "Settings Saved" over the page). **Why nothing was** is
  one line in the refusal's box there, which the box it is about is described by. The page opens at that line, 72px under the top,
  so that the part's name stands over it.
- **"Email Address"** has "Verify" as its gold button while there is something to verify, and the change's is outlined then
  (before: "Verify my address" gold, and "Change my address" never).
- **"Delete Character"** has one button, outlined in the damage color, which asks.
- **The question** ("Delete Yeoman Rowan?") is the asking card with words of its own: the level and the dragon kills, "Goes:" and
  "Stays:" in bold, "Delete My Character" and "Keep Playing" (before: "Delete your character?", the name, the level and the kills in
  bold, four paragraphs, "Delete Character" and "Cancel"). Under the card, 640px wide, "Exactly what goes and what stays" opens the
  four paragraphs. "Preferences" is beside the title, and there is no picture (before: the fallback picture, and no way out).
- At 360px and below the title is 21px, so that it stays one word beside its way out, as About's does.

### Admin tables

- Every admin and editor table scrolls sideways in its own box (task 9's `overflow-x: auto`); the box also holds
  anything positioned inside it (`position: relative`), so a screen-reader-only label never widens the page. No admin
  page scrolls sideways on a 390px phone.
- **A staff list is a table with a caption and header cells** (maintenance task 15, `lib/admin_table.php`; the players'
  pages: Accounts until task 75, the moderation audit until task 76, Bans and Petitions until task 77). The table (`table.rz-admin-table`) sits in a box
  (`div.rz-admin-scroll`, a 1px `--border`, `--radius-control`) that scrolls sideways if the list must be wider than the
  screen; the table takes the box's width. A cell wraps between words, and breaks a word only when it is too long for
  any column the screen can give it (`overflow-wrap: break-word`, so a login, an address or an email stays whole on a
  desktop). Its `caption` says what the list holds and in what order, bold `--text`, left. The header row is `th scope="col"`, left,
  not wrapping; a sortable column's heading is a link. A list that groups its rows has one
  `tbody` a group, headed by a `th scope="rowgroup"` across the row on `--raised`. An empty list is one row in
  `--muted` that says so in words.
- **One Actions column, last.** A row's actions are named buttons and links ("Edit", "Delete"), never bracketed text or a bare icon, in one wrapping row (`.rz-actions`): outlined controls 32px
  tall on a desktop, `--panel` fill, `--input-border` outline, `--accent` on hover. An action that cannot be undone
  asks first, on a page from the server (since maintenance task 20; "Staff screens: the pattern", "Asking first"):
  Dag's Close, the three actions on an account's page, and every Delete. Where a row has no button for an action, a `--muted` note in `--size-small` says why, in words, where the
  button would be (`span.rz-action-note`: a mount or companion in use, "Deactivate first to delete"); a note about a
  value sits under it in its cell the same way (`span.rz-cell-note`).
- **A line over the list** (`.rz-admin-summary`, `--muted`) gives the count in words and which rows are shown.
- **Filters and pages.** A list's filter is a row of chips (`nav.rz-filter` labelled for screen readers, a `--muted`
  label, then `a.rz-filter-chip`: 32px tall, fully rounded, `--input-border`; the chosen one `--accent` filled with
  `--ground` text and `aria-current`), All first and the default; each chip is an address the list always answered
  (Bans' `duration=`, until maintenance task 77 made it one choice). A filter takes the place of a row of navigation links that chose rows (maintenance task 16, until task
  80: the creature levels, the weapon and armor editors' dragon kills; task 17: Modules' categories; the Game Log's and Numbers' until task
  74), each chip at that link's address; where the list has
  no All, its first value is the default and chosen. A chip may name how many rows it holds after its value ("5 (26)").
  A search over the list has its label beside or above the box, never over it (`resurrection_staff_find()`; `form.rz-admin-search` until maintenance task 82, whose last user was Nasty words). A long list comes in pages (`nav.rz-pager.rz-admin-pager`): Previous, the page numbers around
  this one (the first and last with a gap between), Next; the current page outlined in `--accent` with
  `aria-current="page"`, an end with no page the same label marked unavailable. A staff pager's links are 44 px each
  way, at every width (`rz-tap`; maintenance task 42). Every chip and page link is offered
  to the navigation check, and each keeps the search and the sort.
- **A record's fields** are a definition list, one of the staff's parts since maintenance task 77 ("Names and their values", above).
- **On a phone (600px and below) each row becomes a card.** The box stops scrolling; the header row is kept for screen
  readers only; each row is a `--border` card with `--radius-control`, each cell a line with its column's name above
  the value (`td[data-label]::before`, `--muted`, `--size-small`), so every value is labelled. The actions, the filter
  chips, the page links and the linked names in a cell are `--touch-target` (44px) tall. Nothing is wider than the
  screen at 390px (checked in a browser, `MAINT15-20261203.md`).
- `showform()` forms (those of a host's own modules; a creature's, a weapon's and a piece of armor's until maintenance task 80, a drink's until task 81, a title's until task 82) use task 9's tabs; an account's page has lines that open in their place
  since maintenance task 75. The module settings editor drawn
  by `lib/typed_editor.php` (`configuration.php?op=modulesettings`) uses the same tabs, one panel a section, each panel
  headed by its section's name, each setting's label above its control; its tab list carries `data-rz-tabs-noindex`, so
  the script adds no `showFormTabIndex` field (that form takes only the settings it declares). Save stays secondary.
- Settings (`configuration.php`) was one form of ten groups, with a find box and a save bar that needed the script, from maintenance task 11 to
  task 78; "Settings" and the two sections after it, above, are what it is now.
- Every admin and editor control has a label: visible where the page prints label text, for screen readers only where
  it prints none (a row's checkbox, the second box of a pair). The helpers in `lib/output.php`
  (`resurrection_control_id()`, `resurrection_label_open()`, `resurrection_label_close()`, `resurrection_label_for()`)
  print their label or id on every page (until task 15 they printed nothing in a 1.1.2 skin).
- The moderation page (`moderate.php`) used the commentary list (task 10) with each comment's checkbox labelled ("Select this comment") and
  at the row's end (task 36); since maintenance task 76 its rows are in "Moderation", above, and a box is named with whose line it ticks and
  what they said.

### Petition badges

In the header's staff row (`{petitiondisplay}`), the Accounts and Petitions links (Accounts was the User Editor until
maintenance task 13), then one compact badge a petition status, in the order the petition list groups them: Top Level,
Escalated, New, Being Worked On, Bug or Suggestion, Awaiting Points, Informational, Closed (the names approved by Jim on 2026-12-22,
maintenance task 77; before: "Top level", "Unhandled", "In progress", "Bug or suggestion", "Awaiting points"; the order since maintenance
task 15, until then 1.1.2's header order, Informational before Awaiting Points and Bug). Each badge shows its name in words, then the
count (`.rz-petition-badge-name`, medium weight), for every reader; until task 15 the name was in its `title` and for
screen readers only. New is an `--accent` badge with `--ground` text; the others are
transparent with a 1px `--input-border` outline and `--text` count. The row wraps and stays in the line on a phone; on
a game page with the phone header (task 8) the staff row is not shown there, as before. Staff see the row on game
pages; a staff page in the staff shell has none, and its Petitions entry says how many wait (above, "Staff screens").

## Art (approved)

- **Scene banners** across the top of the page's content card: woodcut style, layered dark shapes cut in fine lines,
  lit by the moon or the nearest window (the scenes redrawn in maintenance task 44), with eyes and gems; art palette
  colors only (below).
- **Portraits**: each drawn on its own in the scenes' woodcut style, in an arched frame tinted by race (players) or
  creature type (creatures; redrawn in maintenance task 45, "Foe portraits" below).
- **Icons**: solid drawings on a 24px grid, each in its main color by meaning (health green, damage, magic, gold
  accent) with shades of it (redrawn in maintenance task 46). The character panel's 18 (`assets/icons/`) are drawn at
  20px beside their labels (16px until maintenance task 47); the list, the two marks and where each is used are under Character panel, Icons. The header
  controls keep their line icons.
- **Every image slot has a fallback**: a page with no scene of its own shows the fallback scene, a race with no
  portrait of its own the unknown portrait, a foe with no portrait of its own its type's fallback or the unknown one, a
  missing icon nothing (the text label stays). A lookup never gives a
  broken URL: a missing file means no image.
- All art is original SVG drawn by Claude for Jim / Phoenix 2:33 LLC, in `assets/` under CC BY-SA 4.0
  (`assets/LICENSE`, scope `assets/scenes/`, `assets/places/`, `assets/portraits/`, `assets/icons/` and, since maintenance task
  64, `assets/events/`; Phase 5 task 5). The
  pictures of `assets/places/` are cut from the scenes as WebP. Credit: "Art: Copyright (c)
  2026 Jim Lunsford, CC BY-SA 4.0".

### Image rules (Phase 5 task 5)

- **Scene banner.** An `<img>` (the template's `scene` part) at the top of the content card, edge to edge inside its
  rounded top corners, `--scene-height` (240px) tall on desktop and `--scene-height-phone` (150px) below
  `--breakpoint-phone`, a 1px `--border` line under it. The picture is cropped to fill and centered
  (`object-fit: cover`), never letterboxed. On a signed-in player's page (approved by Jim on 2026-12-22, maintenance
  task 47; before: as signed out) it stands between the title and the menu, before the story's card, is
  `--scene-height-player` (160px) tall and `--scene-height-player-phone` (96px) on a phone, and is cropped 12% from the
  top, the village's 70%, so the shorter picture keeps the faces and the houses, and the fields' 92%, so that the sleeping
  fighters show (approved by Jim on 2026-12-22, maintenance task 57; before: 12%; a fight's strip keeps its own crop). On a page with a fight it is a strip
  (maintenance task 52, "The fight page"). The `width` and `height` attributes are the file's own size, 1200x320.
- **Which scene.** `src/Ui/Art.php`, by page script: `home.php` and `village.php` the village, `forest.php` the forest
  (its fights included), each place's own page its place and a bundled module's page the place it happens in or its own
  scene (task 12 and maintenance task 44, "Location scenes" below), every other player page the fallback. No scene on papers and popups, on superuser and editor pages (a
  page that called `check_su_access()`), or on the operator pages (the setup page, a game that is down; before: not installed, database error, upgrade needed,
  game unavailable). A module names its own scene for its pages through the `scene` hook: it gets `script`, `scene`
  and `alt`, and may set `scene` to another file in `assets/scenes/` (with `alt`) or to `''` for none; a name with no
  file is ignored.
- **Race portrait.** An `<img>` (the template's `portrait` part) at the top of the character panel, in its own
  `--panel` card, `--portrait-width` (64px) wide, beside the player's name (Manrope 700, `--text`) and race (`--muted`,
  `--size-small`). Since task 7 the panel's portrait is in its header card (the `statportrait` part; "Character
  panel" above), and the `portrait` part is the header's. Below `--breakpoint-phone` (task 5) it moved into the header
  beside the controls, `--portrait-width-phone` (44px) wide, the image only; since task 8 the signed-in phone header
  shows it through its own `phoneportrait` part, the same size, and the header's slot stays hidden on a phone. `width` and `height` attributes: the file's 200x240. Signed out: none. The race's portrait is
  the player's race lowercased (`human`, `elf`, `dwarf`, `troll`); any other race, or none, gets `unknown`.
- **Alt text** comes from the same data: a scene's is the place's name (the village's and the inn's names from their
  settings, the other places' names translated, and for the fallback the page's own title; a module's hook may give its
  own), a portrait's the race as the character panel
  shows it. Plain text, escaped; an image without alt text is not shown.
- **Files.** Plain SVG drawings: no script, no event attribute, no `foreignObject`, no `href` or other external
  reference, every color from the art palette. A scene is under 128 KB (128 * 1024 bytes), a portrait under 40 KB
  (40 * 1024 bytes), every other drawing under 16 KB. `tests/tooling/test_art.py` checks them.
- **Addresses.** Every scene, small picture, portrait and icon the game prints carries `?v=` and the first 12 hex characters of its
  file's SHA-256 (`Art`, through `AssetUrl`; maintenance task 44), so a redrawn picture is fetched again under its old
  name.

### Foe portraits (Phase 5 task 14)

Batch 6, approved by Jim on 2026-12-22 (maintenance task 45; it replaces batch 4 of 2026-11-05): 313 portraits,
200x240 like the race portraits, each drawn on its own in the scenes' woodcut style, in an arched frame tinted by
creature type. The parts kit and the generator are gone; `assets/portraits/creature/kit.json` is the list the game
reads names and levels from (`assets/README.md` has it, and how to add or change a portrait). The
battle screen's foe cards show them ("Fighter cards" above). `Art::foe()` picks one by the fight's type (battle.php's
`$options['type']`, as the route stored it):

| Fight | Portrait | File |
|---|---|---|
| `pvp` | the victim's race portrait, by the victim's race (task 5's lookup: human, elf, dwarf, troll, else unknown) | `portraits/race/<race>.svg` |
| `dragon` | the Green Dragon's | `portraits/creature/green-dragon.svg` |
| `train` | the master's, by its `creatureid` (the masters table's id, the masterid: 1 to 14 seeded) | `portraits/master/<masterid>.svg` |
| any other (`forest`, `graveyard`, a module's) | the creature's, by its `creatureid` (288 seeded, 1 to 320 with gaps) | `portraits/creature/<creatureid>.svg` |

The rules:

- **By id, not by name.** A creature or master has its own portrait when its id is one the list has: a seeded one.
  A seeded creature renamed in the editor keeps its id's portrait, and so does a forest foe whose name the fight
  prefixes ("Elite", "Savage" and the others). The masters and the creatures share ids (both tables start at 1), so
  the fight's type decides which folder: a training fight's foe is a master.
- **Fallbacks.** A foe with no portrait of its own (a creature added on the Creatures page, a module's creature with
  no id or an id the kit does not have, a master added on the Masters page, the forest's "evil doppleganger" when no
  creature fits the level) gets the fallback of its creature type, `portraits/creature/fallback/<type>.svg`: humanoid,
  beast, undead, spirit, monster, demon, construct, plant, dragon, or unknown (a pair of eyes in a dark doorway). The type comes
  from the `creatureportrait` module hook: it gets `creature` (the foe as the fight stores it), `fight` (the fight's
  type) and `type` (`unknown`), and may set `type` to one of the nine; anything else, or no module, is unknown. The hook
  is asked only for a foe with no portrait of its own, once per card.
- **Never a broken URL.** Every lookup returns a file that exists, or nothing; an empty alt text means no image. A
  missing fallback falls back to unknown.
- **Alt text** is the foe's name as the card shows it, plain text, escaped.
- **Old skins.** Until task 15 only the Resurrection template had the slot, and a 1.1.2 skin's battle pages were byte
  for byte as before; the skins are gone.

### Location scenes (Phase 5 task 12)

Batch 2, approved by Jim on 2026-11-01, was 17 scenes, one per place, 1200x320 like batch 1, in the art palette's
colors. Maintenance task 44 (approved by Jim on 2026-12-22) redrew them and batch 1's village, forest and fallback,
and added five: there are 25 scenes (`assets/scenes/<scene>.svg`):

| Scene | Page | Alt text (the place's name) |
|---|---|---|
| `village` | `home.php`, `village.php`, `list.php` (approved by Jim on 2026-12-22, maintenance task 57; before: the fallback) | the `villagename` setting (default "Degolburg") |
| `forest` | `forest.php`, its fights and forest specials | "The Forest" |
| `inn` | `inn.php` | the `innname` setting (default "The Boar's Head Inn") |
| `bank` | `bank.php` | "Ye Olde Bank" |
| `weapons` | `weapons.php` | "MightyE's Weaponry" |
| `armor` | `armor.php` | "Pegasus Armor" |
| `healer` | `healer.php` | "Healer's Hut" |
| `gardens` | `gardens.php` | "The Gardens" |
| `rock` | `rock.php` (the Veteran's Club too) | "Curious Looking Rock" |
| `train` | `train.php` | "Bluspring's Warrior Training" |
| `stables` | `stables.php` | "Merick's Stables" |
| `mercenarycamp` | `mercenarycamp.php` | "Mercenary Camp" |
| `gypsy` | `gypsy.php` (the seance too) | "Ze Gypsy Tent" |
| `lodge` | `lodge.php`, and Invite Friends, `referral.php` signed in (maintenance task 66; before: the fallback) | "JCP's Hunter Lodge" |
| `clan` | `clan.php` | "Clan Halls" |
| `graveyard` | `graveyard.php` | "The Graveyard" |
| `shades` | `shades.php` | "Land of the Shades" |
| `dragon` | `dragon.php` (the fight in the lair; the approach is `forest.php`, so the forest) | "The Green Dragon's Lair" |
| `fields` | `pvp.php` | "The Fields" |
| `travel` | Multiple Cities' travel page and a refusal to set out (maintenance task 44; until maintenance task 66 also the page with one button to set out) | "The City Gates" |
| `road` | Multiple Cities' road: the waylaying and its fight, a special ability, a win, a defeat, the escape, an event met on the road, "You are on the road to ...", "You turn back.", and a refusal of any of those requests | "The Road" |
| `gallery` | Thornquill's Gallery's pages | "Thornquill's Gallery" |
| `board` | The Crier's Board's pages (the module's `scene` hook), and `news.php` (approved by Jim on 2026-12-22, maintenance task 71; before: the fallback) | "The Crier's Board" |
| `hats` | Deimos' Haberdashery's pages | "Deimos' Haberdashery" |
| `fallback` | every other player page | the page's own title |

The rules:

- **By page script** (`Art::PLACES`). The names are the village's own: the inn and the village by the settings an
  administrator sets (a renamed inn is named anew everywhere its scene shows, the module pages at the inn included);
  the others are the village's nav labels, translated with the `scenes` schema as "The Forest" is. Color codes are
  left out.
- **Module pages** (`runmodule.php`) take the scene of the place the module's page happens in, by a static map of the
  bundled modules (`Art::MODULES`): Cedrik's potions, Dag Durnick's bounties, the drinks, Violet and Seth (`lovers`)
  and Seth's song at the inn; Crazy Audrey's visit in the village square; the outhouses in the forest. Since
  maintenance task 44 Thornquill's Gallery, Deimos' Haberdashery and Multiple Cities have scenes of their own, and
  The Crier's Board shows its own through its `scene` hook. Cities has two: the map gives its travel page's, and its
  `scene` hook gives the road's on a road page (not its FAQ, a paper, which shows none). A module's page reached from
  the road that runs as another module keeps that module's scene. The module is the one `runmodule.php` ran, recorded before its run function, so a hook that loads another
  module does not change it. Drinks (`act=editor`, the Drink Editor until maintenance task 81) is an editor page and shows none, also for a player with the module's own edit
  preference, who never passes `check_su_access()`. Every other module page shows the fallback, named by its title.
- **Third-party modules** keep the `scene` hook: it is asked with the scene the static maps chose and may name another.
- **Forest specials** (the fairy, the gem and gold finds, the foil wench, the glowing stream, the gold mine, Crazy
  Audrey's forest visit, the Dark Horse's encounter) run inside `forest.php` and show the forest.
- **No scene** on papers, popups, superuser, editor and operator pages, whatever the script.

### Small pictures of the places (Maintenance task 56)

Batch 8, approved by Jim on 2026-12-22: seventeen pictures, one for each place on the village's map ("The village's map" under
Components), `assets/places/<scene>.webp`, 368x160, each cut from the scene of the same name (`assets/README.md` says where):
`armor`, `bank`, `clan`, `fields`, `gallery`, `gardens`, `gypsy`, `hats`, `healer`, `inn`, `lodge`, `mercenarycamp`, `rock`,
`stables`, `train`, `travel` and `weapons`. Each is under 20 KB.

- **Which picture.** `Art::small()`, by the scene of the page a link leads to (`Art::place()`): a page of the game's by its
  script, a bundled module's by its name. A page whose scene has no small picture (the village's own, the forest's, the board's,
  the fallback), and an address outside the game's folder, has none, and its tile is plain.
- **Alt text** is empty: the name stands beside the picture. `width` and `height` are the file's, and the pictures load lazily.

### Audrey's baskets (Maintenance task 64)

Batch 9, approved by Jim on 2026-12-26: six pictures, what looks out of each of Crazy Audrey's baskets
(`assets/events/<name>.svg`, 72x72): `calico`, `tiger`, `ginger` and `white`, the four colors of kitten; `hedgehog`; and `other`,
which stands for all four colors where the host's animal is not "Kitten".

- **Which picture.** `Art::event()`, by the basket's draw (`crazyaudrey_row()` in `modules/crazyaudrey.php`).
- **Alt text** is empty: the color's name stands under the picture. `width` and `height` are the file's.

### Art palette (Phase 5 task 5)

Every color the batch 1 files use. Future art stays within it, or extends it here in the task that adds the art.
Batch 2 (the location scenes, task 12), batch 3 (the character panel's icons, task 13) and batch 4 (the foe
portraits, task 14) use only these colors. The icon (`assets/brand/resurrection-eye.svg`, Phase 6 task 17) added two.
Maintenance task 46's batch 7 (the icons) and redrawn eye use only these colors, and no color leaves the table.
Maintenance task 44 redrew the scenes in the same colors (the village road's `#221C15` left the table, since no drawing
uses it); maintenance task 45 redrew the portraits in them (the troll's halo `#232A20` and the unknown traveller's
`#24211C` left it for the same reason). The table's last column tells where batch 1 first used each.
Colors that are also UI tokens are named; transparency comes from `opacity` and `stroke-opacity`, not from new colors.

| Color | Token | Use in batch 1 |
|---|---|---|
| `#050403` | | Unknown traveller's hood shadow |
| `#0C130F` | | Forest, nearest trees |
| `#0E0C0A` | | Portrait silhouettes |
| `#101814` | | Village and fallback, near tree line |
| `#12100D` | `--ground` | The icon's tile and the eye's pupil (Phase 6 task 17) |
| `#142019` | | Forest, middle trees |
| `#16201B` | | Forest sky |
| `#16211B` | | Village and fallback, far tree line |
| `#17140F` | `--header` | Ground in the village and fallback |
| `#1B2621` | | Night sky, village and fallback; the moon's shadow |
| `#1F1A14` | | Human's hair |
| `#1F2A1C` | | Troll's brow |
| `#1F2E25` | | Forest, far trees |
| `#24201A` | `--raised` | Portrait arch fill |
| `#251E16` | | Village houses |
| `#252A2C` | | Elf's halo |
| `#2A2219` | | Forest path |
| `#2A2620` | | Human's halo |
| `#2B241D` | | Dwarf's halo |
| `#2C2720` | `--track` | Dwarf's helm ridge, human's collar |
| `#2E2620` | | Dwarf's beard |
| `#30271C` | | Village roofs |
| `#3A3329` | `--border` | Dwarf's helm, the village's stone |
| `#3E6B33` | | The icon's iris ring (Phase 6 task 17) |
| `#6B563F` | | Inn sign bracket |
| `#7FB069` | `--health` | Troll's frame |
| `#8FB8D9` | `--magic` | Elf's frame and jewel |
| `#9A917F` | `--code-colLtBlack` | Unknown traveller's eyes |
| `#9CCB8A` | `--narrative` | Forest mist, the village's rune |
| `#A99F8D` | `--muted` | Unknown traveller's frame |
| `#C08650` | | Inn sign |
| `#C4936A` | `--code-colDkOrange` | Dwarf's frame, helm band and beard rings |
| `#D9A84E` | `--accent` | Lit windows, human's frame and brooch |
| `#E3CF9A` | `--code-colLtYellow` | Dwarf's eyes |
| `#E8826A` | `--damage` | Eyes in the forest |
| `#E9D27C` | | The moon, elf's circlet, troll's eyes |
| `#ECE4D4` | `--text` | Stars, troll's tusks |

## Accessibility (approved)

- Text contrast 4.5:1 or better against the color behind it.
- Touch targets 44px or more in both directions (nav rows, the way out beside the title, tabs, buttons, inputs). On a phone (task 8) also the skip
  link, the footer's Credits and source links, the attribution's two links (taller, never smaller), a form's buttons,
  and the commentary's paging links (the mail popup's Inbox and Write too, until maintenance task 70).
- **Tap targets (Phase 6 task 19, N3 and N8 site-wide).** On a phone (390 x 844), every visible link, button, select,
  checkbox and radio on every page is at least 44 x 44 px, a checkbox or radio by its label; the rules sit in
  `assets/ui/resurrection.css` under `--breakpoint-phone` only, so the desktop does not change. The one exemption is
  running text: a link inside a sentence of game prose, where a 44 px box would break the sentence. A link alone in a
  table cell or a nav row is never running text. The exemption, named in `tests/browser/tap_targets.py` (before maintenance
  task 72 also the links inside `about.php`'s paragraphs, the authors' and its own, which are 44px tall now):
  - `viewpetition.php`: an address inside the page a petition came from, as it was stored, which the petition's page turns into a
    mailto link where it stands ("The Page They Were On").

  `python3 tests/browser/tap_targets.py` checks it: it crawls every page four roles reach (signed out, a living player,
  a dead player, a superuser; the papers included) and fails on any other target under 44 x 44. It needs a browser,
  which CI does not have, so it is a local check, recorded in the task's evidence doc; its `--old-css` mode checks that
  a phone-only change moves nothing at 1440.
- **The staff shell (maintenance task 13).** At 390 x 844 with scripts off, every staff page an administrator reaches
  by links from Staff home is no wider than the screen, its Menu closed (a 44px target) with the navigation hidden; a
  tap opens the Menu, and its entries work. `python3 tests/browser/staff_shell.py` checks it with a browser, so it is a
  local check, recorded in the task's evidence doc; `tests/tooling/test_ui_template.py` checks the markup and the
  stylesheet rules it rests on.
- **Reading order** (approved by Jim on 2026-12-22, maintenance task 47). A signed-in player's page is in one order for
  the eye, the Tab key and a screen reader: title, way out, picture, menu, story, character panel. "Skip to content"
  lands on the story.
- Real links (`<a href>`), real buttons and labelled inputs: no click handlers on plain elements.
- Alt text or `aria-label` on every image; decorative art gets `alt=""` and the information is in text.

Set here: a visible focus ring (2px `--accent` outline, 2px offset) on every focusable element; motion limited to
short fades, none under `prefers-reduced-motion: reduce`.

## Open items

None. Closed on 2026-10-30: the outline contrast item (Jim chose `--input-border` `#6E6452`, see Palette).
