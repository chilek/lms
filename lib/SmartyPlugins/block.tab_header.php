<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_tab_header($params, $content, $template, $repeat)
{
    if (!$repeat) {
        $content_id = $params['content_id'] ?? null;

        return '
			<div class="lms-ui-tab-header' . ($content_id ? ' lmsbox-titlebar' : '') . '"'
                . ($content_id ? ' data-lmsbox-content="'
                    . $content_id . '"' : '') . '>
				' . $content . '
			</div>';
    }
}
