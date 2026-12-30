<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_network_node_selection(
    array $params,
    Smarty_Internal_Template $template
) {
    return LMSSmartyPlugins::networkNodeSelectionFunction($params, $template);
}
