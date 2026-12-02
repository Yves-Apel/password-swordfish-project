/*
 * Password Swordfish Project
 *
 * Checks that the browser generator (public/assets/js/generator.js) and the
 * PHP generator (app/src/Generator/RandomGenerator.php) use the same
 * character sets and produce the same strength values.
 *
 *   node tests/parity.js
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
'use strict';

const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const root = path.join(__dirname, '..');
global.window = { crypto: require('crypto').webcrypto };
// eslint-disable-next-line no-eval
eval(fs.readFileSync(path.join(root, 'public/assets/js/generator.js'), 'utf8'));
const G = window.PspGenerator;

const php = JSON.parse(execFileSync('php', ['-r', `
  require ${JSON.stringify(path.join(root, 'app/bootstrap.php'))};
  use Psp\\Generator\\RandomGenerator as R;
  use Psp\\Generator\\Wordlist as W;
  use Psp\\Generator\\MemorableGenerator as M;
  $all = ['length' => 16, 'upper' => true, 'digits' => true, 'symbols' => true];
  echo json_encode([
    'charsets' => ['lower' => R::LOWER, 'upper' => R::UPPER, 'digits' => R::DIGITS, 'symbols' => R::SYMBOLS, 'ambiguous' => R::AMBIGUOUS],
    'entropy' => R::entropy($all),
    'entropyUnambiguous' => R::entropy($all + ['unambiguous' => true]),
    'entropyNoLower' => R::entropy(['length' => 16, 'lower' => false, 'upper' => true, 'digits' => true, 'symbols' => false]),
    'entropyDigitsOnly' => R::entropy(['length' => 16, 'lower' => false, 'upper' => false, 'digits' => true, 'symbols' => false, 'unambiguous' => true]),
    'wordsEn' => W::words('en'),
    'memEntropy' => M::entropy(['words' => 6, 'separator' => 'digit', 'number' => true, 'wordlist' => 'en']),
    'separators' => M::SEPARATORS,
    'entropyNone' => R::entropy(['length' => 16, 'lower' => false, 'upper' => false, 'digits' => false, 'symbols' => false]),
  ]);
`]).toString());

let failures = 0;
let count = 0;
function check(name, ok) {
  count++;
  console.log((ok ? '  ok    ' : '  FAIL  ') + name);
  if (!ok) { failures++; }
}

const all = { length: 32, upper: true, digits: true, symbols: true, unambiguous: false };
check('character sets identical', JSON.stringify(G.charsets) === JSON.stringify(php.charsets));
check('entropy identical', Math.abs(G.entropy({ ...all, length: 16 }) - php.entropy) < 1e-9);
check('entropy (unambiguous) identical', Math.abs(G.entropy({ ...all, length: 16, unambiguous: true }) - php.entropyUnambiguous) < 1e-9);

check('entropy without lower case identical', Math.abs(G.entropy({ length: 16, lower: false, upper: true, digits: true, symbols: false }) - php.entropyNoLower) < 1e-9);
check('entropy digits only (unambiguous) identical', Math.abs(G.entropy({ length: 16, lower: false, upper: false, digits: true, symbols: false, unambiguous: true }) - php.entropyDigitsOnly) < 1e-9);
check('no class: entropy 0 on both sides', G.entropy({ length: 16, lower: false }) === 0 && php.entropyNone === 0);

check('separators identical', JSON.stringify(G.separators) === JSON.stringify(php.separators));
check('memorable entropy identical', Math.abs(G.entropy({ mode: 'memorable', words: 6, separator: 'digit', number: true }, php.wordsEn.length) - php.memEntropy) < 1e-9);
const set = new Set(php.wordsEn);
let okm = true;
for (let i = 0; i < 300; i++) {
  const pw = G.memorable({ words: 5, separator: '.', capitalize: true, number: false }, php.wordsEn);
  const parts = pw.split('.');
  if (parts.length !== 5 || parts.some(w => w[0] !== w[0].toUpperCase() || !set.has(w.toLowerCase()))) { okm = false; }
}
check('memorable: words from the list, capitalised, separated', okm);
okm = true;
for (let i = 0; i < 300; i++) {
  const pw = G.memorable({ words: 4, separator: 'digit', capitalize: false, number: true }, php.wordsEn);
  if (!/^[a-z-]+\d?(\d[a-z-]+\d?){3}$/.test(pw) || (pw.match(/\d/g) || []).length !== 4) { okm = false; }
}
check('memorable: digit separators and added number', okm);

let ok = true;
for (let i = 0; i < 300; i++) {
  if (!/^[A-Z0-9]{12}$/.test(G.generate({ length: 12, lower: false, upper: true, digits: true }))) { ok = false; }
}
check('upper case and digits only', ok);
let threw = false;
try { G.generate({ length: 8, lower: false }); } catch (e) { threw = true; }
check('no class: generate refuses', threw && !G.hasClass({ length: 8, lower: false }) && G.hasClass({ length: 8 }));

ok = true;
for (let i = 0; i < 500; i++) {
  const p = G.generate(all);
  if (p.length !== 32 || !/[a-z]/.test(p) || !/[A-Z]/.test(p) || !/\d/.test(p)
      || ![...p].some(c => php.charsets.symbols.includes(c))) { ok = false; }
}
check('every class present', ok);

ok = true;
for (let i = 0; i < 300; i++) {
  if ([...G.generate({ ...all, unambiguous: true })].some(c => php.charsets.ambiguous.includes(c))) { ok = false; }
}
check('no look-alike characters', ok);

const freq = {};
for (let i = 0; i < 2000; i++) {
  for (const c of G.generate({ length: 20 })) { freq[c] = (freq[c] || 0) + 1; }
}
const expected = 2000 * 20 / 26;
const dev = Math.max(...Object.values(freq).map(n => Math.abs(n - expected) / expected));
check('even distribution (max deviation ' + (dev * 100).toFixed(1) + ' %)', dev < 0.10 && Object.keys(freq).length === 26);

console.log(`\n${count} checks, ${failures} failed`);
process.exit(failures ? 1 : 0);
