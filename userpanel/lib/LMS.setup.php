<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

define('USERPANEL_SETUPMODE', 1);

// register the resource name "module"
$SMARTY->registerResource('module', new Smarty_Resource_Userpanel_Setup_Module());

// Include locale file (main)
Localisation::appendUiLanguage(USERPANEL_DIR . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'locale');

// Include userpanel.class
require_once(USERPANEL_DIR . '/lib/Userpanel.class.php');
$USERPANEL = new USERPANEL($DB, $SESSION);

// Initialize modules

$modules_dirs = array(USERPANEL_MODULES_DIR);
$modules_dirs = $plugin_manager->executeHook('userpanel_modules_dir_initialized', $modules_dirs);

foreach ($modules_dirs as $suspected_module_dir) {
    $dh  = opendir($suspected_module_dir);
    while (false !== ($filename = readdir($dh))) {
        if ((preg_match('/^[a-zA-Z0-9]/', $filename)) && (is_dir($suspected_module_dir . $filename))
            && file_exists($suspected_module_dir . $filename . '/configuration.php')) {
            Localisation::appendUiLanguage($suspected_module_dir . $filename . DIRECTORY_SEPARATOR . 'locale');
            include($suspected_module_dir . $filename . '/configuration.php');
        }
    }
}

$SMARTY->assignByRef('menu', $USERPANEL->MODULES);

$module = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['module'] ?? 'userpanel');
if ($module === '') {
    $module = 'userpanel';
}

// Execute module
$layout['pagetitle'] = trans('Configure Module: $a', $module);

if ($module == 'userpanel') {
    $modulefile_include = USERPANEL_DIR . '/lib/setup_functions.php';
} else {
    global $module_dir;
    $module_dir = null;
    foreach ($modules_dirs as $suspected_module_dir) {
        if (file_exists($suspected_module_dir . $module . '/functions.php')) {
            $module_dir = $suspected_module_dir;
            break;
        }
    }
    $modulefile_include = ($module_dir !== null ? $module_dir . $module . '/functions.php' : null);
}

$SMARTY->setDefaultResourceType('extendsall');

if (isset($modulefile_include)) {
    include($modulefile_include);

    $function = isset($_GET['f']) && $_GET['f']!='' ? $_GET['f'] : 'setup';
    $function = preg_replace('/[^a-zA-Z0-9_-]/', '', $function);
    if ($function === '') {
        $function = 'setup';
    }

    if (!ConfigHelper::checkPrivilege('userpanel_management')
        && ($module != 'info' || !in_array($function, ['changes', 'submit_changes_save', 'submit_changes_delete']))) {
        access_denied();
    }

    if (function_exists('module_'.$function)) {
        $to_execute = 'module_'.$function;
        $to_execute();
    } else {
        if ($function=='setup') {
            $layout['info'] = trans('This module does not have any configuration settings');
        } else {
            $layout['error'] = trans('Function <b>$a</b> in module <b>$b</b> not found!', $function, $module);
        }
        $SMARTY->display('file:' . USERPANEL_DIR . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'setup_error.html');
    }
} else {
    $layout['error'] = trans('Userpanel module <b>$a</b> not found!', $module);
    $SMARTY->display('file:' . USERPANEL_DIR . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'setup_error.html');
}
