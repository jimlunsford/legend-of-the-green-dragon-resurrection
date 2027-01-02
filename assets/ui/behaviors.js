/*
  Resurrection UI: page behaviors (Phase 6 task 3, S1; docs/history/phase-6/PHASE6-TASK3-HARDENING-20261106.md).

  Every page and popup loads this file. It does what 1.1.2's inline scripts and inline event handlers (onclick,
  onchange, onsubmit, onkeyup) did, so the pages pass a Content Security Policy that runs only the game's own files.
  The markup carries data attributes instead, and this file reads them. Nothing here asks in the browser: since
  maintenance task 21 an action that cannot be undone asks on a page from the server, and one that can be undone does
  not ask (docs/UI-DESIGN-SPEC.md), so the browser question that 1.1.2's confirm calls became in Phase 6 task 3 (two
  data attributes on a link, button or form, read here) is gone.

  - data-rz-popup="WxH": the link opens as popup() opened it, a window named after the page with everything but
    letters and digits removed (popup_window()). data-rz-popup-media="desktop" does that only on a desktop with a
    mouse; anywhere else, or if the window is blocked, the link is followed. A host's own windows open so; the
    game has none any more: the mail, the Message of the day, the petition and the help since maintenance task 70, the translator's tool since 82b.
  - data-rz-focus="id" (a hidden marker): the field with that id gets the focus.
  - data-rz-autosubmit: a select sends its form when it changes.
  - data-rz-ticked="Take Down %s" on a form's button: how many of the form's boxes are ticked, put in the button's words, and its
    own words again with none (the staff's lists of rows, maintenance task 76). Without this file it keeps its own words.
  - data-rz-uncheck-other="id": a checkbox disables the other one while it is ticked and unticks it (the companion
    editor's fighter and defender).
  - data-rz-fill="id", data-rz-fill-value, data-rz-fill-check="id": a button writes the value into a field and ticks a
    radio button (the ban form's "Use This").
  - data-rz-close-window (a hidden marker): the popup closes itself (a host's own window).
  - data-rz-scripted: a part that needs a script, hidden in the markup and shown when the page loads (Check All where
    letters are picked to be deleted, maintenance task 70, and the ban form's "Use This", task 77). Until then a list of players to warn of, data-rz-mail-warnings,
    was read here; the server says it now.
  - details.rz-modopen, "Take It Down" in a row of Moderation (maintenance task 99): once it is open, the box that asks why has the focus, and
    data-rz-shut on its Cancel closes it there and gives the focus back. Without this file Cancel is a link to the page as it is.
  - data-rz-points-left="N" on the dragon point form: how many are left to place, said in the element of
    data-rz-points-target (data-rz-points-text while some are left, -done when all N are placed, -over past N; %s is the
    number).
  - data-rz-preview="name" on a text field: previewfield()'s live preview of the color codes and the characters left.
  - data-rz-copy="id" on a button (hidden in the markup): shown when the page loads; a click copies the value of the
    field with that id to the clipboard, and the button says data-rz-copied for a moment (Game Settings' web
    maintenance address, Phase 6 task 5a). Without this file the field stays readonly and selectable.
  - data-rz-busy="id" on a form (setup.php's long steps, Phase 6 task 5b): when it is sent, its submit buttons are
    disabled, the hidden note with that id is shown, and a second press sends nothing. Without this file the form is
    sent as any other; the server refuses a second install or upgrade on its own.
  - data-rz-once on a form's button, and every form of a fight's screen (.rz-battle; maintenance task 52): a page sends one
    such form, once. A second press, tap or key on any of them while the next page loads does nothing. The browser's Back
    gives a page whose buttons work. Without this file a form sent twice gets the same answer from the server.
  - data-rz-talk="chatfeed.php?section=..." on a talk's list (ul.rz-posts; maintenance task 96), for a signed-in player: a
    heart (data-rz-word, its word with no count) changes in place, by a POST to that address with the form token of the page's
    own form, and "See All" (.rz-post-all, data-rz-post the post's number) opens in place, by a GET of it with the post's number.
    If either fails, the form is sent or the link followed, as without this file. An open menu (.rz-post-more) closes at a
    click beside it and at Escape.
  - data-rz-feed="chatfeed.php?section=..." on the same list (maintenance task 37), with
    data-rz-feed-after (its newest post's id) and data-rz-feed-limit (the page's size), printed only on the newest
    page of a section's list, which records the feed's grant (lib/commentary.php): while the tab is visible, every 15
    seconds, it asks that address, on this origin, for the posts after the newest and, since maintenance task 96, for how
    the ones it shows are now. Each new one goes on top, taking the oldest off the other end to keep the page's size, which
    counts posts, not the list's line "Before your last visit". Of each one shown the buttons, the counts and the replies are
    made as the answer has them, and one this player doesn't see any more goes; but a post whose reply is being written, or
    whose dots are open, is left alone until the player is done. The list is announced politely (aria-live). An
    answer with "more" shows "New messages are waiting." with a Refresh link of its own instead (data-rz-feed-refresh and
    -refresh-word), and polling stops. A 429 waits its Retry-After; any other answer (a redirect, a refusal, a network error)
    stops it, as do 15 minutes without a key press, click or touch; since maintenance task 97 the page says so over the posts
    (data-rz-feed-stopped, its words), with Refresh beside it. A hidden tab does not ask; shown again, it asks once. What the
    page was told each post is like (data-rz-feed-told, "113:0a1b2c...,112:...") goes with the question, and the answer leaves out one that is still so. The markup from a 200 JSON answer is the one innerHTML this feed writes. Without this file the Refresh
    button, which the page has only then (noscript), shows what is new.
  - data-rz-feed-tab="following" and data-rz-feed-page on the feed's list (maintenance task 97, lib/feed.php): its questions are
    POSTs with the form token, so that no address names a post, and "See All" is a button of the page's form there.
  - data-rz-names="chatfeed.php" on the box of a place where a name calls somebody, a reply's too (maintenance task 100, lib/post_names.php): 200 ms after the
    last key, with the caret after "@" and at least one letter or digit, it asks that address, on this origin, whose name begins so, by a POST with the form
    token, so that no address names a player, and an answer that comes late is thrown away. Under the box stands the list, a combobox's: the arrows go through it, Enter,
    Tab, a press or a tap takes one, Escape closes it, and so does the box when it loses the focus. What is taken stands in the place of what was typed of the name,
    with a space after it, within the box's maxlength. With any other answer, no network, or a browser that can't read the letters of a name, there is no list, and
    a name is typed whole. The markup of its rows is the answer's.
  - data-rz-ago-now, -m, -h and -d on the same list (maintenance task 55): the words of a comment's age, for a player who
    reads Relative Time. After each answer the script writes every age in the list anew from the server's time in it
    ("now"), never from this browser's clock, into the text that is there: the list announces additions, so a screen
    reader says nothing. Without them (Real Time, or no time) the times stay as the page wrote them.

  Every one of these was an enhancement in 1.1.2 too: the game works without this file.
*/
(function () {
  'use strict';

  function byId(id) { return id ? document.getElementById(id) : null; }

  function closest(node, selector) {
    while (node && node.nodeType === 1) {
      if (node.matches(selector)) { return node; }
      node = node.parentNode;
    }
    return null;
  }

  function each(selector, fn) { Array.prototype.forEach.call(document.querySelectorAll(selector), fn); }

  // A popup window, as popup() and popup_window() in lib/pageparts.php name and size it.
  function openPopup(link) {
    var size = String(link.getAttribute('data-rz-popup') || '550x300').split('x');
    var name = String(link.getAttribute('href') || '').replace(/[^A-Za-z0-9]/g, '');
    var features = 'scrollbars=yes,resizable=yes,width=' + size[0] + ',height=' + size[1];
    var popup = window.open(link.href, name, features);
    if (popup) { popup.focus(); }
    return popup;
  }

  var DESKTOP = '(min-width: 900px) and (hover: hover) and (pointer: fine)';

  document.addEventListener('click', function (e) {
    var target = e.target;

    var link = closest(target, 'a[data-rz-popup]');
    if (link) {
      var media = link.getAttribute('data-rz-popup-media');
      if (media === 'desktop' && !(window.matchMedia && window.matchMedia(DESKTOP).matches)) { return; }
      if (openPopup(link)) { e.preventDefault(); }
      return;
    }

    var fill = closest(target, '[data-rz-fill]');
    if (fill) {
      var input = byId(fill.getAttribute('data-rz-fill'));
      var check = byId(fill.getAttribute('data-rz-fill-check'));
      if (input) { input.value = fill.getAttribute('data-rz-fill-value'); }
      if (check) { check.checked = true; }
      e.preventDefault();
      return;
    }

    var copier = closest(target, 'button[data-rz-copy]');
    if (copier) {
      var source = byId(copier.getAttribute('data-rz-copy'));
      if (!source) { return; }
      e.preventDefault();
      var label = copier.getAttribute('data-rz-label') || copier.textContent;
      copier.setAttribute('data-rz-label', label);
      var done = function () {
        copier.textContent = copier.getAttribute('data-rz-copied') || label;
        setTimeout(function () { copier.textContent = label; }, 2000);
      };
      var fallback = function () {
        source.focus();
        source.select();
        try { if (document.execCommand('copy')) { done(); } } catch (err) { /* the field stays selected */ }
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(source.value).then(done, fallback);
      } else {
        fallback();
      }
      return;
    }

    var toggle = closest(target, 'input[data-rz-uncheck-other]');
    if (toggle) {
      var other = byId(toggle.getAttribute('data-rz-uncheck-other'));
      if (other) {
        other.disabled = toggle.checked;
        if (other.disabled) { other.checked = false; }
      }
    }
  });

  // Whether this page has sent a form that goes once.
  var sentOnce = false;

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form && form.nodeName === 'FORM' && (form.querySelector('[data-rz-once]') || closest(form, '.rz-battle'))) {
      if (sentOnce) { e.preventDefault(); return; }
      if (!e.defaultPrevented) { sentOnce = true; }
    }
    if (form && form.nodeName === 'FORM' && form.hasAttribute('data-rz-busy')) {
      if (form.hasAttribute('data-rz-busy-sent')) { e.preventDefault(); return; }
      form.setAttribute('data-rz-busy-sent', '1');
      var note = byId(form.getAttribute('data-rz-busy'));
      if (note) { note.hidden = false; }
      // After this event, so the pressed button's own name and value still go with the form.
      setTimeout(function () {
        Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"], input[type="submit"], button:not([type])'),
          function (button) { button.disabled = true; });
      }, 0);
    }
  });

  // How many boxes of its form are ticked, in a button's own words (data-rz-ticked).
  function countTicked(form) {
    var button = form && form.querySelector('button[data-rz-ticked]');
    if (!button) { return; }
    if (!button.hasAttribute('data-rz-label')) { button.setAttribute('data-rz-label', button.textContent); }
    var count = form.querySelectorAll('input[type="checkbox"]:checked').length;
    button.textContent = button.getAttribute(count > 0 ? 'data-rz-ticked' : 'data-rz-label').replace('%s', String(count));
  }

  // A tick can make the bar at the foot of the form taller, by the box that asks why: what was ticked stays in sight over it.
  function keepOverBar(box) {
    var bar = box.checked && box.form && box.form.querySelector('.rz-mreason') && box.form.querySelector('.rz-ssave');
    var row = box.closest('li');
    if (bar && row && row.getBoundingClientRect().bottom > bar.getBoundingClientRect().top) { row.scrollIntoView({ block: 'nearest' }); }
  }

  // A page restored from the back/forward cache gets its busy forms back, and its form that goes once.
  window.addEventListener('pageshow', function (e) {
    // The browser may have ticked again what was ticked before.
    each('button[data-rz-ticked]', function (button) { countTicked(button.form); });
    if (!e.persisted) { return; }
    sentOnce = false;
    each('form[data-rz-busy-sent]', function (form) {
      form.removeAttribute('data-rz-busy-sent');
      var note = byId(form.getAttribute('data-rz-busy'));
      if (note) { note.hidden = true; }
      Array.prototype.forEach.call(form.querySelectorAll('button, input[type="submit"]'), function (button) { button.disabled = false; });
    });
  });

  document.addEventListener('change', function (e) {
    var target = e.target;
    if (!target || target.nodeType !== 1) { return; }
    if (target.hasAttribute('data-rz-autosubmit') && target.form) { target.form.submit(); }
    if (target.type === 'checkbox') { countTicked(target.form); keepOverBar(target); }
  });

  // previewfield() in lib/forms.php: 1.1.2's previewtext<name>() for each field, the same output.
  var COLORS = {
    '1': 'colDkBlue', '2': 'colDkGreen', '3': 'colDkCyan', '4': 'colDkRed', '5': 'colDkMagenta', '6': 'colDkYellow',
    '7': 'colDkWhite', 'q': 'colDkOrange', '!': 'colLtBlue', '@': 'colLtGreen', '#': 'colLtCyan', '$': 'colLtRed',
    '%': 'colLtMagenta', '^': 'colLtYellow', '&': 'colLtWhite', 'Q': 'colLtOrange', ')': 'colLtBlack', 'r': 'colRose',
    'R': 'colRose', 'v': 'coliceviolet', 'V': 'colBlueViolet', 'g': 'colXLtGreen', 'G': 'colXLtGreen',
    'T': 'colDkBrown', 't': 'colLtBrown', '~': 'colBlack', 'j': 'colMdGrey', 'J': 'colMdBlue', 'e': 'colDkRust',
    'E': 'colLtRust', 'l': 'colDkLinkBlue', 'L': 'colLtLinkBlue', 'x': 'colburlywood', 'X': 'colbeige', 'y': 'colkhaki',
    'Y': 'coldarkkhaki', 'k': 'colaquamarine', 'K': 'coldarkseagreen', 'p': 'collightsalmon', 'P': 'colsalmon',
    'm': 'colwheat', 'M': 'coltan'
  };

  function preview(field) {
    var name = field.getAttribute('data-rz-preview');
    var data = function (key) { return field.getAttribute('data-rz-preview-' + key) || ''; };
    var t = field.value;
    var l = parseInt(data('limit'), 10) || 280;
    var out = "<span class='colLtWhite'>" + data('start') + ' ';
    var end = '</span>';
    var x = 0;
    if (data('talk') === '1') {
      // The words in the page's text color, as the comment's row has them (maintenance task 55).
      if (t.substr(0, 2) === '::') {
        x = 2;
        out += "</span><span class='rz-preview-words'>";
      } else if (t.substr(0, 1) === ':') {
        x = 1;
        out += "</span><span class='rz-preview-words'>";
      } else if (t.substr(0, 3) === '/me') {
        x = 3;
        out += "</span><span class='rz-preview-words'>";
      } else if (data('gm') === '1' && t.substr(0, 5) === '/game') {
        x = 5;
        out = "<span class='colLtWhite'>";
      } else {
        out += "</span><span class='colDkCyan'>" + data('talkline') + ", \"</span><span class='rz-preview-words'>";
        end += "</span><span class='colDkCyan'>\"";
      }
    }
    if (data('chars') === '1') {
      field.maxLength = l;
      var charsleft = '';
      if (l - t.length < 0) { charsleft += "<span class='colLtRed'>"; }
      charsleft += data('youhave') + (l - t.length) + data('charsleft') + '<br>';
      if (l - t.length < 0) { charsleft += '</span>'; }
      var counter = byId('charsleft' + name);
      if (counter) { counter.innerHTML = charsleft + '<br/>'; }
    }
    for (; x < t.length; x++) {
      var y = t.substr(x, 1);
      if (y === '<') {
        out += '&lt;';
      } else if (y === '>') {
        out += '&gt;';
      } else if (y === '\n') {
        out += '<br />';
      } else if (y === '`') {
        if (x < t.length - 1) {
          var z = t.substr(x + 1, 1);
          if (z === '0') {
            out += '</span>';
          } else if (Object.prototype.hasOwnProperty.call(COLORS, z)) {
            out += "</span><span class='" + COLORS[z] + "'>";
          }
          x++;
        }
      } else {
        out += y;
      }
    }
    var shown = byId('previewtext' + name);
    if (shown) { shown.innerHTML = out + end + '<br/>'; }
  }

  document.addEventListener('keyup', function (e) {
    var field = e.target;
    if (field && field.nodeType === 1 && field.hasAttribute('data-rz-preview')) { preview(field); }
  });

  // The list of players while a name is written (maintenance task 100): data-rz-names on a box.
  var NAMES_WAIT = 200;
  var LETTER = '[\\p{L}\\p{M}\\p{Nd}]';
  // A name up to the caret, the rest of it after the caret, and what stands before its "@": a letter, unless it is a color mark's.
  var NAME_TYPED = null, NAME_REST, LETTER_LAST, COLOR_LAST = /`[0-7~!@#$%^&)eEgGjJkKlLmMpPqQRTtVvxXyY]$/;
  try {
    NAME_REST = new RegExp('^' + LETTER + '*', 'u');
    LETTER_LAST = new RegExp(LETTER + '$', 'u');
    NAME_TYPED = new RegExp('@([\\p{L}\\p{Nd}]' + LETTER + '*)$', 'u');
  } catch (err) { /* no list in this browser */ }
  // The open list, its box, and the question that is waited for: a later one, or none, makes an answer a late one.
  var names = { list: null, field: null, timer: null, asked: 0 };

  // The name the caret stands in, as the server reads one: where its "@" is, where it ends, and what is typed of it up to the caret; null for none.
  function nameAt(field) {
    var caret = field.selectionStart;
    if (caret === null || caret !== field.selectionEnd) { return null; }
    var typed = NAME_TYPED.exec(field.value.slice(0, caret));
    if (!typed) { return null; }
    var before = field.value.slice(0, typed.index);
    if (/`$/.test(before) || (LETTER_LAST.test(before) && !COLOR_LAST.test(before))) { return null; }
    return { at: typed.index, end: caret + NAME_REST.exec(field.value.slice(caret))[0].length, typed: typed[1] };
  }

  function namesOf(list) { return Array.prototype.slice.call(list.children); }

  function namesChosen() { return names.list.querySelector('li[aria-selected="true"]'); }

  function namesChoose(row) {
    namesOf(names.list).forEach(function (one) { one.setAttribute('aria-selected', String(one === row)); });
    names.field.setAttribute('aria-activedescendant', row.id);
  }

  // The box is a combobox from its first focus on, and beside it is the line that says how many there are.
  function namesReady(field) {
    var form = field.form;
    if (field.getAttribute('role') !== 'combobox') {
      field.setAttribute('role', 'combobox');
      field.setAttribute('aria-autocomplete', 'list');
      field.setAttribute('aria-haspopup', 'listbox');
      field.setAttribute('aria-expanded', 'false');
      field.setAttribute('autocomplete', 'off');
    }
    var said = form.querySelector('.rz-atsaid');
    if (!said) {
      said = document.createElement('span');
      said.className = 'rz-sr rz-atsaid';
      said.setAttribute('role', 'status');
      form.appendChild(said);
    }
    return said;
  }

  // No list, and no answer that is still to come.
  function namesClose() {
    names.asked++;
    if (names.timer) { clearTimeout(names.timer); names.timer = null; }
    if (!names.list) { return; }
    names.list.parentNode.removeChild(names.list);
    names.list = null;
    names.field.setAttribute('aria-expanded', 'false');
    names.field.removeAttribute('aria-controls');
    names.field.removeAttribute('aria-activedescendant');
    namesReady(names.field).textContent = '';
  }

  // Right under the box, and in sight: over the phone's bar and the keyboard, as far as the box itself stays.
  function namesPlace(field, list) {
    list.style.left = field.offsetLeft + 'px';
    list.style.top = (field.offsetTop + field.offsetHeight + 6) + 'px';
    var bar = document.querySelector('.rz-tabbar');
    var top = bar ? bar.getBoundingClientRect() : null;
    var floor = top && top.height > 0 ? top.top : window.innerHeight;
    if (window.visualViewport) { floor = Math.min(floor, window.visualViewport.offsetTop + window.visualViewport.height); }
    var over = list.getBoundingClientRect().bottom + 6 - floor;
    if (over > 0) { window.scrollBy(0, Math.min(over, Math.max(0, field.getBoundingClientRect().top - 6))); }
  }

  function namesOpen(field, found, words) {
    var said = namesReady(field);
    namesClose();
    var list = document.createElement('ul');
    list.className = 'rz-atlist';
    list.id = 'rz-names';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', String(words.list || ''));
    // A reply's stands in the list of the posts, which announces what comes in: its rows are no posts.
    list.setAttribute('aria-live', 'off');
    found.forEach(function (one, n) {
      var row = document.createElement('li');
      row.id = 'rz-name-' + n;
      row.setAttribute('role', 'option');
      row.setAttribute('data-rz-name', one.name);
      row.innerHTML = one.html;
      list.appendChild(row);
    });
    names.list = list;
    names.field = field;
    field.form.appendChild(list);
    field.setAttribute('aria-expanded', 'true');
    field.setAttribute('aria-controls', list.id);
    namesChoose(list.firstChild);
    said.textContent = String(words.count || '');
    namesPlace(field, list);
  }

  // The name in the place of what was typed of it, with a space; without the space, or not at all, where the box has no room.
  function namesTake(row) {
    var field = names.field, word = nameAt(field), name = '@' + row.getAttribute('data-rz-name');
    namesClose();
    if (!word) { return; }
    var before = field.value.slice(0, word.at), after = field.value.slice(word.end), most = field.maxLength > 0 ? field.maxLength : Infinity;
    var put = name + ' ', rest = after.replace(/^ /, '');
    if ((before + put + rest).length > most) { put = name; rest = after; }
    if ((before + put + rest).length > most) { return; }
    field.value = before + put + rest;
    field.setSelectionRange(before.length + put.length, before.length + put.length);
    if (field.hasAttribute('data-rz-preview')) { preview(field); }
    field.focus();
  }

  function namesAsk(field) {
    var word = nameAt(field);
    var address = feedAddress(field, 'data-rz-names');
    var token = field.form.querySelector('input[name="csrf_token"]');
    if (!word || !address || !token) { namesClose(); return; }
    var mine = ++names.asked;
    var answered = function (answer) {
      if (mine !== names.asked) { return; }
      var found = answer && Array.isArray(answer.names) ? answer.names.filter(function (one) { return one && typeof one.name === 'string' && typeof one.html === 'string'; }) : [];
      if (!found.length || document.activeElement !== field || !nameAt(field)) { namesClose(); return; }
      namesOpen(field, found, answer.words || {});
    };
    window.fetch(address.href, { method: 'POST', credentials: 'include', redirect: 'manual', cache: 'no-store',
      headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ csrf_token: token.value, names: word.typed }) })
      .then(feedAnswer).then(answered, function () { answered(null); });
  }

  // A key more or less: what no longer fits leaves the list at once, and the next question is put once the keys rest.
  function namesTyped(field) {
    var word = nameAt(field);
    if (names.timer) { clearTimeout(names.timer); names.timer = null; }
    names.asked++;
    if (!word) { namesClose(); return; }
    if (names.list && names.field === field) {
      namesOf(names.list).forEach(function (row) {
        if (row.getAttribute('data-rz-name').toLowerCase().indexOf(word.typed.toLowerCase()) !== 0) { names.list.removeChild(row); }
      });
      if (!names.list.firstChild) { namesClose(); } else if (!namesChosen()) { namesChoose(names.list.firstChild); }
    }
    names.timer = setTimeout(function () { names.timer = null; namesAsk(field); }, NAMES_WAIT);
  }

  function namesField(node) { return NAME_TYPED && window.fetch && node && node.nodeType === 1 && node.hasAttribute('data-rz-names') && node.form ? node : null; }

  document.addEventListener('focusin', function (e) { var field = namesField(e.target); if (field) { namesReady(field); } });
  document.addEventListener('focusout', function (e) { if (namesField(e.target)) { namesClose(); } });
  document.addEventListener('input', function (e) { var field = namesField(e.target); if (field) { namesReady(field); namesTyped(field); } });

  document.addEventListener('keydown', function (e) {
    if (!names.list || e.target !== names.field || e.isComposing || e.ctrlKey || e.metaKey || e.altKey) { return; }
    var rows = namesOf(names.list), chosen = namesChosen();
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      namesChoose(rows[(rows.indexOf(chosen) + (e.key === 'ArrowDown' ? 1 : rows.length - 1)) % rows.length]);
    } else if (e.key === 'Enter' || (e.key === 'Tab' && !e.shiftKey)) {
      namesTake(chosen);
    } else if (e.key === 'Escape') {
      namesClose();
    } else { return; }
    e.preventDefault();
    e.stopImmediatePropagation();
  });

  // The caret left the name by a key or a click: no list for it any more.
  ['keyup', 'click'].forEach(function (name) {
    document.addEventListener(name, function (e) { if (names.list && e.target === names.field && !nameAt(names.field)) { namesClose(); } });
  });

  // The box keeps the focus while one of the list is pressed.
  document.addEventListener('mousedown', function (e) { if (closest(e.target, '.rz-atlist')) { e.preventDefault(); } });
  document.addEventListener('click', function (e) {
    var row = names.list && closest(e.target, '.rz-atlist > li');
    if (row) { namesTake(row); }
  });

  // The chat feed (maintenance task 37): data-rz-feed on a talk's list, read in ready().
  var FEED_EVERY = 15000;
  var FEED_IDLE = 15 * 60 * 1000;
  var FEED_CLASS = /^rz-comment(?: rz-comment-(?:game|own))? rz-post$/;
  var lastActivity = Date.now();
  ['keydown', 'click', 'touchstart'].forEach(function (name) {
    document.addEventListener(name, function () { lastActivity = Date.now(); }, { capture: true, passive: true });
  });

  // The feed's address, only when it is chatfeed.php on this page's own origin.
  function feedAddress(list, name) {
    var url;
    try { url = new URL(list.getAttribute(name) || '', window.location.href); } catch (err) { return null; }
    if (url.origin !== window.location.origin || !/\/chatfeed\.php$/.test(url.pathname)) { return null; }
    return url;
  }

  // An answer of chatfeed.php: the JSON of a 200, or null for any other.
  function feedAnswer(response) {
    var type = response.headers.get('Content-Type') || '';
    if (response.type === 'opaqueredirect' || response.status !== 200 || !/^application\/json\b/.test(type)) { return null; }
    return response.json();
  }

  function isPost(item) { return item.classList.contains('rz-post'); }

  function postNumber(item) { return Number(String(item.id).replace('rz-line-', '')); }

  // A post the player is busy with: a reply is being written, the dots are open, or a heart is on its way.
  function busyPost(item) { return !!item.querySelector('details.rz-post-reply[open], details.rz-post-more[open], [data-rz-sending]'); }

  // Markup of a 200 JSON answer, in an element that stands on no page yet.
  function parsed(html) {
    var holder = document.createElement('div');
    holder.innerHTML = html;
    return holder;
  }

  // Makes one part of a post as another is, changing only what differs, so that the focus stays where it is. A reply that stands there already
  // stays as the page wrote it, its name still a link, but for its buttons.
  function renew(now, then) {
    Array.prototype.slice.call(now.attributes).forEach(function (old) { if (!then.hasAttribute(old.name)) { now.removeAttribute(old.name); } });
    Array.prototype.forEach.call(then.attributes, function (fresh) { if (now.getAttribute(fresh.name) !== fresh.value) { now.setAttribute(fresh.name, fresh.value); } });
    var here = now.firstChild;
    Array.prototype.slice.call(then.childNodes).forEach(function (fresh) {
      if (fresh.id) {
        var same = Array.prototype.filter.call(now.children, function (child) { return child.id === fresh.id; })[0];
        while (same && here && here !== same) { var gone = here; here = here.nextSibling; now.removeChild(gone); }
      }
      if (!here || here.nodeName !== fresh.nodeName || (here.id || '') !== (fresh.id || '')) { now.insertBefore(fresh, here); return; }
      if (here.nodeType !== 1) { if (here.nodeValue !== fresh.nodeValue) { here.nodeValue = fresh.nodeValue; } }
      else if (fresh.id.indexOf('rz-line-') === 0) {
        var acts = here.querySelector('.rz-post-acts');
        var made = fresh.querySelector('.rz-post-acts');
        if (acts && made) { renew(acts, made); }
      } else { renew(here, fresh); }
      here = here.nextSibling;
    });
    while (here) { var rest = here; here = here.nextSibling; now.removeChild(rest); }
  }

  // What stands under a post's words, as an answer has it.
  function renewPost(item, html) {
    var acts = item.querySelector('.rz-post-acts');
    var made = parsed(html).firstElementChild;
    if (acts && made && made.classList.contains('rz-post-acts')) { renew(acts, made); }
  }

  // How old a comment is, as the page says it (resurrection_ago(), lib/datetime.php): one number, rounded down.
  function ago(seconds, word) {
    if (seconds < 60) { return word('now'); }
    if (seconds < 3600) { return Math.floor(seconds / 60) + word('m'); }
    if (seconds < 86400) { return Math.floor(seconds / 3600) + word('h'); }
    return Math.floor(seconds / 86400) + word('d');
  }

  // A question of a list's: a place's is a GET, and the feed's (maintenance task 97) and a player's page's (task 98) a POST with the form token, so that no address
  // names a post.
  function question(list, address, asks) {
    var options = { credentials: 'include', redirect: 'manual', cache: 'no-store', headers: { 'Accept': 'application/json' } };
    var url = new URL(address.href);
    var tab = list.getAttribute('data-rz-feed-tab');
    if (tab) {
      var token = document.querySelector('form.rz-press input[name="csrf_token"]');
      options.method = 'POST';
      options.body = new URLSearchParams({ csrf_token: token ? token.value : '', feed: tab, page: list.getAttribute('data-rz-feed-page') || '1' });
      ['player', 'from'].forEach(function (name) { var value = list.getAttribute('data-rz-feed-' + name); if (value) { options.body.set(name, value); } });
      Object.keys(asks).forEach(function (name) { options.body.set(name, asks[name]); });
    } else {
      options.method = 'GET';
      Object.keys(asks).forEach(function (name) { url.searchParams.set(name, asks[name]); });
    }
    return window.fetch(url.href, options);
  }

  // What the page was told a post is like, by its number: the next question sends it, and one that is still so is left out of the answer. With a number and
  // its word that one is kept anew.
  function heard(list, id, told) {
    var all = {};
    (list.getAttribute('data-rz-feed-told') || '').split(',').forEach(function (one) { var parts = one.split(':'); if (parts[1]) { all[parts[0]] = parts[1]; } });
    if (id === undefined) { return all; }
    if (typeof told === 'string' && /^[a-f0-9]{1,12}$/.test(told)) { all[id] = told; } else { delete all[id]; }
    list.setAttribute('data-rz-feed-told', Object.keys(all).map(function (one) { return one + ':' + all[one]; }).join(','));
    return all;
  }

  function startFeed(list) {
    var address = feedAddress(list, 'data-rz-feed');
    var after = Number(list.getAttribute('data-rz-feed-after'));
    var limit = Number(list.getAttribute('data-rz-feed-limit'));
    if (!address || !window.fetch || !(after >= 0) || !(limit >= 1)) { return; }
    var word = function (name) { return list.getAttribute('data-rz-ago-' + name) || ''; };
    var timer = null;
    var busy = false;
    var stopped = false;
    list.setAttribute('aria-live', 'polite');
    list.setAttribute('aria-relevant', 'additions');

    function stop() {
      stopped = true;
      if (timer) { clearTimeout(timer); timer = null; }
    }

    function later(delay) {
      if (timer) { clearTimeout(timer); }
      timer = setTimeout(function () { timer = null; ask(); }, delay);
    }

    function posts() { return Array.prototype.filter.call(list.children, isPost); }

    // A line of the page's own, with Refresh beside it, before what stands at the given place.
    function say(words, before) {
      var line = document.createElement('p');
      line.className = 'rz-comment-waiting';
      line.appendChild(document.createTextNode(words + ' '));
      var refresh = list.getAttribute('data-rz-feed-refresh');
      if (refresh) {
        var link = document.createElement('a');
        link.className = 'button';
        link.href = refresh;
        link.textContent = list.getAttribute('data-rz-feed-refresh-word');
        line.appendChild(link);
      }
      list.parentNode.insertBefore(line, before);
      return line;
    }

    function waiting() {
      stop();
      say('New messages are waiting.', list.nextSibling);
    }

    // Stopped for good: a while without a key, a click or a touch, a refusal, or no network. The page says so over the posts.
    function ended() {
      if (stopped) { return; }
      stop();
      var words = list.getAttribute('data-rz-feed-stopped');
      if (words) { say(words, list).setAttribute('role', 'status'); }
    }

    // The new posts on top, and the oldest off the other end.
    function add(rows) {
      for (var i = 0; i < rows.length; i++) {
        var row = rows[i];
        if (!row || typeof row.id !== 'number' || !(row.id > after) || typeof row.html !== 'string'
            || typeof row['class'] !== 'string' || !FEED_CLASS.test(row['class'])) { continue; }
        var item = document.createElement('li');
        item.className = row['class'];
        item.id = 'rz-line-' + row.id;
        item.innerHTML = row.html;
        heard(list, row.id, row.told);
        list.insertBefore(item, list.firstChild);
        after = row.id;
      }
      var shown = posts();
      for (var last = shown.length - 1; last >= limit; last--) { if (!busyPost(shown[last])) { list.removeChild(shown[last]); } }
    }

    // The posts that stood there, as they are now.
    function renewAll(standing, gone) {
      posts().forEach(function (item) {
        if (busyPost(item)) { return; }
        var id = postNumber(item);
        if (gone.indexOf(id) !== -1) { list.removeChild(item); return; }
        standing.forEach(function (post) { if (post && post.id === id && typeof post.html === 'string') { renewPost(item, post.html); heard(list, id, post.told); } });
      });
    }

    // The line between new and old stands between the two, or not at all.
    function line() {
      var since = list.querySelector('li.rz-comment-since');
      if (since && (!since.nextElementSibling || !since.previousElementSibling)) { list.removeChild(since); }
    }

    // Every age in the list, by the server's time: only the text that is there changes.
    function times(now) {
      if (!list.hasAttribute('data-rz-ago-now') || typeof now !== 'number') { return; }
      Array.prototype.forEach.call(list.querySelectorAll('time.rz-comment-time'), function (time) {
        var then = Date.parse(time.getAttribute('datetime')) / 1000;
        var text = time.firstChild;
        if (isNaN(then) || !text || text.nodeType !== Node.TEXT_NODE) { return; }
        var says = ago(now - then, word);
        if (text.nodeValue !== says) { text.nodeValue = says; }
      });
    }

    function answered(response) {
      if (stopped) { return; }
      if (response.status === 429) {
        var wait = parseInt(response.headers.get('Retry-After') || '', 10);
        if (wait >= 0) { later(Math.max(wait, 1) * 1000); } else { ended(); }
        return;
      }
      var body = feedAnswer(response);
      if (!body) { ended(); return; }
      body.then(function (answer) {
        if (stopped) { return; }
        if (!answer || !Array.isArray(answer.rows) || !Array.isArray(answer.posts) || !Array.isArray(answer.gone) || typeof answer.more !== 'boolean') { ended(); return; }
        renewAll(answer.posts, answer.gone);
        if (answer.more) { line(); times(answer.now); waiting(); return; }
        add(answer.rows);
        line();
        times(answer.now);
        if (!document.hidden) { later(FEED_EVERY); }
      }, ended);
    }

    function ask() {
      if (stopped || busy || document.hidden) { return; }
      if (Date.now() - lastActivity > FEED_IDLE) { ended(); return; }
      var asks = { after: String(after) };
      var shown = posts();
      if (shown.length) {
        asks.posts = shown.map(postNumber).join(',');
        var told = heard(list);
        asks.told = shown.map(function (item) { return told[postNumber(item)] || ''; }).join(',');
      }
      var open = shown.filter(function (item) { return item.querySelector('.rz-post-replies[data-rz-all]'); });
      if (open.length) { asks.open = open.map(postNumber).join(','); }
      busy = true;
      question(list, address, asks)
        .then(function (response) { busy = false; answered(response); },
          function () { busy = false; ended(); });
    }

    document.addEventListener('visibilitychange', function () {
      if (stopped) { return; }
      if (timer) { clearTimeout(timer); timer = null; }
      if (!document.hidden && !busy) { ask(); }
    });
    if (!document.hidden) { later(FEED_EVERY); }
  }

  // A heart pressed: it changes in place once the server has said how it is, or the form is sent.
  function pressHeart(button, address) {
    var token = button.form && button.form.querySelector('input[name="csrf_token"]');
    if (!token || button.hasAttribute('data-rz-sending')) { return !!token; }
    var id = button.value.split(':')[1];
    var failed = function () {
      button.removeAttribute('data-rz-sending');
      button.setAttribute('data-rz-plain', '');
      button.click();
    };
    button.setAttribute('data-rz-sending', '');
    window.fetch(address.href, { method: 'POST', credentials: 'include', redirect: 'manual', cache: 'no-store',
      headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ csrf_token: token.value, press: button.value }) })
      .then(feedAnswer).then(function (answer) {
        if (!answer || typeof answer.liked !== 'boolean' || typeof answer.likes !== 'number') { failed(); return; }
        button.removeAttribute('data-rz-sending');
        button.value = (answer.liked ? 'unlike:' : 'like:') + id;
        button.classList.toggle('rz-liked', answer.liked);
        button.setAttribute('aria-pressed', String(answer.liked));
        var words = button.querySelectorAll('span');
        words[0].hidden = answer.likes === 0;
        words[1].textContent = answer.likes === 0 ? button.getAttribute('data-rz-word') : String(answer.likes).replace(/\B(?=(\d{3})+$)/g, ',');
      }, failed);
    return true;
  }

  // "See All" pressed: every reply under its post, or the link is followed; in the feed it is a button, and its form is sent.
  function seeAll(link, address, list) {
    var item = closest(link, '.rz-post');
    var failed = function () {
      if (link.href) { window.location.href = link.href; return; }
      link.setAttribute('data-rz-plain', '');
      link.click();
    };
    question(list, address, { all: link.getAttribute('data-rz-post') })
      .then(feedAnswer).then(function (answer) {
        if (!answer || typeof answer.html !== 'string') { failed(); return; }
        var first = item.querySelectorAll('.rz-post-replies > .rz-comment').length;
        renewPost(item, answer.html);
        heard(list, postNumber(item), answer.told);
        // The link is gone: the first of the replies that came has the focus in its place.
        var next = item.querySelectorAll('.rz-post-replies > .rz-comment')[first];
        if (next) { next.tabIndex = -1; next.focus({ preventScroll: true }); }
      }, failed);
  }

  function closeMenus(but) {
    each('details.rz-post-more[open]', function (menu) { if (menu !== but) { menu.open = false; } });
  }

  // A line that opens on the box that asks why (details.rz-modopen): what it opens with has the focus, the first part to tick or the reason.
  document.addEventListener('toggle', function (e) {
    var line = e.target;
    if (!line.open || !line.matches || !line.matches('details.rz-modopen') || line.contains(document.activeElement) && document.activeElement !== line.querySelector('summary')) { return; }
    var field = line.querySelector('.rz-modtick input, input[name="why"]');
    if (field) { field.focus({ preventScroll: true }); }
  }, true);

  document.addEventListener('click', function (e) {
    closeMenus(closest(e.target, 'details.rz-post-more'));
    var shut = closest(e.target, '[data-rz-shut]');
    var line = shut && !e.ctrlKey && !e.metaKey && !e.shiftKey && closest(shut, 'details.rz-modopen');
    if (line) { e.preventDefault(); line.open = false; line.querySelector('summary').focus(); return; }
    var box = closest(e.target, '.rz-post-reply > summary');
    if (box && !box.parentNode.open) {
      // Once it is open, the box has the focus.
      setTimeout(function () { var field = box.parentNode.querySelector('input[type="text"]'); if (box.parentNode.open && field) { field.focus(); } }, 0);
    }
    var list = closest(e.target, 'ul.rz-posts[data-rz-talk]');
    var address = list && window.fetch ? feedAddress(list, 'data-rz-talk') : null;
    if (!address) { return; }
    var heart = closest(e.target, 'button.rz-post-act[name="press"]');
    if (heart && !heart.hasAttribute('data-rz-plain') && pressHeart(heart, address)) { e.preventDefault(); return; }
    var link = closest(e.target, '.rz-post-all');
    if (link && !link.hasAttribute('data-rz-plain') && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); seeAll(link, address, list); }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    var open = document.querySelector('details.rz-post-more[open]');
    if (!open) { return; }
    closeMenus(null);
    open.querySelector('summary').focus();
  });

  function ready() {
    each('ul.rz-posts[data-rz-feed]', startFeed);

    each('[data-rz-scripted]', function (part) { part.hidden = false; });

    each('form[data-rz-points-left]', function (form) {
      var counter = byId(form.getAttribute('data-rz-points-target'));
      var said = function (name, number) {
        return String(form.getAttribute('data-rz-points-' + name) || '').replace('%s', String(number));
      };
      var update = function () {
        var left = Number(form.getAttribute('data-rz-points-left')) || 0;
        Array.prototype.forEach.call(form.querySelectorAll('input[type=number]'), function (input) {
          left -= Number(input.value) || 0;
        });
        if (counter) { counter.textContent = left > 0 ? said('text', left) : (left === 0 ? said('done', 0) : said('over', -left)); }
      };
      form.addEventListener('input', update);
      form.addEventListener('reset', function () { setTimeout(update, 0); });
      update();
    });

    each('button[data-rz-copy]', function (button) { button.hidden = false; });

    each('[data-rz-focus]', function (marker) {
      var field = byId(marker.getAttribute('data-rz-focus'));
      if (field && field.focus) { field.focus(); }
    });

    if (document.querySelector('[data-rz-close-window]')) { window.close(); }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ready);
  } else {
    ready();
  }
}());
