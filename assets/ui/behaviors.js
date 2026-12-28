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
    mouse; anywhere else, or if the window is blocked, the link is followed. The translator's tool and a host's own
    windows open so; since maintenance task 70 the mail, the Message of the day, the petition and the help do not.
  - data-rz-focus="id" (a hidden marker): the field with that id gets the focus.
  - data-rz-autosubmit: a select sends its form when it changes.
  - data-rz-ticked="Delete %s" on a form's button: how many of the form's boxes are ticked, put in the button's words, and its
    own words again with none (the staff's lists of rows, maintenance task 76). Without this file it keeps its own words.
  - data-rz-uncheck-other="id": a checkbox disables the other one while it is ticked and unticks it (the companion
    editor's fighter and defender).
  - data-rz-fill="id", data-rz-fill-value, data-rz-fill-check="id": a link writes the value into a field and ticks a
    radio button (the ban form's "Use this filter").
  - data-rz-append="id", data-rz-append-html: a link adds the markup to the end of an element (the MoTD poll's
    Add Poll Item).
  - data-rz-userinfo="id": a link loads its own XML list of names and writes them into the element (the ban list's
    and the mount editor's owners).
  - data-rz-close-window (a hidden marker): the popup closes itself (the translator tool after a save).
  - data-rz-scripted: a part that needs a script, hidden in the markup and shown when the page loads (Check All where
    letters are picked to be deleted; maintenance task 70). Until then a list of players to warn of, data-rz-mail-warnings,
    was read here; the server says it now.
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
  - data-rz-feed="chatfeed.php?section=..." on a chat's list (ul.rz-comments; maintenance task 37), with
    data-rz-feed-after (its newest comment's id) and data-rz-feed-limit (the page's size), printed only on the newest
    page of a section's list, which records the feed's grant (lib/commentary.php): while the tab is visible, every 15
    seconds, it asks that address, on this origin, for the comments after the newest, and adds each at the list's
    newest end (the bottom, as the page orders them), taking the oldest off the other end to keep the page's size, which
    counts comments, not the list's line "New since you were here". The list is announced politely (aria-live). An
    answer with "more" shows "New messages are waiting." with the pager's Refresh link instead (data-rz-refresh on that
    link), and polling stops. A 429 waits its Retry-After; any other answer (a redirect, a refusal, a network error)
    stops it, as do 15 minutes without a key press, click or touch. A hidden tab does not ask; shown again, it asks
    once. The row's markup from a 200 JSON answer is the one innerHTML this feed writes. Without this file the Refresh
    button shows new comments, as before.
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

    var append = closest(target, '[data-rz-append]');
    if (append) {
      var into = byId(append.getAttribute('data-rz-append'));
      if (into) { into.insertAdjacentHTML('beforeend', append.getAttribute('data-rz-append-html') || ''); }
      e.preventDefault();
      return;
    }

    var info = closest(target, 'a[data-rz-userinfo]');
    if (info) {
      var box = byId(info.getAttribute('data-rz-userinfo'));
      if (!box) { return; }
      e.preventDefault();
      var request = new XMLHttpRequest();
      request.onload = function () {
        var xml = request.responseXML;
        if (!xml || !xml.documentElement) { return; }
        var names = '';
        for (var x = 0; x < xml.documentElement.childNodes.length; x++) {
          var node = xml.documentElement.childNodes[x];
          if (node.nodeType !== 1) { continue; }
          names += unescape(String(node.getAttribute('name')).replace(/\+/g, ' ')) + '<br>';
        }
        box.innerHTML = names;
      };
      request.open('GET', info.href);
      request.send();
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
    if (target.type === 'checkbox') { countTicked(target.form); }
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
    var l = parseInt(data('limit'), 10) || 200;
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
      if (x !== 0) {
        if (field.maxLength !== 200) { field.maxLength = 200; }
        l = 200;
      } else {
        field.maxLength = l;
      }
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


  // The chat feed (maintenance task 37): data-rz-feed on a chat's list, read in ready().
  var FEED_EVERY = 15000;
  var FEED_IDLE = 15 * 60 * 1000;
  var FEED_CLASS = /^rz-comment(?: rz-comment-(?:game|own))?$/;
  var lastActivity = Date.now();
  ['keydown', 'click', 'touchstart'].forEach(function (name) {
    document.addEventListener(name, function () { lastActivity = Date.now(); }, { capture: true, passive: true });
  });

  // The feed's address, only when it is chatfeed.php on this page's own origin.
  function feedAddress(list) {
    var url;
    try { url = new URL(list.getAttribute('data-rz-feed') || '', window.location.href); } catch (err) { return null; }
    if (url.origin !== window.location.origin || !/\/chatfeed\.php$/.test(url.pathname)) { return null; }
    return url;
  }

  // The pager's Refresh link after the list: the page's own address, as the pager prints it.
  function refreshLink(list) {
    var links = document.querySelectorAll('nav.rz-pager > a[data-rz-refresh]');
    for (var i = 0; i < links.length; i++) {
      if (list.compareDocumentPosition(links[i]) & Node.DOCUMENT_POSITION_FOLLOWING) { return links[i]; }
    }
    return null;
  }

  // How old a comment is, as the page says it (resurrection_ago(), lib/datetime.php): one number, rounded down.
  function ago(seconds, word) {
    if (seconds < 60) { return word('now'); }
    if (seconds < 3600) { return Math.floor(seconds / 60) + word('m'); }
    if (seconds < 86400) { return Math.floor(seconds / 3600) + word('h'); }
    return Math.floor(seconds / 86400) + word('d');
  }

  function startFeed(list) {
    var address = feedAddress(list);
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

    function waiting() {
      stop();
      var line = document.createElement('p');
      line.className = 'rz-comment-waiting';
      line.appendChild(document.createTextNode('New messages are waiting. '));
      var refresh = refreshLink(list);
      if (refresh) {
        var link = document.createElement('a');
        link.className = 'button';
        link.href = refresh.getAttribute('href');
        link.textContent = refresh.textContent;
        line.appendChild(link);
      }
      list.parentNode.insertBefore(line, list.nextSibling);
    }

    function add(rows) {
      for (var i = 0; i < rows.length; i++) {
        var row = rows[i];
        if (!row || typeof row.id !== 'number' || !(row.id > after) || typeof row.html !== 'string'
            || typeof row['class'] !== 'string' || !FEED_CLASS.test(row['class'])) { continue; }
        var item = document.createElement('li');
        item.className = row['class'];
        item.innerHTML = row.html;
        list.appendChild(item);
        after = row.id;
      }
      var comments = Array.prototype.filter.call(list.children, function (item) { return item.classList.contains('rz-comment'); });
      while (comments.length > limit) { list.removeChild(comments.shift()); }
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
        if (wait >= 0) { later(Math.max(wait, 1) * 1000); } else { stop(); }
        return;
      }
      var type = response.headers.get('Content-Type') || '';
      if (response.type === 'opaqueredirect' || response.status !== 200 || !/^application\/json\b/.test(type)) { stop(); return; }
      response.json().then(function (answer) {
        if (stopped) { return; }
        if (!answer || !Array.isArray(answer.rows) || typeof answer.more !== 'boolean') { stop(); return; }
        if (answer.more) { times(answer.now); waiting(); return; }
        add(answer.rows);
        times(answer.now);
        if (!document.hidden) { later(FEED_EVERY); }
      }, stop);
    }

    function ask() {
      if (stopped || busy || document.hidden) { return; }
      if (Date.now() - lastActivity > FEED_IDLE) { stop(); return; }
      var url = new URL(address.href);
      url.searchParams.set('after', String(after));
      busy = true;
      window.fetch(url.href, { method: 'GET', credentials: 'include', redirect: 'manual', cache: 'no-store',
        headers: { 'Accept': 'application/json' } })
        .then(function (response) { busy = false; answered(response); },
          function () { busy = false; stop(); });
    }

    document.addEventListener('visibilitychange', function () {
      if (stopped) { return; }
      if (timer) { clearTimeout(timer); timer = null; }
      if (!document.hidden && !busy) { ask(); }
    });
    if (!document.hidden) { later(FEED_EVERY); }
  }

  function ready() {
    each('ul.rz-comments[data-rz-feed]', startFeed);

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
