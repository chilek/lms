<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_buttons($params, $content, $template, $repeat)
{
    return LMSSmartyPlugins::buttonsBlock($params, $content, $template, $repeat);
}
