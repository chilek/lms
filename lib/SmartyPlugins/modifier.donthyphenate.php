<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_modifier_donthyphenate($text, $class = null)
{
    if (!isset($class)) {
        $class = 'donthyphenate';
    }

    return '<span class="' . $class . '">' . $text . '</span>';
}
