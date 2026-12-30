<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_tab_table($params, $content, $template, $repeat)
{
    if (!$repeat) {
        $id = $params['id'] ?? null;
        $hourglass = isset($params['hourglass']) && $params['hourglass'];

        return '
			<div class="lms-ui-tab-table"' . ($id ? ' id="' . $id . '"' : '') . '>
				' . ($hourglass ? '<div class="lms-ui-tab-hourglass"><i></i>' . $content . '</div>' : $content) . '
			</div>';
    }
}
