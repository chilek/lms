<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_show_on_map_button(array $params, $template)
{
    return LMSSmartyPlugins::showOnMapButtonFunction($params, $template);
}
