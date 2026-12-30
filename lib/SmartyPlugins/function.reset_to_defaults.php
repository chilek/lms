<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_reset_to_defaults(array $params, Smarty_Internal_Template $template)
{
    return LMSSmartyPlugins::resetToDefaultsFunction($params, $template);
}
