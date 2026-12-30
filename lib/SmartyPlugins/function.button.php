<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_button(array $params, $template)
{
    return LMSSmartyPlugins::buttonFunction($params, $template);
}
