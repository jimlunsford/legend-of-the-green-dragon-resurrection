/*
  Resurrection UI: forms (Phase 5 task 9). Replaces the inline scripts 1.1.2 printed into its forms; none of this
  file's markup carries an event handler.

  Tabs: showform() prints its sections' tab list hidden, with the first section's tab aria-selected, and every
  section shown. This script shows the list, shows only the chosen section, and keeps aria-selected, the tab order
  and showFormTabIndex in step: a hidden field the script adds to the form, as 1.1.2's script did, so a save returns
  to the same section. Click a tab, or use Left, Right, Home and End on the focused tab.
  Without the script the list stays hidden and every section stays shown, so the form still works.

  The module settings editor (lib/typed_editor.php, Phase 5 task 11) uses the same tabs, without the index field: its
  form takes only the settings it declares.

  Resize: a resizeable textarea's + and - buttons (data-rz-resize, data-rz-step) change its rows, between 4 and 49
  as 1.1.2's increase() did.

  Confirm: nothing here asks in the browser. Phase 6 task 3 moved a button's question to assets/ui/behaviors.js, and
  maintenance task 21 removed it there: an action that cannot be undone asks on a page from the server.

  Check all (Phase 5 task 11, the mail inbox): a button with data-rz-checkall ticks every checkbox of that name in its
  form, as 1.1.2's inline Check All did.

  What is changed and not saved (maintenance task 78, a group's page of Settings, lib/settings_pages.php; before, the save bar of
  maintenance task 11): a form with data-rz-changes. The words beside its save say how many boxes hold another value than the
  stored one ([data-rz-changes-said]; data-rz-stored on a box that shows a value that was not saved), and each such box's line
  says so beside its label (data-rz-unsaved). Leaving with changes asks first, by the browser's own question. Without the script
  the words stay hidden, and the save works.
*/
(function () {
  'use strict';

  function setUpTabs(list) {
    var tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
    if (tabs.length === 0) { return; }
    // A form that takes only its declared fields (the settings editors, data-rz-tabs-noindex) gets no index field.
    var index = null;
    if (!list.hasAttribute('data-rz-tabs-noindex')) {
      index = document.createElement('input');
      index.type = 'hidden';
      index.name = 'showFormTabIndex';
      list.parentNode.insertBefore(index, list.nextSibling);
    }
    var panels = tabs.map(function (tab) { return document.getElementById(tab.getAttribute('aria-controls')); });

    function select(chosen, focus) {
      tabs.forEach(function (tab, n) {
        var on = n === chosen;
        tab.setAttribute('aria-selected', on ? 'true' : 'false');
        tab.tabIndex = on ? 0 : -1;
        if (panels[n]) { panels[n].hidden = !on; }
      });
      if (index) { index.value = tabs[chosen].getAttribute('data-rz-tab'); }
      if (focus) { tabs[chosen].focus(); }
    }

    var current = 0;
    tabs.forEach(function (tab, n) {
      if (tab.getAttribute('aria-selected') === 'true') { current = n; }
      tab.addEventListener('click', function () { select(n, false); });
      tab.addEventListener('keydown', function (e) {
        var next = -1;
        if (e.key === 'ArrowRight') { next = (n + 1) % tabs.length; }
        else if (e.key === 'ArrowLeft') { next = (n - 1 + tabs.length) % tabs.length; }
        else if (e.key === 'Home') { next = 0; }
        else if (e.key === 'End') { next = tabs.length - 1; }
        if (next < 0) { return; }
        e.preventDefault();
        select(next, true);
      });
    });
    list.hidden = false;
    select(current, false);
  }

  Array.prototype.forEach.call(document.querySelectorAll('[data-rz-tabs]'), setUpTabs);

  Array.prototype.forEach.call(document.querySelectorAll('[data-rz-resize]'), function (button) {
    button.addEventListener('click', function () {
      var box = document.getElementById(button.getAttribute('data-rz-resize'));
      var step = parseInt(button.getAttribute('data-rz-step'), 10) || 0;
      if (box && box.rows + step > 3 && box.rows + step < 50) { box.rows = box.rows + step; }
    });
  });

  Array.prototype.forEach.call(document.querySelectorAll('[data-rz-checkall]'), function (button) {
    button.addEventListener('click', function () {
      var name = button.getAttribute('data-rz-checkall');
      var scope = button.form || document;
      Array.prototype.forEach.call(scope.querySelectorAll('input[type="checkbox"]'), function (box) {
        if (box.name === name) { box.checked = true; }
      });
    });
  });

  function setUpChanges(form) {
    var said = form.querySelector('[data-rz-changes-said]');
    var controls = Array.prototype.filter.call(form.elements, function (control) {
      return control.name && !control.disabled && control.type !== 'hidden' && control.type !== 'submit';
    });
    var saving = false;
    var count = 0;

    function stored(control) {
      if (control.hasAttribute('data-rz-stored')) { return control.getAttribute('data-rz-stored'); }
      if (control.tagName !== 'SELECT') { return control.defaultValue; }
      return Array.prototype.filter.call(control.options, function (option) { return option.defaultSelected; }).concat(control.options[0])[0].value;
    }
    // A box of several lines gives its lines back with other ends, and one of a single line drops them.
    function changed(control) {
      var ends = control.tagName === 'INPUT' ? '' : '\n';
      return control.value.replace(/\r\n?|\n/g, ends) !== stored(control).replace(/\r\n?|\n/g, ends);
    }

    function mark(control, on) {
      var line = control.closest('.rz-sset');
      if (!line) { return; }
      var word = line.querySelector('.rz-sunsaved');
      if (on && !word) {
        word = document.createElement('span');
        word.className = 'rz-sunsaved';
        word.textContent = form.getAttribute('data-rz-unsaved');
        line.querySelector('label').insertAdjacentElement('afterend', word);
      }
      if (!on && word) { word.remove(); }
      line.classList.toggle('rz-schanged', on);
    }

    function recount() {
      count = 0;
      controls.forEach(function (control) {
        var on = changed(control);
        if (on) { count += 1; }
        mark(control, on);
      });
      if (said) {
        said.textContent = count === 0 ? said.getAttribute('data-rz-none') : (count === 1 ? said.getAttribute('data-rz-one') : said.getAttribute('data-rz-many').replace('%s', count));
        said.hidden = false;
      }
    }

    form.addEventListener('input', recount);
    form.addEventListener('change', recount);
    form.addEventListener('submit', function () { saving = true; });
    // A page the browser kept is shown again with what was typed on it.
    window.addEventListener('pageshow', function () { saving = false; recount(); });
    window.addEventListener('beforeunload', function (event) {
      if (saving || count === 0) { return; }
      event.preventDefault();
      event.returnValue = '';
    });
    recount();
  }

  Array.prototype.forEach.call(document.querySelectorAll('form[data-rz-changes]'), setUpChanges);
}());
