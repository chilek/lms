<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_modifier_to_words($num, $power = 0, $powsuffix = '', $short_version = 0)
{
    return to_words($num, $power, $powsuffix, $short_version);
}
