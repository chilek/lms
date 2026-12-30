<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_list(array $params, Smarty_Internal_Template $template)
{

    $id = $params['id'] ?? 'list';
    $visible = !isset($params['visible']) || ConfigHelper::checkValue($params['visible']);
    $disabled = isset($params['disabled']) && ConfigHelper::checkValue($params['disabled']);
    $tipid = $params['tipid'] ?? 'list-tip';
    $tip = $params['tip'] ?? trans('Select elements using suggestions');
    $items = !empty($params['items']) ? $params['items'] : null;
    $field_name_pattern = $params['field_name_pattern'] ?? 'list[%id%]';
    $item_content = !empty($params['item_content']) ? $params['item_content']
        : function ($item) {
            if (isset($item['name'])) {
                return sprintf('(#%06d)', $item['id']) . ' <a class="lms-ui-list-item-name" href="?m=list&id=' . $item['id'] . '">' . $item['name'] . '</a>';
            } else {
                return '<a class="lms-ui-list-item-name" href="?m=list&id=' . $item['id'] . '">' . sprintf('#%06d', $item['id']) . '</a>';
            }
        };

    if (isset($items)) {
        $item_text = '';
        if (isset($items['id'])) {
            $items = array($items);
        }
        foreach ($items as $item) {
            if (!empty($item)) {
                if (is_callable($item_content)) {
                    $content = $item_content($item);
                } else {
                    $template->smarty->ext->_tplFunction->callTemplateFunction($template, $item_content, array('item' => $item), true);
                    $content = $template->smarty->ext->_capture->getBuffer($template, 'item_content_result');
                }
                $item_text .= '<li data-item-id="' . $item['id'] . '">
                    <input type="hidden" name="' . str_replace('%id%', $item['id'], $field_name_pattern)
                    . '" value="' . $item['id'] . '">
                    <i class="lms-ui-icon-delete lms-ui-list-unlink"></i>' . $content . '</li>';
            }
        }
    }
    return '<div id = "' . $id . '" class="lms-ui-list-container' . ($disabled ? ' disabled' : '') . '"' . ($visible ? '' : ' style="display: none;"') . '>
		<div class="lms-ui-list-suggestion-container">'
            . smarty_function_button(array(
                'type' => 'link',
                'class' => 'lms-ui-item-suggestion-button',
                'icon' => 'edit',
                'href' => '#',
            ), $template)
            . '<input type="text" class="lms-ui-list-suggestion"'
                . (isset($tip) && isset($tipid) ? smarty_function_tip(array('text' => $tip, 'trigger' => $tipid), $template) : '') . '>
        </div>
		<ul class="lms-ui-list"' . (isset($items) ? '' : ' style="display: none;"') . '>
		    ' . (isset($items) ? $item_text : '') . '
		</ul>
	</div>';
}
