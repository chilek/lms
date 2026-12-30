<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Plugin List');

$plugins_config = ConfigHelper::getConfig('phpui.plugins', null, true);
if (is_null($plugins_config)) {
    $DB->Execute(
        "INSERT INTO uiconfig (section, var, value) VALUES (?, ?, ?)",
        array('phpui', 'plugins', '')
    );
}

if (isset($_POST['plugins']) && ConfigHelper::checkPrivilege('full_access')) {
    $postdata = $_POST['plugins'];
    $plugin_manager->enablePlugin($postdata['name'], (bool)$postdata['toggle']);
    $SESSION->redirect('?m=pluginlist');
}

$SMARTY->assign('plugins', $plugin_manager->getAllPluginInfo());
$SMARTY->display('pluginlist.html');
