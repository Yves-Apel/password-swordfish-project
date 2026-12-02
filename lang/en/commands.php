<?php
/**
 * Password Swordfish Project
 *
 * Shortcuts for mail commands (English). ":n" stands for a number.
 * These shortcuts are understood in every language.
 * Lists ("syn.*") are comma-separated long forms that are also accepted.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

return [
    'cmd.info'        => 'pw-help',
    'cmd.length'      => ':nc',
    'cmd.random'      => 'rnd',
    'cmd.words'       => 'word:n',
    'cmd.lower'       => 'lc',
    'cmd.upper'       => 'uc',
    'cmd.digits'      => 'num',
    'cmd.symbols'     => 'sym',
    'cmd.unambiguous' => 'amb',
    'cmd.count'       => 'x:n',
    'cmd.off'         => 'no',
    'cmd.sep'         => 'sep',
    'cmd.sep_space'   => 'sepspace',
    'cmd.sep_digit'   => 'sepdigit',

    'cmd.syn.info'        => 'pw help,pw info,pw-info',
    'cmd.syn.length'      => ':n characters,:n chars,:n char',
    'cmd.syn.random'      => 'random',
    'cmd.syn.words'       => ':n words,memorable',
    'cmd.syn.lower'       => 'lowercase,lower',
    'cmd.syn.upper'       => 'uppercase,upper',
    'cmd.syn.digits'      => 'numbers,digits',
    'cmd.syn.symbols'     => 'symbols',
    'cmd.syn.unambiguous' => 'unambiguous',
    'cmd.syn.count'       => ':n passwords,:nx,:n times',
];
