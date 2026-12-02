/*
 * Password Swordfish Project – password generator (browser side)
 *
 * Mirrors app/src/Generator/RandomGenerator.php and Strength.php.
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

  /** True when a password can be generated (memorable: always). */
  function hasClass(o) {
    return o.mode === 'memorable' || classes(o).length > 0;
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
    rating: rating,
    seconds: seconds,
    charsets: { lower: LOWER, upper: UPPER, digits: DIGITS, symbols: SYMBOLS, ambiguous: AMBIGUOUS }
  };
}(window));
