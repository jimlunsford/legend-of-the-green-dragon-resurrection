<?php
declare(strict_types=1);

namespace Resurrection\Ui;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/**
 * The safe frame (Phase 5 close-out, docs/history/phase-5/PHASE5-CLOSEOUT-20261105.md): a built-in template that prepare_template()
 * uses when templates/resurrection.htm is missing, unreadable, or fails its checks (the required tags, {copyright},
 * and the Resurrection attribution line in the footer and the popup footer). 1.1.2 fell back to another skin; with one
 * template left there is none, so the frame lives here, in code, where editing the template file cannot remove it.
 *
 * It has every part the code fills, with the same keys, so no page prints a missing-part warning; its four frame parts
 * are the template's, less the phone's pieces (the compact header, the tab bar and the More section, which only the
 * stylesheet keeps hidden on a desktop) and the feed's place in the header (Maintenance task 97): its button stands beside Mail's. It links the stylesheet; when that file is missing the page is plain markup
 * that still reads, the credit line, the license block and the attribution line included, and its own small
 * stylesheet, assets/ui/safeframe.css, linked before the stylesheet so the stylesheet wins, keeps the art from growing
 * past the page. (Until Phase 6 task 3 that rule was a <style> element here, which the Content Security Policy refuses.)
 */
final class SafeFrame
{
    /** The Resurrection attribution line, both links exact. footer and popupfoot must each carry it. */
    public const string ATTRIBUTION = 'Resurrection: Copyright (c) 2026 <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>. A <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> Project.';

