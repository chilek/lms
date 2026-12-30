<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_tab_buttons($params, $content, $template, $repeat)
{
    if (!$repeat) {
        return '
			<div class="lms-ui-tab-buttons">
				' . $content . '
			</div>';
    }
}
