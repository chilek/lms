<?php
/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * Created by PhpStorm.
 * User: chilek
 * Date: 05.10.18
 * Time: 08:08
 */

function smarty_block_tab_hourglass($params, $content, $template, $repeat)
{
    if (!$repeat) {
        $content = '<div class="lms-ui-tab-hourglass">
						<i></i>' . $content . '
					</div>';

        if (isset($params['template']) && $params['template']) {
            return '<div class="lms-ui-tab-hourglass-template">
						' . $content . '
					</div>';
        } else {
            return $content;
        }
    }
}
