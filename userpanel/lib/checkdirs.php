<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!is_dir(SMARTY_COMPILE_DIR)) {
    die('Missing directory <B>' . SMARTY_COMPILE_DIR . '</B>. Can enybody make them?');
}

if (!is_writable(SMARTY_COMPILE_DIR)) {
    die('Can\'t write to directory <B>'.SMARTY_COMPILE_DIR.'</B>. Can you run: <BR><PRE>chown '.posix_geteuid().':'.posix_getegid().' '.SMARTY_COMPILE_DIR."\nchmod u+rwx,o-rwx ".SMARTY_COMPILE_DIR.'</PRE>This helps me to work. Thanks.');
}
