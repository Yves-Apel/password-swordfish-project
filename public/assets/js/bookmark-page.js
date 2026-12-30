/*
 * Password Swordfish Project – bookmark page (/g#k=…)
 *
 * Reads the key from the part after "#" (never sent to the server in the
 * address), asks the server for passwords with the key in a header and
 * shows them with copy buttons. The server stores every password in the
 * owner's history.
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
(function () {
  'use strict';

  var root = document.getElementById('bookmark');
  if (!root || !window.PspApp) { return; }
  var App = window.PspApp;
  var STORE = 'psp_bookmark_return';

  var els = {
    title: document.querySelector('#bm-title span'),
    loading: document.getElementById('bm-loading'),
    list: document.getElementById('bm-list'),
    actions: document.getElementById('bm-actions'),
    refresh: document.getElementById('bm-refresh'),
    copyAll: document.getElementById('bm-copy-all'),
    saved: document.getElementById('bm-saved'),
    error: document.getElementById('bm-error'),
    approve: document.getElementById('bm-approve')
  };
  var copyIcon = els.copyAll.querySelector('svg');
  var current = [];

  function keyFromHash() {
    var m = /(?:^#|&)k=([A-Za-z0-9_-]{43})(?:&|$)/.exec(window.location.hash);
    return m ? m[1] : '';
  }
  var key = keyFromHash();

  function showError(message) {
    els.loading.hidden = true;
    els.error.querySelector('p').textContent = message;
    els.error.hidden = false;
  }

  /**
   * Colours upper case, digits and symbols like the main password of the
   * generator (no innerHTML). UUIDs stay plain text.
   */
  function renderPassword(target, pw, mode) {
    var sets = window.PspGenerator ? window.PspGenerator.charsets : null;
    if (mode === 'uuid' || !sets) { target.textContent = pw; return; }
    target.textContent = '';
    for (var i = 0; i < pw.length; i++) {
      var ch = pw[i];
      var cls = sets.upper.indexOf(ch) !== -1 ? 'c-upper'
        : sets.digits.indexOf(ch) !== -1 ? 'c-digit'
        : sets.symbols.indexOf(ch) !== -1 ? 'c-symbol' : '';
      if (cls === '') {
        target.appendChild(document.createTextNode(ch));
      } else {
        var span = document.createElement('span');
        span.className = cls;
        span.textContent = ch;
        target.appendChild(span);
      }
    }
  }

  function render(data) {
    current = data.passwords;
    // Only the bookmark's own name, so a browser bookmark saved from this
    // page is named like the bookmark (see CLAUDE.md, rule 10). A bookmark
    // from before 0.8.1 renamed before its page was opened has no title
    // yet: the page keeps its general heading then.
    if (data.name) {
      els.title.textContent = data.name;
      document.title = data.name;
    }
    els.list.textContent = '';
    current.forEach(function (pw, i) {
      var li = document.createElement('li');
      var span = document.createElement('span');
      span.className = 'bm-password';
      renderPassword(span, pw, data.mode);
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-outline';
      btn.setAttribute('data-index', String(i));
      btn.appendChild(copyIcon.cloneNode(true));
      var label = document.createElement('span');
      label.textContent = App.text('copy');
      btn.appendChild(label);
      li.appendChild(span);
      li.appendChild(btn);
      els.list.appendChild(li);
    });
    els.loading.hidden = true;
    els.error.hidden = true;
    els.approve.hidden = true;
    els.list.hidden = false;
    els.actions.hidden = false;
    els.copyAll.hidden = current.length < 2;
    els.saved.textContent = data.saved;
    els.saved.hidden = false;
  }

  function load() {
    els.refresh.disabled = true;
    fetch(root.getAttribute('data-api'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Bookmark-Key': key },
      body: '{}'
    }).then(function (r) {
      return r.json().then(function (data) { return { status: r.status, data: data }; });
    }).then(function (res) {
      els.refresh.disabled = false;
      if (res.data.ok) { render(res.data); return; }
      var message = res.data.message || App.text('load-failed');
      if (res.data.error === 'limit' && res.data.until) {
        var until = new Date(res.data.until);
        var lang = document.documentElement.lang || undefined;
        var sameDay = until.toDateString() === new Date().toDateString();
        var time = sameDay
          ? until.toLocaleTimeString(lang, { hour: '2-digit', minute: '2-digit' })
          : until.toLocaleString(lang, { weekday: 'short', hour: '2-digit', minute: '2-digit' });
        message = message.replace(':time', time);
      }
      showError(message);
      if (res.data.error === 'device') {
        // Remember the key for the way back after approving this device.
        try { window.sessionStorage.setItem(STORE, key); } catch (e) { /* private mode */ }
        var link = els.approve.querySelector('a');
        link.href = root.getAttribute('data-approve');
        els.approve.hidden = false;
      }
    }, function () {
      els.refresh.disabled = false;
      showError(App.text('load-failed'));
    });
  }

  els.list.addEventListener('click', function (event) {
    var btn = event.target.closest('button[data-index]');
    if (!btn) { return; }
    App.copy(current[parseInt(btn.getAttribute('data-index'), 10)]).then(function () {
      App.snack(App.text('copied'));
    }, function () { App.snack(App.text('copy-failed')); });
  });
  els.copyAll.addEventListener('click', function () {
    App.copy(current.join('\n')).then(function () {
      App.snack(App.text('copied'));
    }, function () { App.snack(App.text('copy-failed')); });
  });
  els.refresh.addEventListener('click', load);
  // Another bookmark opened in the same tab only changes the part after #.
  window.addEventListener('hashchange', function () { window.location.reload(); });

  root.hidden = false;
  if (key === '') {
    showError(App.text('bookmark-no-key'));
    return;
  }
  load();
}());
