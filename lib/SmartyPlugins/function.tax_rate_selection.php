<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_tax_rate_selection(array $params, Smarty_Internal_Template $template)
{
    return LMSSmartyPlugins::taxrateSelectionFunction($params, $template);
}
