/*
 * Password Swordfish Project
 *
 * Checks that the browser generator (public/assets/js/generator.js) and the
 * PHP generators (app/src/Generator/RandomGenerator.php, MemorableGenerator.php,
 * UuidGenerator.php) use the same character sets, UUID layouts and strength
 * values.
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
  use Psp\\Generator\\UuidGenerator as U;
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
    'uuidVersions' => U::VERSIONS,
    'uuidBits' => U::BITS,
    'uuidDefault' => U::version([]),
    'uuid1Epoch' => U::v1(122192928000000000),
    'uuid1Fixed' => U::v1(139237891234567890),
    'uuid7Fixed' => U::v7(1765100000123),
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

// UUIDs
const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-([147])[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
check('UUID versions and random bits identical', JSON.stringify(G.uuidVersions) === JSON.stringify(php.uuidVersions)
  && JSON.stringify(G.uuidBits) === JSON.stringify(php.uuidBits));
check('UUID default version 4 on both sides', php.uuidDefault === 4 && G.entropy({ mode: 'uuid' }) === 122);
check('UUID entropy identical (1, 4, 7)', [1, 4, 7].every(v => G.entropy({ mode: 'uuid', uuid_version: v }) === php.uuidBits[v]));
check('UUID v1: same time fields as PHP (Unix epoch = 13814000-1dd2-11b2)',
  G.uuid1('122192928000000000').slice(0, 18) === php.uuid1Epoch.slice(0, 18) && php.uuid1Epoch.startsWith('13814000-1dd2-11b2-'));
check('UUID v1: same time fields as PHP (fixed time)', G.uuid1('139237891234567890').slice(0, 18) === php.uuid1Fixed.slice(0, 18));
check('UUID v7: same time fields as PHP (fixed time)', G.uuid7(1765100000123).slice(0, 15) === php.uuid7Fixed.slice(0, 15));
let okU = true;
const seen = new Set();
for (const v of [1, 4, 7]) {
  for (let i = 0; i < 400; i++) {
    const u = G.uuid({ uuid_version: v });
    const m = UUID_RE.exec(u);
    if (!m || Number(m[1]) !== v || seen.has(u)) { okU = false; }
    if (v === 1 && (parseInt(u.slice(24, 26), 16) & 1) !== 1) { okU = false; }
    seen.add(u);
  }
}
check('UUIDs well-formed, right version and variant, unique, v1 node with multicast bit', okU);
const nowMs = Date.now();
const t7 = parseInt(G.uuid7().replace(/-/g, '').slice(0, 12), 16);
const u1 = G.uuid1();
const t1 = (BigInt('0x' + u1.slice(15, 18) + u1.slice(9, 13) + u1.slice(0, 8)) - BigInt('0x01B21DD213814000')) / 10000n;
check('UUID v1 and v7 carry the current time', Math.abs(t7 - nowMs) < 5000 && Math.abs(Number(t1) - nowMs) < 5000);
check('UUID capital letters: A-F, same layout', /^[0-9A-F-]{36}$/.test(G.uuid({ uuid_version: 4, uuid_upper: true }))
  && UUID_RE.test(G.uuid({ uuid_version: 4, uuid_upper: true }).toLowerCase()));
let ones = 0; let bitsSeen = 0;
for (let i = 0; i < 2000; i++) {
  const h = G.uuid4().replace(/-/g, '');
  for (const pos of [0, 9, 20, 31]) { ones += (parseInt(h[pos], 16).toString(2).match(/1/g) || []).length; bitsSeen += 4; }
}
check('UUID v4 random bits evenly set (' + (ones / bitsSeen * 100).toFixed(1) + ' % ones)', Math.abs(ones / bitsSeen - 0.5) < 0.02);
check('UUID: hasClass always true', G.hasClass({ mode: 'uuid', lower: false }));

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
