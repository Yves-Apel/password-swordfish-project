/*
 * Password Swordfish Project – page behaviour
 *
 * Small progressive enhancements. Every page works without JavaScript
 * except where noted (generator, copying, reading tokens from links).
 * No inline scripts: all behaviour is attached through data attributes.
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
(function () {
  'use strict';

  var doc = document;

  function $(sel, root) { return (root || doc).querySelector(sel); }
  function $all(sel, root) { return Array.prototype.slice.call((root || doc).querySelectorAll(sel)); }

  function csrf() {
    var meta = $('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  function text(key) {
    var holder = doc.body;
    return (holder && holder.getAttribute('data-t-' + key)) || key;
  }

  // --------------------------------------------------------------------
  // Snackbar
  // --------------------------------------------------------------------

  var snackTimer = null;
  function snack(message) {
    var bar = $('#snackbar');
    if (!bar) {
      bar = doc.createElement('div');
      bar.id = 'snackbar';
      bar.className = 'snackbar';
      bar.setAttribute('role', 'status');
      bar.setAttribute('aria-live', 'polite');
      doc.body.appendChild(bar);
    }
    bar.textContent = message;
    bar.classList.add('is-visible');
    clearTimeout(snackTimer);
    snackTimer = setTimeout(function () { bar.classList.remove('is-visible'); }, 2600);
  }

  // --------------------------------------------------------------------
  // Clipboard
  // --------------------------------------------------------------------

  function copy(value) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(value);
    }
    return new Promise(function (resolve, reject) {
      var area = doc.createElement('textarea');
      area.value = value;
      area.setAttribute('readonly', '');
      area.className = 'visually-hidden';
      doc.body.appendChild(area);
      area.select();
      var ok = false;
      try { ok = doc.execCommand('copy'); } catch (e) { ok = false; }
      doc.body.removeChild(area);
      ok ? resolve() : reject(new Error('copy failed'));
    });
  }

  function download(filename, content) {
    var blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
    var url = URL.createObjectURL(blob);
    var a = doc.createElement('a');
    a.href = url;
    a.download = filename;
    doc.body.appendChild(a);
    a.click();
    doc.body.removeChild(a);
    setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  }

  function getJson(url) {
    return fetch(url, {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf() }
    }).then(function (r) {
      if (!r.ok) { throw new Error('HTTP ' + r.status); }
      return r.json();
    });
  }

  function postJson(url, data) {
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
      body: JSON.stringify(data)
    }).then(function (r) {
      if (!r.ok) { throw new Error('HTTP ' + r.status); }
      return r.json();
    });
  }

  // --------------------------------------------------------------------
  // Confirmation dialog (native <dialog>, see layout/templates.php)
  // confirmDialog({ message, checkbox, ok }) resolves to true or false.
  // With a checkbox, the OK button stays disabled until it is ticked.
  // With input: { label, expected }, it stays disabled until the typed
  // value matches (case-insensitive). danger: true colours OK red.
  // --------------------------------------------------------------------

  function confirmDialog(opts) {
    var dialog = $('#psp-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') {
      return Promise.resolve(window.confirm(opts.message));
    }
    var ok = $('#psp-dialog-ok');
    var box = $('#psp-dialog-checkbox');
    var check = $('#psp-dialog-check');
    $('#psp-dialog-text').textContent = opts.message;
    $('#psp-dialog-cancel').textContent = text('dialog-cancel');
    ok.textContent = opts.ok || 'OK';
    box.checked = false;
    check.hidden = !opts.checkbox;
    $('#psp-dialog-check-text').textContent = opts.checkbox || '';
    var field = $('#psp-dialog-field');
    var input = $('#psp-dialog-input');
    field.hidden = !opts.input;
    input.value = '';
    input.placeholder = opts.input ? opts.input.expected : '';
    $('#psp-dialog-input-label').textContent = opts.input ? opts.input.label : '';
    ok.classList.toggle('btn-danger', !!opts.danger);
    var update = function () {
      var good = true;
      if (opts.checkbox) { good = good && box.checked; }
      if (opts.input) { good = good && input.value.trim().toLowerCase() === opts.input.expected.toLowerCase(); }
      ok.disabled = !good;
    };
    box.onchange = update;
    input.oninput = update;
    update();
    return new Promise(function (resolve) {
      dialog.onclose = function () { resolve(dialog.returnValue === 'ok'); };
      dialog.returnValue = '';
      dialog.showModal();
      (opts.input ? input : (opts.checkbox ? box : ok)).focus();
    });
  }

  // Expose helpers for page scripts (generator page).
  window.PspApp = { snack: snack, copy: copy, download: download, postJson: postJson, text: text, confirm: confirmDialog };

  // Pages that show a recovery key or emergency codes: ask before leaving.
  doc.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-confirm-secrets]');
    if (!link) { return; }
    event.preventDefault();
    var kind = link.getAttribute('data-confirm-secrets') || 'both';
    confirmDialog({
      message: text('secrets-question-' + kind),
      checkbox: text('secrets-checkbox-' + kind),
      ok: text('secrets-continue')
    }).then(function (confirmed) {
      if (confirmed) { window.location.href = link.href; }
    });
  });

  // Delete with typed confirmation (user list). Without JavaScript the
  // link opens a confirmation page instead.
  doc.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-confirm-delete]');
    var form = $('#delete-user-form');
    if (!link || !form) { return; }
    event.preventDefault();
    var expected = link.getAttribute('data-expected');
    confirmDialog({
      message: link.getAttribute('data-message'),
      input: { label: text('delete-input-label'), expected: expected },
      ok: text('delete'),
      danger: true
    }).then(function (confirmed) {
      if (!confirmed) { return; }
      form.action = link.getAttribute('data-confirm-delete');
      form.elements.confirm_email.value = expected;
      form.submit();
    });
  });

  // The bookmark button on /bookmarks is meant to be dragged to the
  // bookmarks bar. A plain click would only use up a generation, so it
  // shows a hint instead ("Try it" next to it opens the link).
  doc.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-bookmark-drag]');
    if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey) { return; }
    event.preventDefault();
    snack(text('bookmark-drag-hint'));
  });

  // --------------------------------------------------------------------
  // Inline confirmations: <details><summary>…</summary><form class="confirm-box">
  // With JavaScript the question opens in the dialog instead of unfolding
  // inside the row, so lists keep their layout. Without JavaScript the
  // <details> element still works (see .confirm-box in app.css).
  // --------------------------------------------------------------------

  doc.addEventListener('click', function (event) {
    var summary = event.target.closest('summary');
    if (!summary) { return; }
    var details = summary.parentElement;
    var form = details && details.tagName === 'DETAILS' ? details.querySelector(':scope > form.confirm-box') : null;
    // Forms with more fields (password, checkbox) unfold in place.
    if (!form || form.hasAttribute('data-inline')) { return; }
    event.preventDefault();
    var button = form.querySelector('button[type="submit"]');
    var message = $all('p', form).map(function (p) { return p.textContent.trim(); }).join('\n\n');
    // A typed confirmation (e.g. "delete") moves into the dialog.
    var word = form.querySelector('input[data-confirm-word]');
    confirmDialog({
      message: message,
      ok: button ? button.textContent.trim() : 'OK',
      danger: !!(button && button.classList.contains('btn-danger')),
      input: word ? { label: word.getAttribute('data-confirm-label') || '', expected: word.getAttribute('data-confirm-word') } : null
    }).then(function (confirmed) {
      if (!confirmed) { return; }
      if (word) { word.value = word.getAttribute('data-confirm-word'); }
      if (typeof form.requestSubmit === 'function') { form.requestSubmit(button || undefined); } else { form.submit(); }
    });
  });

  // A <select data-confirm-target="#p"> puts the data-confirm text of the
  // chosen option into that paragraph (used as the dialog question).
  function syncConfirmSelect(select) {
    var target = $(select.getAttribute('data-confirm-target'));
    var option = select.options[select.selectedIndex];
    if (target && option && option.getAttribute('data-confirm')) {
      target.textContent = option.getAttribute('data-confirm');
    }
  }
  $all('select[data-confirm-target]').forEach(syncConfirmSelect);
  doc.addEventListener('change', function (event) {
    if (event.target.matches && event.target.matches('select[data-confirm-target]')) {
      syncConfirmSelect(event.target);
    }
  });

  // --------------------------------------------------------------------
  // History: select several entries and delete them together.
  // Without JavaScript the checkboxes still work with the
  // "Delete selected" button; only the counter and "All on this page"
  // need JavaScript.
  // --------------------------------------------------------------------

  (function () {
    var items = $all('input[data-bulk-item]');
    var all = $('input[data-bulk-all]');
    if (!items.length || !all) { return; }
    var counter = $('[data-bulk-count]');
    var remove = $('[data-bulk-delete]');
    var question = $('[data-bulk-confirm]');
    all.closest('label').hidden = false;

    function plural(el, count) {
      var tpl = el.getAttribute(count === 1 ? 'data-one' : 'data-many') || '';
      return tpl.replace(':count', String(count));
    }
    function update() {
      var count = items.filter(function (box) { return box.checked; }).length;
      items.forEach(function (box) {
        var li = box.closest('li');
        if (li) { li.classList.toggle('is-selected', box.checked); }
      });
      all.checked = count > 0 && count === items.length;
      all.indeterminate = count > 0 && count < items.length;
      counter.hidden = count === 0;
      counter.textContent = count ? plural(counter, count) : '';
      remove.hidden = count === 0;
      if (count) { question.textContent = plural(question, count); }
    }
    all.addEventListener('change', function () {
      items.forEach(function (box) { box.checked = all.checked; });
      update();
    });
    items.forEach(function (box) { box.addEventListener('change', update); });
    update();
  })();

  // --------------------------------------------------------------------
  // Local time: <time datetime="…" data-local-time>
  // --------------------------------------------------------------------

  $all('time[data-local-time]').forEach(function (el) {
    var date = new Date(el.getAttribute('datetime'));
    if (!isNaN(date.getTime())) {
      el.textContent = date.toLocaleString(doc.documentElement.lang || undefined, {
        dateStyle: 'medium', timeStyle: 'short'
      });
    }
  });

  // --------------------------------------------------------------------
  // Copy static text: <button data-copy-text="…"> or data-copy-target="#id"
  // --------------------------------------------------------------------

  doc.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-copy-text], [data-copy-target]');
    if (!btn) { return; }
    var value = btn.getAttribute('data-copy-text');
    if (value === null) {
      var target = $(btn.getAttribute('data-copy-target'));
      value = target ? (target.tagName === 'TEXTAREA' || target.tagName === 'INPUT' ? target.value : target.textContent) : '';
    }
    copy(value.trim()).then(function () { snack(text('copied')); }, function () { snack(text('copy-failed')); });
  });

  // --------------------------------------------------------------------
  // History: reveal and copy encrypted entries on demand
  // <button data-reveal="URL" data-target="#id"> / <button data-copy-url="URL">
  // --------------------------------------------------------------------

  doc.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-reveal]');
    if (!btn) { return; }
    var target = $(btn.getAttribute('data-target'));
    if (!target) { return; }
    if (btn.getAttribute('aria-pressed') === 'true') {
      target.textContent = '••••••••••••';
      btn.setAttribute('aria-pressed', 'false');
      return;
    }
    getJson(btn.getAttribute('data-reveal')).then(function (data) {
      target.textContent = data.password;
      btn.setAttribute('aria-pressed', 'true');
      var note = $(btn.getAttribute('data-note-target') || '#none');
      if (note && data.note) { note.value = data.note; }
    }, function () { snack(text('load-failed')); });
  });

  doc.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-copy-url]');
    if (!btn) { return; }
    getJson(btn.getAttribute('data-copy-url')).then(function (data) {
      return copy(data.password);
    }).then(function () { snack(text('copied')); }, function () { snack(text('copy-failed')); });
  });

  // --------------------------------------------------------------------
  // History: whole requests (several passwords)
  // <li data-batch="URL"> wraps one request; the API returns all items.
  // --------------------------------------------------------------------

  var MASK = '••••••••••••';

  function batchPasswords(url) {
    return getJson(url).then(function (data) {
      return data.items.map(function (item) { return item.password; });
    });
  }

  doc.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-batch-copy]');
    if (!btn) { return; }
    batchPasswords(btn.getAttribute('data-batch-copy')).then(function (list) {
      return copy(list.join('\n'));
    }).then(function () { snack(text('copied')); }, function () { snack(text('copy-failed')); });
  });

  doc.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-batch-download]');
    if (!btn) { return; }
    batchPasswords(btn.getAttribute('data-batch-download')).then(function (list) {
      download(btn.getAttribute('data-filename') || 'passwords.txt', list.join('\n') + '\n');
    }, function () { snack(text('load-failed')); });
  });

  // Shows (or hides) every password on the page. One request per entry.
  function setRevealed(btn, target, value) {
    target.textContent = value === null ? MASK : value;
    btn.setAttribute('aria-pressed', value === null ? 'false' : 'true');
  }

  function revealAll(show) {
    var rows = $all('li[data-batch]');
    if (!show) {
      $all('[data-reveal][aria-pressed="true"]').forEach(function (btn) {
        var target = $(btn.getAttribute('data-target'));
        if (target) { setRevealed(btn, target, null); }
      });
      return Promise.resolve(true);
    }
    return Promise.all(rows.map(function (row) {
      return getJson(row.getAttribute('data-batch')).then(function (data) {
        data.items.forEach(function (item) {
          var target = $('#secret-' + item.id, row);
          var btn = $('[data-target="#secret-' + item.id + '"]', row);
          if (target && btn) { setRevealed(btn, target, item.password); }
          var note = $('#note-' + item.id, row);
          if (note && item.note) { note.value = item.note; }
        });
      });
    })).then(function () { return true; }, function () { snack(text('load-failed')); return false; });
  }

  // Bookmarks: show the link of a saved bookmark again (copy or drag it to
  // the bookmark bar, e.g. on another computer). Fetched only on request.
  doc.addEventListener('click', function (event) {
    var btn = event.target.closest('button[data-bookmark-link]');
    if (!btn) { return; }
    btn.disabled = true;
    postJson(btn.getAttribute('data-bookmark-link'), {}).then(function (data) {
      var box = btn.parentNode;
      var idBytes = new Uint32Array(2);
      window.crypto.getRandomValues(idBytes);
      var id = 'bm-url-' + idBytes[0].toString(36) + idBytes[1].toString(36);
      box.innerHTML = '';
      var row = doc.createElement('div'); row.className = 'row nowrap';
      var input = doc.createElement('input'); input.type = 'text'; input.readOnly = true; input.className = 'mono'; input.id = id; input.value = data.url;
      var copyBtn = doc.createElement('button'); copyBtn.type = 'button'; copyBtn.className = 'btn btn-outline';
      copyBtn.setAttribute('data-copy-target', '#' + id); copyBtn.textContent = text('copy');
      row.appendChild(input); row.appendChild(copyBtn);
      var drag = doc.createElement('a'); drag.className = 'bm-drag'; drag.href = data.url; drag.draggable = true;
      drag.setAttribute('data-bookmark-drag', ''); drag.title = text('bookmark-drag-title');
      var icon = btn.closest('.bm-card') && btn.closest('.bm-card').querySelector('.bm-icon svg');
      if (icon) { drag.appendChild(icon.cloneNode(true)); }
      var label = doc.createElement('span'); label.textContent = data.name; drag.appendChild(label);
      var hint = doc.createElement('p'); hint.className = 'small muted'; hint.textContent = text('bookmark-link-hint');
      box.appendChild(hint); box.appendChild(row); box.appendChild(drag);
    }).catch(function (err) {
      btn.disabled = false;
      snack(err && err.message === 'HTTP 404' ? text('bookmark-link-unavailable') : text('load-failed'));
    });
  });

  // History: mark a password as used without reloading the page, so open
  // groups and shown passwords stay as they are. The cleanup box is
  // refreshed from the server, because its numbers change.
  doc.addEventListener('submit', function (event) {
    var form = event.target.closest('form[data-used-form]');
    if (!form || !window.fetch) { return; }
    event.preventDefault();
    var button = $('button', form);
    var field = $('input[name="used"]', form);
    button.disabled = true;
    fetch(form.action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' },
      body: new FormData(form)
    }).then(function (r) {
      if (!r.ok) { throw new Error('HTTP ' + r.status); }
      return r.json();
    }).then(function (data) {
      var used = data.used === true;
      field.value = used ? '0' : '1';
      button.classList.toggle('is-on', used);
      button.setAttribute('aria-pressed', used ? 'true' : 'false');
      var row = form.closest('.history-item');
      if (row) { row.classList.toggle('is-used', used); }
      var cleanup = $('#history-cleanup');
      if (cleanup) {
        fetch(location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
          var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('history-cleanup');
          if (fresh) { cleanup.replaceWith(fresh); }
        });
      }
    }).catch(function () {
      snack(text('load-failed'));
    }).then(function () { button.disabled = false; });
  });

  var revealAllBtn = $('#history-reveal-all');
  if (revealAllBtn) {
    var setAllLabel = function (shown) {
      revealAllBtn.setAttribute('aria-pressed', shown ? 'true' : 'false');
      $('span', revealAllBtn).textContent = revealAllBtn.getAttribute(shown ? 'data-label-hide' : 'data-label-show');
    };
    revealAllBtn.addEventListener('click', function () {
      var show = revealAllBtn.getAttribute('aria-pressed') !== 'true';
      revealAll(show).then(function (ok) { if (ok) { setAllLabel(show); } });
    });
    if (revealAllBtn.getAttribute('data-auto') === '1') {
      revealAll(true).then(function (ok) { if (ok) { setAllLabel(true); } });
    }
  }

  // --------------------------------------------------------------------
  // Secrets page: download as text file, print
  // --------------------------------------------------------------------

  doc.addEventListener('click', function (event) {
    var btn = event.target.closest('[data-download-target]');
    if (!btn) { return; }
    var target = $(btn.getAttribute('data-download-target'));
    if (target) {
      download(btn.getAttribute('data-filename') || 'password-swordfish.txt', target.textContent.trim() + '\n');
    }
  });

  doc.addEventListener('click', function (event) {
    if (event.target.closest('[data-print]')) { window.print(); }
  });

  // Hidden e-mail addresses on public pages (MailShield): the page holds
  // only numbered buttons; a click asks the server for that one address.
  $all('[data-mail-url]').forEach(function (page) {
    $all('button.mail-shield', page).forEach(function (button) {
      button.disabled = false;
      button.addEventListener('click', function () {
        button.disabled = true;
        fetch(page.getAttribute('data-mail-url'), {
          method: 'POST',
          credentials: 'omit',
          headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
          body: JSON.stringify({ i: parseInt(button.getAttribute('data-mail'), 10), lang: page.getAttribute('data-mail-lang') })
        }).then(function (r) {
          if (!r.ok) { throw new Error('HTTP ' + r.status); }
          return r.json();
        }).then(function (data) {
          var link = doc.createElement('a');
          link.href = 'mailto:' + data.target;
          link.textContent = data.address;
          button.replaceWith(link);
        }).catch(function () {
          button.textContent = page.getAttribute('data-mail-error');
        });
      });
    });
  });

  // Collapsed lists that belong in a printout open before printing.
  window.addEventListener('beforeprint', function () {
    doc.querySelectorAll('details.print-open').forEach(function (d) { d.open = true; });
  });

  // --------------------------------------------------------------------
  // Tokens from links (#t=…) go into the form field "token".
  // The part after # is never sent to the server, so tokens do not end
  // up in server logs. The address bar is cleaned afterwards.
  // --------------------------------------------------------------------

  // Guided choices: <input type="radio" data-choice-target="#id"> shows the
  // part that belongs to the checked option (without JavaScript all show).
  var choices = $all('input[data-choice-target]');
  var updateChoices = function () {
    choices.forEach(function (input) {
      var body = $(input.getAttribute('data-choice-target'));
      if (body) { body.hidden = !input.checked; }
    });
  };
  choices.forEach(function (input) { input.addEventListener('change', updateChoices); });
  if (choices.length) { updateChoices(); }

  var tokenField = $('input[data-hash-token]');
  if (tokenField) {
    var match = /[#&]t=([A-Za-z0-9_-]+)/.exec(window.location.hash);
    if (match) {
      tokenField.value = match[1];
      if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', window.location.pathname + window.location.search);
      }
    }
    var missing = $('[data-token-missing]');
    if (missing && !tokenField.value) { missing.hidden = false; }
  }

  // The language switch reloads the page with ?lang=…, which would lose a
  // token read from the link (reset, invitation, address confirmation).
  // It is passed on after "#" again, so it still never reaches the server.
  var keptToken = tokenField || $('input[data-keep-token]');
  if (keptToken) {
    $all('.lang-switch a').forEach(function (link) {
      link.addEventListener('click', function () {
        var value = keptToken.value;
        if (/^[A-Za-z0-9_-]+$/.test(value)) {
          link.setAttribute('href', link.getAttribute('href').split('#')[0] + '#t=' + value);
        }
      });
    });
  }

  // --------------------------------------------------------------------
  // Show/hide button next to every password field
  // --------------------------------------------------------------------

  var toggleTpl = $('#tpl-pw-toggle');
  if (toggleTpl && toggleTpl.content) {
    $all('input[type="password"]:not([data-no-toggle])').forEach(function (input) {
      var wrap = doc.createElement('span');
      wrap.className = 'pw-field';
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);
      var btn = toggleTpl.content.firstElementChild.cloneNode(true);
      btn.setAttribute('aria-label', text('show-password'));
      btn.setAttribute('title', text('show-password'));
      if (input.id) { btn.setAttribute('aria-controls', input.id); }
      wrap.appendChild(btn);
      btn.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', text(show ? 'hide-password' : 'show-password'));
        btn.setAttribute('title', text(show ? 'hide-password' : 'show-password'));
        btn.querySelector('.pw-toggle-show').hidden = show;
        btn.querySelector('.pw-toggle-hide').hidden = !show;
        input.focus();
      });
    });
    // Switch back to hidden before sending, so browsers do not store the
    // password in the autocomplete history of a normal text field.
    $all('form').forEach(function (form) {
      form.addEventListener('submit', function () {
        $all('.pw-field input', form).forEach(function (input) { input.type = 'password'; });
      });
    });
  }

  // --------------------------------------------------------------------
  // Radio groups that show matching blocks: <fieldset data-choice> with
  // radio buttons; elements with data-show-for="<value>" in the same form
  // are only visible for that value.
  // --------------------------------------------------------------------

  $all('[data-choice]').forEach(function (group) {
    var form = group.closest('form') || doc;
    var update = function () {
      var checked = $('input[type="radio"]:checked', group);
      var value = checked ? checked.value : '';
      $all('[data-show-for]', form).forEach(function (el) {
        el.hidden = el.getAttribute('data-show-for') !== value;
      });
    };
    group.addEventListener('change', update);
    update();
  });

  // --------------------------------------------------------------------
  // Profile forms: show only the fields of the chosen password type
  // --------------------------------------------------------------------

  $all('[data-mode-select]').forEach(function (select) {
    var form = select.form;
    var update = function () {
      $all('[data-mode-group]', form).forEach(function (group) {
        group.hidden = group.getAttribute('data-mode-group') !== select.value;
      });
    };
    select.addEventListener('change', update);
    update();
  });

  // UUID version in profile and bookmark forms: show the hint of the
  // chosen version only.
  $all('[data-uuid-select]').forEach(function (select) {
    var field = select.closest('.field');
    var update = function () {
      $all('[data-uuid-hint]', field).forEach(function (hint) {
        hint.hidden = hint.getAttribute('data-uuid-hint') !== select.value;
      });
    };
    select.addEventListener('change', update);
    update();
  });

  // --------------------------------------------------------------------
  // Number fields with minus/plus buttons (partials/stepper.php).
  // A press steps once; holding the button repeats after a short delay.
  // Each step fires "input" and "change" like typing would.
  // --------------------------------------------------------------------

  (function () {
    var timer = null;

    function step(btn) {
      var input = doc.getElementById(btn.getAttribute('data-for'));
      if (!input || input.disabled) { return false; }
      var min = parseInt(input.min, 10);
      var max = parseInt(input.max, 10);
      var value = parseInt(input.value, 10);
      if (isNaN(value)) { value = isNaN(min) ? 0 : min; }
      var next = value + parseInt(btn.getAttribute('data-step'), 10);
      if (!isNaN(min)) { next = Math.max(min, next); }
      if (!isNaN(max)) { next = Math.min(max, next); }
      if (next === value) { return false; }
      input.value = String(next);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      return true;
    }

    function stop() {
      if (timer !== null) { clearTimeout(timer); timer = null; }
    }

    doc.addEventListener('pointerdown', function (event) {
      var btn = event.target.closest('.stepper-btn');
      if (!btn || event.button !== 0) { return; }
      event.preventDefault();
      stop();
      step(btn);
      var repeat = function (delay) {
        timer = setTimeout(function () {
          // First repeat after 400 ms, then faster and faster (down to 30 ms).
          if (step(btn)) { repeat(delay >= 400 ? 150 : Math.max(30, delay * 0.85)); } else { stop(); }
        }, delay);
      };
      repeat(400);
    });
    ['pointerup', 'pointercancel', 'pointerleave', 'blur'].forEach(function (type) {
      (type === 'blur' ? window : doc).addEventListener(type, stop, true);
    });
    // Keyboard or assistive technology "click" (no pointer involved).
    doc.addEventListener('click', function (event) {
      var btn = event.target.closest('.stepper-btn');
      if (btn && event.detail === 0) { step(btn); }
    });
  }());

  // --------------------------------------------------------------------
  // Forms that must not be submitted twice (slow Argon2 hashing)
  // --------------------------------------------------------------------

  $all('form[data-once]').forEach(function (form) {
    form.addEventListener('submit', function () {
      $all('button[type="submit"]', form).forEach(function (b) { b.disabled = true; });
    });
  });
}());
