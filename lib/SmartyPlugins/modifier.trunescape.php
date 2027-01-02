<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_modifier_trunescape($text, $length)
{
    return LMSSmartyPlugins::trunescapeModifier($text, $length);
}
