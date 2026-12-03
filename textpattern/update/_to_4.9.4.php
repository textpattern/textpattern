<?php

/*
 * Textpattern Content Management System
 * https://textpattern.com/
 *
 * Copyright (C) 2026 The Textpattern Development Team
 *
 * This file is part of Textpattern.
 *
 * Textpattern is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation, version 2.
 *
 * Textpattern is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Textpattern. If not, see <https://www.gnu.org/licenses/>.
 */

if (!defined('TXP_UPDATE')) {
    exit("Nothing here. You can't access this file directly.");
}

// The following two alterations fix an issue with Txp 4.9.2 and 4.9.3 where
// the update files weren't run because of missing $dbupdate array entries.
// These changes are copied from _to_4.9.2.php and _to_4.9.3.php verbatim.
// ** START 4.9.2 and 4.9.3 fix **

// Drop plugins code digest.
$cols = getThings("DESCRIBE `" . PFX . "txp_plugin`");

if (in_array('code_md5', $cols)) {
    safe_alter('txp_plugin', 'DROP code_md5');
}

// Remove the bogus README.txt file that was accidentally included in the 4.9.2 release.
if (file_exists($bogus = txpath . DS . 'lang' . DS . 'README.txt')) {
    unlink($bogus);
}

// ** END 4.9.2 and 4.9.3 fix **

// Remove the bogus duplicate lang string from the 'tag' area.
safe_delete('txp_lang', "name = 'no_sections_available' AND event = 'tag'");
