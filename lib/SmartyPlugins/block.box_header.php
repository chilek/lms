<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_block_box_header($params, $content, $template, $repeat)
{
    if (!$repeat) {
        $id = $params['id'] ?? null;
        $multi_row = isset($params['multi_row']) && $params['multi_row'];
        $icon = $params['icon'] ?? null;
        $label = $params['label'] ?? null;
        $icon_class = $params['icon_class'] ?? null;
        $content_id = $params['content_id'] ?? null;

        if ($multi_row) {
            return '<div class="lms-ui-box-header-multi-row">'
                    . $content . '
				</div>';
        } else {
            return '
		<div' . ($id ? ' id="' . $id . '"' : '') . ' class="lms-ui-box-header">
		' . (isset($icon) ? (strpos($icon, '/') !== false ? '<IMG src="' . $icon . '" alt="">'
                    : '<i class="' . (strpos($icon, 'lms-ui-icon-') === 0 ? $icon : 'lms-ui-icon-' . $icon)
                    . (!empty($icon_class) ? ' ' . $icon_class : '') . '"></i>') : '')
                  . (isset($label) ? '<label' . (isset($content_id) ? ' for="' . $content_id . '"' : '') . '>' . trans($label) . '</label>' : '')
                  . $content . '
				</div>';
        }
    }
}
