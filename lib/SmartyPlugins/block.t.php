<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_t($params, $content, $template, $repeat)
{
    if (!empty($content)) {
        return trans(array_merge((array)$content, $params));
    }
}
