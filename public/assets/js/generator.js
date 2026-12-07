/*
 * Password Swordfish Project – password generator (browser side)
 *
 * Mirrors app/src/Generator/RandomGenerator.php, MemorableGenerator.php,
 * UuidGenerator.php and Strength.php.
 * Randomness comes exclusively from crypto.getRandomValues().
 *
 * Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
 * additional terms (AGPL section 7) and the terms for the logos: NOTICE
 */
(function (global) {
  'use strict';

  var LOWER = 'abcdefghijklmnopqrstuvwxyz';
  var UPPER = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  var DIGITS = '0123456789';
  var SYMBOLS = '!#$%&*+-=?@^_.:;~';
  var AMBIGUOUS = 'Il1O0o';
  var MAX_ATTEMPTS = 10000;
  var GUESSES_PER_SECOND = 1e10;

  /** Uniform random integer in [0, max) without modulo bias. */
  function randomIndex(max) {
    var limit = 4294967296 - (4294967296 % max);
    var buf = new Uint32Array(1);
    do {
      global.crypto.getRandomValues(buf);
    } while (buf[0] >= limit);
    return buf[0] % max;
  }

  function removeAmbiguous(set) {
    var out = '';
    for (var i = 0; i < set.length; i++) {
      if (AMBIGUOUS.indexOf(set[i]) === -1) {
        out += set[i];
      }
    }
    return out;
  }

  /** Enabled character classes. A missing "lower" key means lower case is on. */
  function classes(o) {
    var list = [];
    if (o.lower === undefined || o.lower) { list.push(LOWER); }
    if (o.upper) { list.push(UPPER); }
    if (o.digits) { list.push(DIGITS); }
    if (o.symbols) { list.push(SYMBOLS); }
    if (o.unambiguous) { list = list.map(removeAmbiguous); }
    return list;
  }

  function containsAll(pw, sets) {
    return sets.every(function (set) {
      for (var i = 0; i < pw.length; i++) {
        if (set.indexOf(pw[i]) !== -1) { return true; }
      }
      return false;
    });
  }

  /**
   * One password. Rejection sampling keeps the distribution uniform over
   * all passwords that contain every enabled class.
   */
  function generate(o) {
    var sets = classes(o);
    if (sets.length === 0) { throw new Error('No character class selected.'); }
    var alphabet = sets.join('');
    for (var attempt = 0; attempt < MAX_ATTEMPTS; attempt++) {
      var pw = '';
      for (var i = 0; i < o.length; i++) {
        pw += alphabet[randomIndex(alphabet.length)];
      }
      if (o.length < sets.length || containsAll(pw, sets)) {
        return pw;
      }
    }
    throw new Error('Password generation did not converge.');
  }

  function many(o, count) {
    var out = [];
    for (var i = 0; i < count; i++) { out.push(generate(o)); }
    return out;
  }

  function entropy(o, listSize) {
    if (o.mode === 'memorable') { return memorableEntropy(o, listSize || 0); }
    if (o.mode === 'uuid') { return UUID_BITS[uuidVersion(o)]; }
    var size = classes(o).join('').length;
    return size < 2 ? 0 : o.length * Math.log2(size);
  }

  // Memorable passwords (mirrors app/src/Generator/MemorableGenerator.php)

  var SEPARATORS = ['-', '.', '_', ' ', 'digit'];

  function capitalize(word) {
    return word.charAt(0).toUpperCase() + word.slice(1);
  }

  /** Random words from the list; see MemorableGenerator for the rules. */
  function memorable(o, list) {
    if (!list || list.length < 2) { throw new Error('Word list missing.'); }
    var words = [];
    for (var i = 0; i < o.words; i++) {
      var word = list[randomIndex(list.length)];
      words.push(o.capitalize ? capitalize(word) : word);
    }
    if (o.number) {
      words[randomIndex(o.words)] += String(randomIndex(10));
    }
    if (o.separator !== 'digit') { return words.join(o.separator); }
    var out = words[0];
    for (var j = 1; j < words.length; j++) {
      out += String(randomIndex(10)) + words[j];
    }
    return out;
  }

  function memorableEntropy(o, size) {
    if (size < 2 || o.words < 1) { return 0; }
    var bits = o.words * Math.log2(size);
    if (o.separator === 'digit') { bits += (o.words - 1) * Math.log2(10); }
    if (o.number) { bits += Math.log2(10 * o.words); }
    return bits;
  }

  // UUIDs (mirrors app/src/Generator/UuidGenerator.php, RFC 9562)

  var UUID_VERSIONS = [1, 4, 7];
  var UUID_BITS = { 1: 61, 4: 122, 7: 74 };
  // 1582-10-15 to 1970-01-01 in 100-nanosecond steps
  var GREGORIAN_OFFSET = BigInt('0x01B21DD213814000');

  function uuidVersion(o) {
    var v = parseInt(o.uuid_version, 10);
    return UUID_VERSIONS.indexOf(v) === -1 ? 4 : v;
  }

  function randomBytes(n) {
    var b = new Uint8Array(n);
    global.crypto.getRandomValues(b);
    return b;
  }

  function hex(bytes) {
    var out = '';
    for (var i = 0; i < bytes.length; i++) { out += (bytes[i] < 16 ? '0' : '') + bytes[i].toString(16); }
    return out;
  }

  function formatUuid(h) {
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }

  function uuid4() {
    var b = randomBytes(16);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    return formatUuid(hex(b));
  }

  /** ms: Unix time in milliseconds (default: now). */
  function uuid7(ms) {
    var t = BigInt(ms === undefined ? Date.now() : ms);
    var b = randomBytes(16);
    for (var i = 0; i < 6; i++) { b[i] = Number((t >> BigInt(8 * (5 - i))) & BigInt(255)); }
    b[6] = (b[6] & 0x0f) | 0x70;
    b[8] = (b[8] & 0x3f) | 0x80;
    return formatUuid(hex(b));
  }

  /**
   * ticks: 100-nanosecond steps since 1582-10-15 (default: now; the browser
   * clock has millisecond precision, the steps within it are random).
   * Clock sequence and node ID are random; the node ID has the multicast
   * bit set (RFC 9562, section 6.10), it is never a hardware address.
   */
  function uuid1(ticks) {
    var t = ticks === undefined
      ? BigInt(Date.now()) * BigInt(10000) + BigInt(randomIndex(10000)) + GREGORIAN_OFFSET
      : BigInt(ticks);
    var pad = function (v, n) { var s = v.toString(16); while (s.length < n) { s = '0' + s; } return s; };
    var low = pad(t & BigInt(0xffffffff), 8);
    var mid = pad((t >> BigInt(32)) & BigInt(0xffff), 4);
    var hi = pad(((t >> BigInt(48)) & BigInt(0x0fff)) | BigInt(0x1000), 4);
    var r = randomBytes(8);
    r[0] = (r[0] & 0x3f) | 0x80;
    r[2] = r[2] | 0x01;
    return low + '-' + mid + '-' + hi + '-' + hex(r.subarray(0, 2)) + '-' + hex(r.subarray(2));
  }

  function uuid(o) {
    var v = uuidVersion(o);
    var u = v === 1 ? uuid1() : (v === 7 ? uuid7() : uuid4());
    return o.uuid_upper ? u.toUpperCase() : u;
  }

  /** True when a password can be generated (memorable and UUID: always). */
  function hasClass(o) {
    return o.mode === 'memorable' || o.mode === 'uuid' || classes(o).length > 0;
  }

  function rating(bits) {
    if (bits < 40) { return 'weak'; }
    if (bits < 60) { return 'fair'; }
    if (bits < 80) { return 'strong'; }
    return 'very_strong';
  }

  function seconds(bits) {
    return Math.pow(2, bits - 1) / GUESSES_PER_SECOND;
  }

  global.PspGenerator = {
    generate: generate,
    many: many,
    entropy: entropy,
    hasClass: hasClass,
    memorable: memorable,
    separators: SEPARATORS,
    uuid: uuid,
    uuid1: uuid1,
    uuid4: uuid4,
    uuid7: uuid7,
    uuidVersions: UUID_VERSIONS,
    uuidBits: UUID_BITS,
    rating: rating,
    seconds: seconds,
    charsets: { lower: LOWER, upper: UPPER, digits: DIGITS, symbols: SYMBOLS, ambiguous: AMBIGUOUS }
  };
}(window));
