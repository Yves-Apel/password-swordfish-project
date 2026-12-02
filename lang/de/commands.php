<?php
/**
 * Password Swordfish Project
 *
 * Shortcuts for mail commands (German). ":n" stands for a number.
 * The English shortcuts (lang/en/commands.php) are always understood too.
 * Lists ("syn.*") are comma-separated long forms that are also accepted.
 *
 * @copyright 2026 Yves Apel
 * @license   AGPL-3.0-or-later, see LICENSE; additional terms
 *            (AGPL section 7) and the terms for the logos: NOTICE
 */

declare(strict_types=1);

return [
    'cmd.info'        => 'pw-info',
    'cmd.length'      => ':nz',
    'cmd.random'      => 'rm',
    'cmd.words'       => 'wort:n',
    'cmd.lower'       => 'kb',
    'cmd.upper'       => 'gb',
    'cmd.digits'      => 'zn',
    'cmd.symbols'     => 'sym',
    'cmd.unambiguous' => 'ev',
    'cmd.count'       => 'mp:nx',
    'cmd.off'         => 'ohne',
    'cmd.sep'         => 'tz',
    'cmd.sep_space'   => 'tzleer',
    'cmd.sep_digit'   => 'tzziffer',

    'cmd.syn.info'        => 'pw-hilfe,pw hilfe,pw info',
    'cmd.syn.length'      => ':n zeichen,:n stellen',
    'cmd.syn.random'      => 'zufällig,zufaellig',
    'cmd.syn.words'       => ':n wörter,:n woerter,merkbar',
    'cmd.syn.lower'       => 'kleinbuchstaben',
    'cmd.syn.upper'       => 'großbuchstaben,grossbuchstaben,groß,gross',
    'cmd.syn.digits'      => 'zahlen,ziffern,zahl',
    'cmd.syn.symbols'     => 'symbole,sonderzeichen',
    'cmd.syn.unambiguous' => 'eindeutig,verwechslungsfrei',
    'cmd.syn.count'       => ':n passwörter,:n passwoerter,:nx,:n mal',
];
