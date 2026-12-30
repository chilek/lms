<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_box_container($params, $content, $template, $repeat)
{
    return LMSSmartyPlugins::boxContainerBlock($params, $content, $template, $repeat);
}
