<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

// variables
$CONFIG['directories']['userpanel_dir'] = (!isset($CONFIG['directories']['userpanel_dir']) ? getcwd() . DIRECTORY_SEPARATOR . 'userpanel' : $CONFIG['directories']['userpanel_dir']);

define('USERPANEL_DIR', $CONFIG['directories']['userpanel_dir']);
define('USERPANEL_LIB_DIR', USERPANEL_DIR . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR);
define('USERPANEL_MODULES_DIR', USERPANEL_DIR . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR);

Localisation::appendUiLanguage(USERPANEL_DIR . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'locale');

// Clear submenu array
$submenu = null;

// Add Configutation submenu
$submenu['configuration'] =
    array(
        'name' => trans('Configuration'),
        'link' => '?m=userpanel',
        'tip' => trans('Userpanel Configuration'),
        'prio' => 10,
    );
$submenu['rights'] =
    array(
        'name' => trans('Rights'),
        'link' => '?m=userpanel&f=rights',
        'tip' => trans('Customers\' rights'),
        'prio' => 20,
    );

// *** HERE ADD YOUR OWN SUBMENU ***


// Include userpanel.class
require_once(USERPANEL_DIR . '/lib/Userpanel.class.php');
$USERPANEL = new USERPANEL($DB, $SESSION);

// Initialize modules
$dh  = opendir(USERPANEL_MODULES_DIR);
while (false !== ($filename = readdir($dh))) {
    if ((preg_match('/^[a-zA-Z0-9]/', $filename)) && (is_dir(USERPANEL_MODULES_DIR . $filename)) && file_exists(USERPANEL_MODULES_DIR . $filename . "/configuration.php")) {
        Localisation::appendUiLanguage(USERPANEL_MODULES_DIR . $filename . DIRECTORY_SEPARATOR . 'locale');
        include(USERPANEL_MODULES_DIR . $filename . DIRECTORY_SEPARATOR . 'configuration.php');
    }
}

foreach ($USERPANEL->MODULES as $menupos) {
    if (!empty($menupos['submenu'])) {
        foreach ($menupos['submenu'] as $modulelabel => $modulemenu) {
            $submenu[$modulelabel] = $modulemenu;
        }
    }
}

// *** HERE ADD YOUR OWN SUBMENU ***



// Add Userpanel menu to LMS main menu
$menu['userpanel'] = array(
    'name' => trans('Userpanel'),
    'css' => 'lms-ui-menu-item-icon lms-ui-icon-userpanel',
    'link' => '?m=userpanel',
    'tip' => trans('Userpanel'),
    'prio' => '80',
    'submenu' => $submenu,
);
