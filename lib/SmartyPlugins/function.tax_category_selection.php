<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_tax_category_selection($params, $template)
{
    $elementname = $params['elementname'] ?? 'taxcategory';
    $selected = $params['selected'] ?? null;
    $data_attributes = '';
    foreach ($params as $name => $value) {
        if (strpos($name, 'data_') === 0) {
            $data_attributes .= ' ' . str_replace('_', '-', $name) . '="' . $value . '"';
        }
    }
    $result = '<select name="' . $elementname . '"' . (isset($params['id']) ? ' id="' . $params['id'] . '"' : '')
        . (isset($params['class']) ? ' class="' . $params['class'] . '"' : '')
        . (isset($params['form']) ? ' form="' . $params['form'] . '"' : '')
        . (isset($params['tip']) ? ' ' . LMSSmartyPlugins::tipFunction(array('text' => $params['tip'], 'trigger' => $params['id'] ?? $elementname), $template) : '')
        . (isset($params['visible']) && !$params['visible'] ? ' style="display: none;"' : '')
        . $data_attributes . '>';
    $result .= '<option value="0">' . trans("— none —") . '</option>';
    foreach ($GLOBALS['TAX_CATEGORIES'] as $categoryid => $category) {
        $result .= '<option value="' . $categoryid . '"'
            . ($categoryid == $selected ? ' selected' : '') . ' '
            . LMSSmartyPlugins::tipFunction(array('text' => $category['description']), $template) . '>'
            . '(' . sprintf('%02d', $categoryid) . ') ' . $category['label'] . '</option>';
    }
    $result .= '</select>';

    return $result;
}
