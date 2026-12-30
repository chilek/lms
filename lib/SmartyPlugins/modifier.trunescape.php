<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_modifier_trunescape($text, $length)
{
    if (is_null($text)) {
        return $text;
    } elseif (mb_strlen($text) > $length) {
        return htmlspecialchars(mb_substr($text, 0, $length), ENT_QUOTES) . '&hellip;';
    } else {
        return htmlspecialchars($text, ENT_QUOTES);
    }
}
