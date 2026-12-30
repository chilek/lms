<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!ConfigHelper::checkConfig('privileges.superuser') && !ConfigHelper::checkConfig('privileges.reports')) {
    access_denied();
}

$type = $_GET['type'] ?? '';

switch ($type) {
    case 'uke-siis':
        /***********************************************/
        if (isset($_POST['invprojects'])) {
            $invprojects = $_POST['invprojects'];
            if (!is_array($invprojects)) {
                $invprojects = array();
            }
        } else {
            $invprojects = array();
        }
        include(MODULES_DIR . DIRECTORY_SEPARATOR . 'ukesiis.php');
        break;

    case 'uke-income':
        /***********************************************/
        include(MODULES_DIR . DIRECTORY_SEPARATOR . 'ukeincome.php');
        break;

    case 'uke-sidusis':
        include(MODULES_DIR . DIRECTORY_SEPARATOR . 'ukesidusis.php');
        break;

    case 'uke-pit':
        include(MODULES_DIR . DIRECTORY_SEPARATOR . 'ukepit.php');
        break;

    default:
        $layout['pagetitle'] = trans('Reports');

        $SMARTY->assign('divisions', $LMS->GetDivisions());
        $SMARTY->assign('customergroups', $LMS->CustomergroupGetAll());
        $SMARTY->assign('invprojects', $LMS->GetProjects());
        $SMARTY->assign('printmenu', 'netdev');
        $SMARTY->assign('linktypes', $LINKTYPES);
        $SMARTY->display('print/printindex.html');
        break;
}
