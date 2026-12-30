<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

//function atip

function smarty_function_multi_location_box($params, $template)
{
    if (empty($params)) {
        $params = array();
    }

    if (!function_exists('smarty_function_location_box')) {
        foreach ($template->getPluginsDir() as $v) {
            if (file_exists($v . 'function.location_box.php')) {
                require_once $v . 'function.location_box.php';
            }
        }
    }

    if (empty($params['prefix'])) {
        $params['prefix'] = 'address';
    }

    // when use first time write script content
    if (!defined('MULTI_LOCATION_BOX')) {
        define('MULTI_LOCATION_BOX', 1);
        echo '<script type="text/javascript" src="js/multi_location_box.js"></script>';
    }

    if (!empty($params['addresses'])) {
        echo '<div class="multi-location-box">';
        echo '<table class="multi-location-table">';
        $i = 0;

        foreach ($params['addresses'] as $v) {
            $uid = uniqid();

            echo '<tr>';
            echo '<td class="valign-top"><span class="toggle-address" data-target="' . $uid . '" data-state="closed">&plus;</span></td>';
            echo '<td class="valign-top">';
            echo '<div style="padding-top: 2px;">' . $v['location'] . '</div>';

            echo '<div id="' . $uid . '" style="display: none;">';

            $v['prefix']      = $params['prefix'] . "[$i]";
            $v['select_type'] = 'on';
            ++$i;

            smarty_function_location_box($v, $template);

            echo '</div>';
            echo '</td>';
            echo '</tr>';
        }

        echo '</table>';
        echo '<span class="lms-ui-button locbox-addnew">' ,trans('Add address'), ' &raquo;&raquo;&raquo;</span>';
        echo '</div>';
    }
}
