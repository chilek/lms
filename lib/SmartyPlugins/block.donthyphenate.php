<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_donthyphenate($params, $content, $template, $repeat)
{
    if ($repeat) {
        return '';
    } else {
        if (isset($params['class'])) {
            $class = $params['class'];
        } else {
            $class = 'donthyphenate';
        }

        return '<span class="' . $class . '">' . $content . '</span>';
    }
}
