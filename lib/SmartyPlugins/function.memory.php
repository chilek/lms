<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_memory($params, $template)
{
    if (function_exists('memory_get_peak_usage')) {
        return sprintf('(%.2f MiB)', memory_get_peak_usage()/1024/1024);
    } else {
        return '';
    }
}
