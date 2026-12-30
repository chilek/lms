<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_tab_header_cell($params, $content, $template, $repeat)
{
    if (!$repeat) {
        $icon = $params['icon'] ?? null;
        return '
			<div class="lms-ui-tab-header-cell">
				' . ($icon ? (strpos($icon, '/') === false ? '<i class="' . $icon . ' lms-ui-sortable-handle"></i>'
                    : '<img src="' . $icon . '">') : '') . '
				' . $content . '
			</div>';
    }
}
