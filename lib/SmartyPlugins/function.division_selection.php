<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_division_selection(array $params, $template)
{
    return LMSSmartyPlugins::divisionSelectionFunction($params, $template);
}
