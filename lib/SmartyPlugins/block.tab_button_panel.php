<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_tab_button_panel($params, $content, $template, $repeat)
{
    if (!$repeat) {
        $id = $params['id'] ?? null;

        return '
			<div class="lms-ui-tab-button-panel"' . ($id ? ' id="' . $id . '"' : '') . '>
				' . $content . '
			</div>';
    }
}
