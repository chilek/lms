<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_js(array $params, Smarty_Internal_Template $template)
{
    if (isset($params['plugin']) && isset($params['filename'])) {
        $filename = PLUGIN_DIR . DIRECTORY_SEPARATOR . $params['plugin'] . DIRECTORY_SEPARATOR
            . 'js' . DIRECTORY_SEPARATOR . $params['filename'];
        if (file_exists($filename)) {
            return file_get_contents($filename);
        }
    } else {
        $js_file = preg_replace(
            array('/^[a-z]+:(\[[0-9]+\])?/i', '/\.[^\.]+$/'),
            array('', ''),
            $template->template_resource
        ) . '.js';
        return '<script src="js/templates/' . $js_file . '"></script>';
    }
}
