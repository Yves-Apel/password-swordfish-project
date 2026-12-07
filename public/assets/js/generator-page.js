/*
 * Password Swordfish Project – generator page
 *
 * Generates passwords in the browser and stores them in the history when
 * they are copied or downloaded.
 *
 * The page shows one main password (with coloured character classes;
 * UUIDs without colours) and a scrollable list of further passwords
 * ("More passwords", 1 to 500, without colours). Copying the main password or one list entry stores
 * that single password; "Copy all" and the text download store the whole
 * list as one group.
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
(function () {
  'use strict';

  var root = document.getElementById('generator');
  if (!root || !window.PspGenerator || !window.PspApp) { return; }

  var G = window.PspGenerator;
  var App = window.PspApp;

  var els = {
    profile: document.getElementById('gen-profile'),
    output: document.getElementById('pw-output'),
    empty: document.getElementById('pw-empty'),
    list: document.getElementById('pw-list'),
    strength: document.getElementById('strength'),
    gauge: document.getElementById('gauge-value'),
    strengthLabel: document.getElementById('strength-label'),
    strengthBits: document.getElementById('strength-bits'),
    strengthTime: document.getElementById('strength-time'),
    copy: document.getElementById('gen-copy'),
    copyAll: document.getElementById('gen-copy-all'),
    download: document.getElementById('gen-download'),
    refresh: document.getElementById('gen-refresh'),
    lengthRange: document.getElementById('gen-length-range'),
    lengthNumber: document.getElementById('gen-length'),
    lower: document.getElementById('gen-lower'),
    upper: document.getElementById('gen-upper'),
    digits: document.getElementById('gen-digits'),
    symbols: document.getElementById('gen-symbols'),
    unambiguous: document.getElementById('gen-unambiguous'),
    count: document.getElementById('gen-count'),
    modeButtons: Array.prototype.slice.call(root.querySelectorAll('.segmented [data-mode]')),
    modeRandom: document.getElementById('mode-random'),
    modeMemorable: document.getElementById('mode-memorable'),
    modeUuid: document.getElementById('mode-uuid'),
    uuidButtons: Array.prototype.slice.call(root.querySelectorAll('[data-uuid-version]')),
    uuidHints: Array.prototype.slice.call(root.querySelectorAll('[data-uuid-hint]')),
    uuidUpper: document.getElementById('gen-uuid-upper'),
    moreTitle: document.getElementById('gen-more-title'),
    words: document.getElementById('gen-words'),
    separator: document.getElementById('gen-separator'),
    wordlist: document.getElementById('gen-wordlist'),
    capitalize: document.getElementById('gen-capitalize'),
    number: document.getElementById('gen-number'),
    saveForm: document.getElementById('profile-save-form'),
    reset: document.getElementById('gen-reset'),
    makeDefault: document.getElementById('gen-make-default'),
    defaultForm: document.getElementById('profile-default-form')
  };

  var profiles = JSON.parse(root.getAttribute('data-profiles') || '[]');
  var minLength = parseInt(root.getAttribute('data-min-length'), 10);
  var maxLength = parseInt(root.getAttribute('data-max-length'), 10);
  var maxCount = parseInt(root.getAttribute('data-max-count'), 10);
  var saveUrl = root.getAttribute('data-save-url');
  var defaultUrl = root.getAttribute('data-default-url');
  var wordsUrl = root.getAttribute('data-words-url');
  var userWordlist = root.getAttribute('data-wordlist');
  var mode = 'random';
  var uuidVersion = 4;
  var moreText = els.moreTitle.textContent;

  /** Word lists by language, loaded on first use. */
  var lists = {};
  var loading = {};

  function listLang(o) {
    return o.wordlist || userWordlist;
  }

  function loadList(lang) {
    if (!loading[lang]) {
      loading[lang] = fetch(wordsUrl + '&lang=' + encodeURIComponent(lang), { credentials: 'same-origin' })
        .then(function (r) {
          if (!r.ok) { throw new Error('HTTP ' + r.status); }
          return r.text();
        })
        .then(function (text) {
          lists[lang] = text.split('\n').filter(function (w) { return /^[a-z]+(-[a-z]+)*$/.test(w); });
        }, function (e) {
          delete loading[lang];
          App.snack(App.text('load-failed'));
          throw e;
        });
    }
    return loading[lang];
  }

  /**
   * Current result. Each password and the list as a whole are written to
   * the history at most once.
   */
  var current = { main: '', more: [], saved: {}, listSaved: false };

  function clamp(value, min, max, fallback) {
    var n = parseInt(value, 10);
    if (isNaN(n)) { return fallback; }
    return Math.max(min, Math.min(max, n));
  }

  /** Generator settings (shared by the main password and the list). */
  function options() {
    return {
      mode: mode,
      words: clamp(els.words.value, parseInt(els.words.min, 10), parseInt(els.words.max, 10), 5),
      separator: els.separator.value,
      capitalize: els.capitalize.checked,
      number: els.number.checked,
      wordlist: els.wordlist ? els.wordlist.value : '',
      length: clamp(els.lengthNumber.value, minLength, maxLength, 16),
      lower: els.lower.checked,
      upper: els.upper.checked,
      digits: els.digits.checked,
      symbols: els.symbols.checked,
      unambiguous: els.unambiguous.checked,
      uuid_version: uuidVersion,
      uuid_upper: els.uuidUpper.checked
    };
  }

  function moreCount() {
    return clamp(els.count.value, 1, maxCount, 5);
  }

  /** The profile currently chosen in the select field, or null. */
  function selectedProfile() {
    if (!els.profile) { return null; }
    var id = parseInt(els.profile.value, 10);
    for (var i = 0; i < profiles.length; i++) {
      if (profiles[i].id === id) { return profiles[i]; }
    }
    return null;
  }

  /**
   * Shows "Reset" when the character settings differ from the selected
   * profile, and the star when the selected profile is not the default.
   * The number of passwords in the list is not part of a profile here.
   */
  function updateProfileButtons() {
    var p = selectedProfile();
    if (!p) { return; }
    var o = options();
    var keys = o.mode === 'memorable'
      ? ['mode', 'words', 'separator', 'capitalize', 'number', 'wordlist']
      : (o.mode === 'uuid' ? ['mode', 'uuid_version', 'uuid_upper']
        : ['mode', 'length', 'lower', 'upper', 'digits', 'symbols', 'unambiguous']);
    var changed = keys.some(function (k) {
      if (k === 'uuid_version') { return o[k] !== (parseInt(p.options[k], 10) || 4); }
      if (k === 'mode' || k === 'length' || k === 'words' || k === 'separator' || k === 'wordlist') {
        return String(o[k]) !== String(p.options[k] === undefined ? '' : p.options[k]);
      }
      // Profiles saved before 0.4.0 have no "lower" key: lower case on.
      var stored = k === 'lower' && p.options[k] === undefined ? true : !!p.options[k];
      return o[k] !== stored;
    });
    els.reset.hidden = !changed;
    els.makeDefault.hidden = p.isDefault;
  }

  function setMode(m) {
    mode = m === 'memorable' || m === 'uuid' ? m : 'random';
    els.modeButtons.forEach(function (b) {
      var on = b.getAttribute('data-mode') === mode;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    els.modeRandom.hidden = mode !== 'random';
    els.modeMemorable.hidden = mode !== 'memorable';
    els.modeUuid.hidden = mode !== 'uuid';
    els.moreTitle.textContent = mode === 'uuid' ? els.moreTitle.getAttribute('data-text-uuid') : moreText;
  }

  function setUuidVersion(v) {
    v = parseInt(v, 10);
    uuidVersion = v === 1 || v === 7 ? v : 4;
    els.uuidButtons.forEach(function (b) {
      var on = parseInt(b.getAttribute('data-uuid-version'), 10) === uuidVersion;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    els.uuidHints.forEach(function (h) {
      h.hidden = parseInt(h.getAttribute('data-uuid-hint'), 10) !== uuidVersion;
    });
  }

  function apply(o) {
    setMode(o.mode);
    els.words.value = o.words || 5;
    els.separator.value = o.separator === undefined ? '-' : o.separator;
    els.capitalize.checked = o.capitalize === undefined ? true : !!o.capitalize;
    els.number.checked = o.number === undefined ? true : !!o.number;
    if (els.wordlist) { els.wordlist.value = o.wordlist || ''; }
    els.lengthNumber.value = o.length;
    els.lengthRange.value = o.length;
    els.lower.checked = o.lower === undefined ? true : !!o.lower;
    els.upper.checked = !!o.upper;
    els.digits.checked = !!o.digits;
    els.symbols.checked = !!o.symbols;
    els.unambiguous.checked = !!o.unambiguous;
    setUuidVersion(o.uuid_version);
    els.uuidUpper.checked = !!o.uuid_upper;
    updateRangeFill();
  }

  /** Lets the slider show its filled part (CSS custom property). */
  function updateRangeFill() {
    var r = els.lengthRange;
    var pct = (r.value - r.min) / (r.max - r.min) * 100;
    r.style.setProperty('--fill', pct + '%');
  }

  /**
   * Line-break chances (<wbr>) after the separators of a memorable
   * password, so long passphrases wrap between words, not inside them.
   * The copied text is unaffected.
   */
  function breakable(target, pw, colour) {
    var memorable = mode === 'memorable';
    target.classList.toggle('is-words', memorable);
    if (!memorable) { return false; }
    target.textContent = '';
    var pattern = /([^A-Za-z]+)/;
    pw.split(pattern).forEach(function (part) {
      if (part === '') { return; }
      if (pattern.test(part)) {
        appendColoured(target, part, colour);
        target.appendChild(document.createElement('wbr'));
      } else {
        appendColoured(target, part, colour);
      }
    });
    return true;
  }

  function appendColoured(target, text, colour) {
    if (!colour) { target.appendChild(document.createTextNode(text)); return; }
    for (var i = 0; i < text.length; i++) {
      var cls = classOf(text[i]);
      if (cls === '') {
        target.appendChild(document.createTextNode(text[i]));
      } else {
        var span = document.createElement('span');
        span.className = cls;
        span.textContent = text[i];
        target.appendChild(span);
      }
    }
  }

  function classOf(ch) {
    if (G.charsets.upper.indexOf(ch) !== -1) { return 'c-upper'; }
    if (G.charsets.digits.indexOf(ch) !== -1) { return 'c-digit'; }
    if (G.charsets.symbols.indexOf(ch) !== -1) { return 'c-symbol'; }
    return '';
  }

  /**
   * Shows a password with upper case, digits and symbols coloured (no
   * innerHTML). UUIDs are shown as plain text: no colours, no added
   * line-break chances.
   */
  function renderPassword(target, pw) {
    if (mode === 'uuid') { target.classList.remove('is-words'); target.textContent = pw; return; }
    if (breakable(target, pw, true)) { return; }
    target.textContent = '';
    for (var i = 0; i < pw.length; i++) {
      var cls = classOf(pw[i]);
      if (cls === '') {
        target.appendChild(document.createTextNode(pw[i]));
      } else {
        var span = document.createElement('span');
        span.className = cls;
        span.textContent = pw[i];
        target.appendChild(span);
      }
    }
  }

  function formatTime(seconds) {
    var lang = document.documentElement.lang || undefined;
    var fmt = function (n) { return Math.round(n).toLocaleString(lang); };
    var t = function (key, n) { return App.text('time-' + key).replace(':n', n === undefined ? '' : fmt(n)); };
    var years = seconds / 31557600;
    if (seconds < 1) { return t('instant'); }
    if (seconds < 60) { return t('seconds', seconds); }
    if (seconds < 3600) { return t('minutes', seconds / 60); }
    if (seconds < 86400) { return t('hours', seconds / 3600); }
    if (years < 1) { return t('days', seconds / 86400); }
    if (years < 100) { return t('years', years); }
    if (years < 1000) { return t('centuries', years / 100); }
    if (years < 1e6) { return t('millennia', years / 1000); }
    if (years < 1.38e10) { return t('million-years', years / 1e6); }
    return t('forever');
  }

  /** Half-circle gauge: 0 to 128 bit fills the arc. */
  function renderStrength(o) {
    var size = o.mode === 'memorable' ? (lists[listLang(o)] || []).length : 0;
    if (!G.hasClass(o)) {
      els.strength.setAttribute('data-level', '');
      els.gauge.setAttribute('stroke-dasharray', '0 100');
      els.strengthLabel.textContent = '–';
      els.strengthBits.textContent = '';
      els.strengthTime.textContent = '';
      return;
    }
    var bits = G.entropy(o, size);
    var level = G.rating(bits);
    var fill = Math.max(4, Math.min(100, bits / 128 * 100));
    els.strength.setAttribute('data-level', level);
    els.gauge.setAttribute('stroke-dasharray', fill.toFixed(1) + ' 100');
    els.strengthLabel.textContent = App.text('strength-' + level.replace('_', '-'));
    els.strengthBits.textContent = App.text('bits').replace(':n', String(Math.round(bits)));
    els.strengthTime.textContent = App.text('crack-time').replace(':time', formatTime(G.seconds(bits)));
  }

  function renderList(passwords) {
    var icon = els.copy.querySelector('svg');
    var fragment = document.createDocumentFragment();
    passwords.forEach(function (pw, i) {
      var li = document.createElement('li');
      var span = document.createElement('span');
      if (!breakable(span, pw, false)) { span.textContent = pw; }
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn-icon';
      btn.title = App.text('copy');
      btn.setAttribute('aria-label', App.text('copy') + ' ' + (i + 1));
      btn.setAttribute('data-index', String(i));
      btn.appendChild(icon.cloneNode(true));
      li.appendChild(span);
      li.appendChild(btn);
      fragment.appendChild(li);
    });
    els.list.textContent = '';
    els.list.appendChild(fragment);
    els.list.scrollTop = 0;
  }

  /** One password for the current settings (word list must be loaded). */
  function one(o) {
    if (o.mode === 'uuid') { return G.uuid(o); }
    return o.mode === 'memorable' ? G.memorable(o, lists[listLang(o)]) : G.generate(o);
  }

  function regenerateList() {
    var o = options();
    if (!G.hasClass(o) || (o.mode === 'memorable' && !lists[listLang(o)])) { current.more = []; renderList([]); return; }
    var out = [];
    for (var i = moreCount(); i > 0; i--) { out.push(one(o)); }
    current.more = out;
    current.listSaved = false;
    renderList(current.more);
  }

  /**
   * Without any character class no password can be generated: show a
   * notice instead and disable the buttons that need a password.
   */
  function setEmpty(empty) {
    els.output.hidden = empty;
    els.empty.hidden = !empty;
    [els.copy, els.refresh, els.copyAll, els.download].forEach(function (b) { b.disabled = empty; });
    root.classList.toggle('is-empty', empty);
  }

  function regenerate() {
    var o = options();
    if (o.mode === 'memorable' && !lists[listLang(o)]) {
      loadList(listLang(o)).then(regenerate, function () {});
      return;
    }
    var empty = !G.hasClass(o);
    setEmpty(empty);
    current = { main: empty ? '' : one(o), more: [], saved: {}, listSaved: false };
    renderPassword(els.output, current.main);
    regenerateList();
    renderStrength(o);
    syncSaveForm(o);
    updateProfileButtons();
  }

  /** Writes passwords to the history (one entry, or one group). */
  function store(passwords) {
    return App.postJson(saveUrl, { passwords: passwords }).then(function () {
      App.snack(App.text('saved'));
    }, function () {
      App.snack(App.text('save-failed'));
      throw new Error('save failed');
    });
  }

  function saveSingle(pw) {
    // Public generator: nothing is stored.
    if (!saveUrl || current.saved[pw]) { App.snack(App.text('copied')); return; }
    current.saved[pw] = true;
    store([pw]).catch(function () { delete current.saved[pw]; });
  }

  function saveList() {
    if (!saveUrl || current.listSaved) { App.snack(App.text('copied')); return; }
    current.listSaved = true;
    var list = current.more;
    store(list).catch(function () { if (current.more === list) { current.listSaved = false; } });
  }

  function copyThen(value, after) {
    App.copy(value).then(after, function () { App.snack(App.text('copy-failed')); });
  }

  function syncSaveForm(o) {
    if (!els.saveForm) { return; }
    els.saveForm.querySelector('input[name="length"]').value = String(o.length);
    ['mode', 'words', 'separator', 'wordlist', 'uuid_version'].forEach(function (name) {
      els.saveForm.querySelector('input[name="' + name + '"]').value = String(o[name]);
    });
    ['lower', 'upper', 'digits', 'symbols', 'unambiguous', 'capitalize', 'number', 'uuid_upper'].forEach(function (name) {
      els.saveForm.querySelector('input[name="' + name + '"]').value = o[name] ? '1' : '0';
    });
    // A new profile takes over the number of passwords of the selected one.
    var p = selectedProfile();
    if (p) { els.saveForm.querySelector('input[name="count"]').value = String(p.options.count || 1); }
  }

  // Events --------------------------------------------------------------

  els.lengthRange.addEventListener('input', function () {
    els.lengthNumber.value = els.lengthRange.value;
    updateRangeFill();
    regenerate();
  });
  els.lengthNumber.addEventListener('change', function () {
    els.lengthNumber.value = clamp(els.lengthNumber.value, minLength, maxLength, 16);
    els.lengthRange.value = els.lengthNumber.value;
    updateRangeFill();
    regenerate();
  });
  [els.lower, els.upper, els.digits, els.symbols, els.unambiguous].forEach(function (el) {
    el.addEventListener('change', regenerate);
  });
  els.modeButtons.forEach(function (b) {
    b.addEventListener('click', function () {
      setMode(b.getAttribute('data-mode'));
      regenerate();
    });
  });
  [els.separator, els.capitalize, els.number].concat(els.wordlist ? [els.wordlist] : []).forEach(function (el) {
    el.addEventListener('change', regenerate);
  });
  els.uuidButtons.forEach(function (b) {
    b.addEventListener('click', function () {
      setUuidVersion(b.getAttribute('data-uuid-version'));
      regenerate();
    });
  });
  els.uuidUpper.addEventListener('change', regenerate);
  els.words.addEventListener('change', function () {
    els.words.value = clamp(els.words.value, parseInt(els.words.min, 10), parseInt(els.words.max, 10), 5);
    regenerate();
  });

  els.count.addEventListener('change', function () {
    els.count.value = moreCount();
    regenerateList();
  });
  els.refresh.addEventListener('click', regenerate);

  if (els.profile) {
    els.profile.addEventListener('change', function () {
      var p = selectedProfile();
      if (p) { apply(p.options); }
      regenerate();
    });

    els.reset.addEventListener('click', function () {
      var p = selectedProfile();
      if (p) { apply(p.options); regenerate(); }
    });

    els.makeDefault.addEventListener('click', function () {
      var p = selectedProfile();
      if (!p) { return; }
      App.confirm({
        message: App.text('default-question').replace(':name', p.name),
        ok: App.text('default-confirm')
      }).then(function (confirmed) {
        if (!confirmed) { return; }
        els.defaultForm.action = defaultUrl.replace('/0/', '/' + p.id + '/');
        els.defaultForm.submit();
      });
    });
  }

  els.copy.addEventListener('click', function () {
    var pw = current.main;
    copyThen(pw, function () { saveSingle(pw); });
  });

  els.list.addEventListener('click', function (event) {
    var btn = event.target.closest('button[data-index]');
    if (!btn) { return; }
    var pw = current.more[parseInt(btn.getAttribute('data-index'), 10)];
    copyThen(pw, function () { saveSingle(pw); });
  });

  els.copyAll.addEventListener('click', function () {
    copyThen(current.more.join('\n'), saveList);
  });

  els.download.addEventListener('click', function () {
    var stamp = new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-');
    App.download((mode === 'uuid' ? 'uuids-' : 'passwords-') + stamp + '.txt', current.more.join('\n') + '\n');
    App.snack(App.text('download-hint'));
    if (saveUrl) { saveList(); }
  });

  root.hidden = false;
  var initial = selectedProfile();
  // Without profiles (public generator) the page already shows its options.
  if (initial) {
    apply(initial.options);
  } else {
    var pressed = els.modeButtons.filter(function (b) { return b.getAttribute('aria-pressed') === 'true'; })[0];
    setMode(pressed ? pressed.getAttribute('data-mode') : 'random');
    var pressedUuid = els.uuidButtons.filter(function (b) { return b.getAttribute('aria-pressed') === 'true'; })[0];
    setUuidVersion(pressedUuid ? pressedUuid.getAttribute('data-uuid-version') : 4);
  }
  updateRangeFill();
  regenerate();
}());
