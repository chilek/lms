<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_location_address(array $params, $template)
{
    return LMSSmartyPlugins::locationAddressFunction($params, $template);
}
