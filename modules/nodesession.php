<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

header('Content-type: application/json');

if (!isset($_GET['action']) || !isset($_GET['id'])) {
    die('[]');
}

switch ($_GET['action']) {
    case 'disconnect':
        $customerId = $DB->GetOne('SELECT customerid FROM nodesessions WHERE id = ?', [intval($_GET['id'])]);
        if ($customerId && !$LMS->checkUserCustomerPermission($customerId)) {
            access_denied();
        }

        $nodesession = $LMS->getRadiusParams(array(
            'nodesessionid' => $_GET['id'],
        ));
        if (empty($nodesession['secret'])) {
            die(json_encode(array(
                'error' => trans('Couldn\'t determine RADIUS secret value!'),
            )));
        }

        $cmd = ConfigHelper::getConfig('phpui.radius_disconnect_command', 'echo Framed-IP-Address=%ip% | radclient %nasip%:3799 disconnect %secret%');
        if (!check_ip($nodesession['ip']) || !check_ip($nodesession['nasip'])) {
            die(json_encode(array(
                'error' => trans('RADIUS disconnect failed!'),
            )));
        }
        $cmd = Utils::substituteShellPlaceholders($cmd, array(
            '%nassessionid%' => (string) $nodesession['nassessionid'],
            '%secret%' => (string) $nodesession['secret'],
            '%ip%' => $nodesession['ip'],
            '%nasip%' => $nodesession['nasip'],
        ));
        $result = null;
        $output = null;
        exec($cmd, $output, $result);

        if (!empty($result)) {
            die(json_encode(array(
                'error' => trans('RADIUS disconnect failed!'),
            )));
        }

        break;
}

die('[]');
