<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_gentime($params, $template)
{
    return sprintf('%.4f', microtime(true) - START_TIME);
}
