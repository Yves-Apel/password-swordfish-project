/*
 * Password Swordfish Project – device approval page
 *
 * After approving this browser, return to the bookmark that asked for it.
 * The key waited in sessionStorage (set by bookmark-page.js) and is
 * removed here.
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
(function () {
  'use strict';

  var box = document.getElementById('approve-return');
  if (!box) { return; }
  var key = '';
  try {
    key = window.sessionStorage.getItem('psp_bookmark_return') || '';
    window.sessionStorage.removeItem('psp_bookmark_return');
  } catch (e) { /* private mode */ }
  if (!/^[A-Za-z0-9_-]{43}$/.test(key)) { return; }
  // The header link points to the start page of this installation.
  var brand = document.querySelector('a.brand');
  var base = brand ? brand.getAttribute('href').replace(/\/$/, '') : '';
  window.location.replace(base + '/g#k=' + key);
}());
