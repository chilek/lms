<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_modifier_size_format($size)
{
    return convert_to_units($size, 5, 1000, 'B');
}