    private const string TEMPLATE = <<<'HTML'
<!--!header--><!DOCTYPE html>
<html lang="en">
<head>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<link rel="stylesheet" href="assets/ui/safeframe.css">
<link rel="stylesheet" href="assets/ui/resurrection.css">
{headscript}{script}
</head>
<body class="rz-page rz-safe-frame{bodyclass}">
<a class="rz-skip" href="#rz-content">Skip to content</a>
<header class="rz-header">
 <div class="rz-header-inner">
  <div class="rz-wordmark">
   <span class="rz-wordmark-title">Legend of the Green Dragon</span>
   <span class="rz-wordmark-sub">Resurrection</span>
  </div>{staffmark}
  <div class="rz-header-portrait">{portrait}</div>
  <div class="rz-header-actions">{mail}{motd}{petition}</div>
  <div class="rz-header-staff">{petitiondisplay}</div>
  <div class="rz-header-ad">{headerad}</div>
 </div>
</header>
{strip}<div class="rz-frame">
 <div class="rz-columns">
  {navstart}{navad}{nav}{navend}
  <main class="rz-main{mainclass}"{mainid}>
   <h1 class="rz-title">{title}</h1>{wayout}
   {pagenav}{pagescene}{pagemenu}<div class="rz-card rz-content"{storyid}>{scene}{verticalad}{bodyad}
<!--!footer-->
   </div>
  </main>
  <aside class="rz-character" id="rz-character" aria-label="Character">
   <div class="rz-character-inner">{stats}</div>
  </aside>
 </div>
</div>
<footer class="rz-footer">
 <div class="rz-footer-inner">
  <div class="rz-footer-credits">{copyright}{credits}{source}</div>
  <div class="rz-footer-meta">{version}{paypal}<br><span class="rz-newday">{newday}</span><br><span class="rz-pagegen">{pagegen}</span></div>
  <p class="rz-attribution">Resurrection: Copyright (c) 2026 <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>. A <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> Project.</p>
 </div>
</footer>
</body>
</html>
<!--!popuphead--><!DOCTYPE html>
<html lang="en">
<head>
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<link rel="stylesheet" href="assets/ui/safeframe.css">
<link rel="stylesheet" href="assets/ui/resurrection.css">
{headscript}{script}
</head>
<body class="rz-page rz-popup rz-safe-frame">
<header class="rz-header">
 <div class="rz-header-inner">
  <div class="rz-wordmark">
   <span class="rz-wordmark-title">Legend of the Green Dragon</span>
   <span class="rz-wordmark-sub">Resurrection</span>
  </div>
 </div>
</header>
<div class="rz-frame">
 <main class="rz-main" id="rz-content">
  <h1 class="rz-title">{title}</h1>
  <div class="rz-card rz-content">
<!--!popupfoot-->
  </div>
 </main>
</div>
<footer class="rz-footer">
 <div class="rz-footer-inner">
  <div class="rz-footer-credits">{copyright}</div>
  <p class="rz-attribution">Resurrection: Copyright (c) 2026 <a href="https://jimlunsford.com" target="_blank" rel="noopener">Jim Lunsford</a>. A <a href="https://phoenix233.com" target="_blank" rel="noopener">Phoenix 2:33 LLC</a> Project.</p>
 </div>
</footer>
</body>
</html>
<!--!statstart--><div class="rz-stats"><section class="rz-stats-lead">
<!--!stathead--></section><section class="rz-card rz-statsection"><h2 class="rz-stathead">{title}</h2>
<!--!statrow--><div class="rz-statrow"><span class="rz-statlabel">{title}</span><span class="rz-statvalue">{value}</span></div>
<!--!statbuff--></section><section class="rz-card rz-statsection"><h2 class="rz-stathead">{title}</h2><div class="rz-statbuff">{value}</div>
<!--!statend--></section></div>
<!--!statheader--></section><section class="rz-card rz-statcard"><div class="rz-statid">{portrait}<div class="rz-statid-text"><h2 class="rz-statname">{name}</h2><p class="rz-statsub">{subtitle}</p></div></div>
<!--!statportrait--><img class="rz-statportrait" src="{src}" alt="{alt}" width="{width}" height="{height}">
<!--!statbar--><div class="rz-statbar rz-statbar-{kind}"><div class="rz-statbar-text"><span class="rz-statbar-label">{icon}{label}</span><span class="rz-statbar-value">{current} / {max}{note}</span></div><div class="rz-statbar-track" aria-hidden="true"><div class="rz-statbar-fill rz-fill-{percent}"></div></div></div>
<!--!statbarcap--><div class="rz-statbar rz-statbar-{kind}"><div class="rz-statbar-text"><span class="rz-statbar-label">{icon}{label}</span><span class="rz-statbar-value">{current}{note}</span></div><div class="rz-statbar-track" aria-hidden="true"><div class="rz-statbar-fill rz-fill-{percent}"></div></div><div class="rz-statbar-caption">{caption}</div></div>
<!--!stattiles--><div class="rz-stattiles">{tiles}</div>
<!--!stattile--><div class="rz-stattile"><span class="rz-stattile-label">{icon}{label}</span><span class="rz-stattile-value">{value}{note}</span></div>
<!--!equiprows--><div class="rz-equiprows">{rows}</div>
<!--!equiprow--><div class="rz-equiprow"><span class="rz-equiprow-label">{icon}{label}</span><span class="rz-equiprow-value">{value}</span></div>
<!--!levelready--><p class="rz-levelready">{text}</p>
<!--!labelicon--><img class="rz-labelicon" src="{src}" alt="" aria-hidden="true" width="{width}" height="{height}">
<!--!navhead--><h2 class="rz-navhead">{title}</h2>
<!--!navhelp--><div class="rz-navhelp">{text}</div>
<!--!navitem--><a href="{link}" {accesskey} class="rz-navitem nav" {popup}><span class="rz-key" aria-hidden="true">{key}</span><span class="rz-navlabel">{text}</span></a>
<!--!navstart--><nav class="rz-nav" id="rz-nav" aria-label="Navigation"><div class="rz-card rz-nav-panel">
<!--!navend--></div></nav>
<!--!wayout--><a class="rz-wayout" href="{link}"{accesskey} aria-label="{name}"><svg class="rz-wayout-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M15 5l-7 7 7 7"/></svg><span class="rz-wayout-label">{label}</span></a>
<!--!staffmark--><span class="rz-staffmark">{text}</span>
<!--!staffnavstart--><div class="rz-staffside"><details class="rz-staffmenu"><summary class="rz-staffmenu-toggle"><span class="rz-staffmenu-label">{menu}</span></summary><nav class="rz-staffnav" id="rz-staffnav" aria-label="{label}">
<!--!staffnavend--></nav></details></div>
<!--!staffnavhead--><h2 class="rz-staffnav-head">{title}</h2>
<!--!staffnavsub--><h3 class="rz-staffnav-sub">{title}</h3>
<!--!staffback--><div class="rz-staffnav-back">{item}</div>
<!--!pagenav--><nav class="rz-pagenav" aria-labelledby="rz-pagenav-head"><h2 class="rz-pagenav-head" id="rz-pagenav-head">{title}</h2><div class="rz-pagenav-links">{navs}</div></nav>
<!--!petitioncount--><div class="rz-petitioncount">{petitioncount}</div>
<!--!scene--><div class="rz-scene"><img class="rz-scene-img" src="{src}" alt="{alt}" width="{width}" height="{height}"></div>
<!--!portrait--><div class="rz-card rz-portrait"><img class="rz-portrait-img" src="{src}" alt="{alt}" width="{width}" height="{height}"><div class="rz-portrait-text"><span class="rz-portrait-name">{name}</span><span class="rz-portrait-race">{race}</span></div></div>
<!--!adwrapper--><div class="rz-card rz-adwrapper">{content}</div>
<!--!login--><div class="rz-login">
 <div class="rz-field"><label for="name">{username}</label><input name="name" id="name" accesskey="u" autocomplete="username"></div>
 <div class="rz-passrow"><div class="rz-field"><label for="password">{password}</label><input name="password" id="password" accesskey="p" type="password" autocomplete="current-password"></div>
 <input type="submit" value="{button}" class="button"></div>
</div>
<!--!loginfull--><div class="rz-loginfull">Server Full!</div>
<!--!lead--><p class="rz-lead">{text}</p>
<!--!bigbutton--><a href="{link}" class="button rz-button-primary rz-button-big">{text}</a>
<!--!waynew--><div class="rz-way-new"><h2 class="rz-way-wide">{title}</h2><p class="rz-way-wide">{text}</p>{button}</div>
<!--!waynewclosed--><div class="rz-way-new"><h2>{title}</h2><p>{text}</p></div>
<!--!forest--><section class="rz-home-part"><h2>{title}</h2><p>{count}</p><ul class="rz-foes">{foes}</ul></section>
<!--!foe--><li><img src="{src}" alt="" loading="lazy" width="{width}" height="{height}"><b>{name}</b><span>{level}</span></li>
<!--!rightnow--><section class="rz-home-part"><h2>{title}</h2><ul class="rz-rightnow">{items}</ul></section>
<!--!rightnowitem--><li>{icon}<div><b>{value}</b><span>{label}</span></div></li>
<!--!invitefrom--><div class="rz-from">{portrait}<p><b>{name}</b><span>{line}</span></p></div>
<!--!invitefromportrait--><img class="rz-from-img" src="{src}" alt="{alt}" width="{width}" height="{height}">
<!--!invitegoon--><div class="rz-goon">{button}<a class="rz-quietlink" href="{link}">{text}</a></div>
<!--!invitegoonclosed--><p class="rz-goon-closed">{text}</p>
<!--!formalert--><div class="rz-refused" role="alert">{text}</div>
<!--!signupstart--><form class="rz-signup" action="{action}" method="POST">{token}
<!--!signupfield--><div class="rz-field{bad}"><label for="{id}">{label}</label><input type="{type}" name="{name}" id="{id}"{attributes}>{note}</div>
<!--!fieldhelp--><p class="rz-help" id="{id}">{text}</p>
<!--!fieldwhy--><p class="rz-why" id="{id}">{text}</p>
<!--!signuppick--><fieldset class="rz-pickone{bad}" role="radiogroup"{attributes}><legend>{label}</legend><div class="rz-pick"><label><input type="radio" name="sex" value="1" required{femalechecked}>{female}</label><label><input type="radio" name="sex" value="0" required{malechecked}>{male}</label></div>{note}</fieldset>
<!--!signupend--><input type="submit" class="button rz-button-primary rz-button-big" value="{button}"></form><a class="rz-quietlink rz-signup-login" href="{link}">{text}</a>
<!--!choicewords--><div class="rz-gained">{art}<div>{words}</div></div>
<!--!choices--><ul class="rz-choices{three}">{cards}</ul>
<!--!choice--><li class="rz-choice"><div class="rz-choice-top">{art}<div><h2>{name}</h2>{gives}</div></div><div class="rz-story">{story}</div>{skills}<form method="POST" action="{action}">{fields}<button class="button">{button}</button></form></li>
<!--!choiceart--><img class="rz-choice-art" src="{src}" alt="" width="{width}" height="{height}">
<!--!choicegives--><p class="rz-gives">{icon}{text}</p>
<!--!choiceskills--><ul class="rz-skills">{skills}</ul>
<!--!choiceskill--><li><b>{name}</b> <span>{text}</span></li>
<!--!dayicon--><img src="{src}" alt="" width="{size}" height="{size}">
<!--!dayform--><div class="rz-next"><form method="POST" action="{action}">{fields}<button class="button rz-button-primary">{button}</button></form></div>
<!--!daytwo--><span class="rz-two"><b>{text}</b> <small>{note}</small></span>
<!--!dayslept--><section class="rz-day-part"><h2>{title}</h2><ul class="rz-slept">{items}</ul><p class="rz-hint">{where}</p></section>
<!--!daysleptitem--><li>{icon}<span>{subject}</span></li>
<!--!dayfirst--><section class="rz-day-part"><h2>{title}</h2><ol class="rz-first">{items}</ol></section>
<!--!dayfirstitem--><li><b>{what}</b> <span>{why}</span></li>
<!--!daylist--><ul class="rz-today">{rows}</ul>
<!--!dayrow--><li>{icon}<div><b>{number}</b> <span>{words}</span></div><p>{note}</p></li>
<!--!daybar--><div class="rz-daybar">{button}{more}</div>
<!--!dayway--><a href="{link}"{accesskey} class="button rz-button-primary rz-button-big">{text}</a>
<!--!daymore--><a class="rz-quietlink" href="{link}"{attributes}>{text}</a>
<!--!daystory--><div class="rz-daystory">{words}</div>
<!--!phonehead--><div class="rz-phonehead"><div class="rz-phonehead-top">{portrait}<div class="rz-phonehead-id"><p class="rz-phonehead-name">{name}</p><p class="rz-phonehead-sub">{subtitle}</p></div><div class="rz-phonehead-mail">{mail}</div></div><div class="rz-phonehead-bars">{bars}</div></div>
<!--!phoneportrait--><img class="rz-phonehead-img" src="{src}" alt="{alt}" width="{width}" height="{height}">
<!--!phonebar--><div class="rz-phonebar rz-phonebar-{kind}"><div class="rz-phonebar-text"><span class="rz-phonebar-label">{icon}{label}</span><span class="rz-phonebar-value">{value}</span></div><div class="rz-phonebar-track" aria-hidden="true"><div class="rz-phonebar-fill rz-fill-{percent}"></div></div></div>
<!--!strip--><div class="rz-strip{menu}"><div class="rz-strip-inner">{portrait}<div class="rz-strip-id"><p class="rz-strip-name">{name}</p><p class="rz-strip-level">{level}</p></div><div class="rz-strip-bars">{bars}</div><ul class="rz-strip-counts">{counts}</ul></div></div>
<!--!stripportrait--><img class="rz-strip-img" src="{src}" alt="{alt}" width="{width}" height="{height}">
<!--!stripcount--><li class="rz-strip-count">{icon}{text}</li>
<!--!tabbar--><nav class="rz-tabbar" aria-label="Sections">{tabs}</nav>
<!--!tab--><a class="rz-tab" href="{link}"{current}>{icon}<span class="rz-tab-label">{label}</span></a>
<!--!battle--><div class="rz-battle">{screen}</div>
<!--!fightsides--><div class="rz-fighters"><div class="rz-fighters-side">{yours}</div><div class="rz-fighters-side">{theirs}</div></div>
<!--!fightcard--><section class="rz-fighter rz-fighter-{kind}{state}">{portrait}<div class="rz-fighter-text"><div class="rz-fighter-top"><h2 class="rz-fighter-name">{name}</h2>{mark}</div>{sub}{hp}</div>{pick}</section>
<!--!fighterportrait--><img class="rz-fighter-portrait" src="{src}" alt="{alt}" width="{width}" height="{height}">
<!--!fightsub--><p class="rz-fighter-sub">{text}</p>
<!--!fighthp--><div class="rz-fighter-hp"><span class="rz-fighterbar-label">{label}</span><b class="rz-fighterbar-value">{value}</b>{change}</div>{bar}
<!--!fightchange--><span class="rz-fighter-change rz-fighter-{kind}">{text}</span>
<!--!fightbar--><div class="rz-fighterbar-track" aria-hidden="true">{was}<div class="rz-fighterbar-fill rz-fill-{percent}"></div></div>
<!--!fightbarwas--><div class="rz-fighterbar-was rz-fill-{percent}"></div>
<!--!fightmark--><span class="rz-fighter-mark">{text}</span>
<!--!fightmain--><div class="rz-fightbar">{buttons}</div>
<!--!fightgroup--><section class="rz-battle-group rz-battle-group-{id}" aria-labelledby="rz-battle-{id}"><h2 class="rz-battle-grouphead"><span id="rz-battle-{id}">{title}</span>{note}</h2><div class="rz-battle-buttons">{buttons}</div></section>
<!--!fightnote--><span class="rz-battle-note">{text}</span>
<!--!next--><div class="rz-next rz-next-ways">{ways}</div>
<!--!nextform--><form method="POST" action="{action}" class="rz-next-form{main}">{fields}<button class="{class}"{attributes}>{words}</button></form>
<!--!nextlink--><a class="{class}{main}" href="{link}"{attributes}>{key}{words}</a>
<!--!nextkey--><span class="rz-key" aria-hidden="true">{key}</span>
<!--!nextword--><span class="rz-two"><b>{text}</b></span>
<!--!nextnone--><p class="rz-next-none">{text}</p>
<!--!nextthree--><div class="rz-next rz-next-ways rz-next-three">{ways}</div>
<!--!nexthead--><h2 class="rz-next-head">{text}</h2>
<!--!master--><div class="rz-master">{portrait}<div class="rz-master-text"><h2>{name}</h2><p class="rz-master-line">{line}</p><p class="rz-master-need">{need}</p><div class="rz-need" aria-hidden="true"><div class="rz-need-fill rz-fill-{percent}"></div></div></div></div>
<!--!masterportrait--><img class="rz-master-portrait" src="{src}" alt="" width="{width}" height="{height}">
<!--!challenge--><div class="rz-daybar"><form method="POST" action="{action}">{fields}<button class="{class} rz-button-big"{attributes}>{text}</button></form><p class="rz-hint">{note}</p></div>
<!--!newmaster--><div class="rz-newmaster">{portrait}<p><b>{name}</b> {text}</p></div>
<!--!placebar--><div class="rz-fightbar rz-placebar">{links}</div>
<!--!placelink--><a class="button" href="{link}">{text}</a>
<!--!battlelog--><section class="rz-battle-log" aria-label="{label}">{intro}{rounds}</section>
<!--!battleintro--><div class="rz-battle-intro">{lines}</div>
<!--!battlerounds--><ol class="rz-battle-rounds">{rounds}</ol>
<!--!battleround--><li class="rz-battle-round">{lines}</li>
<!--!battleline--><div class="rz-battle-line">{text}</div>
<!--!battleresult--><section class="rz-battle-result rz-battle-result-{kind}" aria-label="{title}"><h3 class="rz-battle-resulthead">{title}</h3>{lines}</section>
<!--!battleafter--><div class="rz-battle-after">{lines}</div>

HTML;

    /**
     * The frame's parts, split as loadtemplate() splits a template file.
     *
     * @return array<string, string>
     */
    public static function parts(): array
    {
        return self::split(self::TEMPLATE);
    }

    /**
     * A template's text split into its parts at each "<!--!name-->" marker, as loadtemplate() does.
     *
     * @return array<string, string>
     */
    public static function split(string $text): array
    {
        $template = [];
        foreach (explode('<!--!', $text) as $piece) {
            $end = strpos($piece, '-->');
            if ($end !== false && $end > 0) { $template[substr($piece, 0, $end)] = substr($piece, $end + 3); }
        }
        return $template;
    }

    /**
     * Whether a template's footer and popup footer each carry the attribution line with both exact links.
     *
     * @param array<array-key, mixed> $template
     */
    public static function hasAttribution(array $template): bool
    {
        foreach (['footer', 'popupfoot'] as $part) {
            if (!is_string($template[$part] ?? null) || !str_contains($template[$part], self::ATTRIBUTION)) { return false; }
        }
        return true;
    }
}
