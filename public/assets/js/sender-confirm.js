/*
 * Password Swordfish Project – confirmation link for mail command addresses
 *
 * The token stands after "#" in the link, so the browser never sends it in
 * the address and it appears in no server log. This script removes it from
 * the address bar and posts it to the server.
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
(function () {
  'use strict';

  var form = document.getElementById('confirm-check');
  if (!form) { return; }
  var match = /(?:^#|&)t=([A-Za-z0-9_-]{20,100})/.exec(window.location.hash);
  try {
    window.history.replaceState(null, '', window.location.pathname);
  } catch (e) { /* ignore */ }
  form.elements.t.value = match ? match[1] : 'invalid';
  form.submit();
}());
