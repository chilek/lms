<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$action = $_GET['action'] ?? '';

if (in_array($action, ['delete', 'add', 'replace'], true) && !$LMS->checkUserCustomerPermission(intval($_GET['id']))) {
    access_denied();
}

if ($action == 'delete') {
    if (isset($_GET['customergroupid'])) {
        $customergroupids = array($_GET['customergroupid']);
    } elseif (isset($_POST['markedcustomergroupid'])) {
        $customergroupids = $_POST['markedcustomergroupid'];
    }
    if (!empty($customergroupids)) {
        foreach ($customergroupids as $customergroupid) {
            $LMS->CustomerAssignmentDelete(
                array('customerid' => intval($_GET['id']),
                'customergroupid' => $customergroupid)
            );
        }
    }
} elseif ($action == 'add') {
    $groupids = $_POST['customergroupid'];
    if (!is_array($groupids)) {
        $groupids = array($groupids);
    }
    $uid = intval($_GET['id']);

    if (!empty($groupids)) {
        foreach ($groupids as $groupid) {
            if ($LMS->CustomerGroupExists($groupid)
                && !$LMS->CustomerassignmentExist($groupid, $uid)
                && $LMS->CustomerExists($uid)) {
                $LMS->CustomerAssignmentAdd(
                    array('customerid' => $uid, 'customergroupid' => $groupid)
                );
            }
        }
    }
} elseif ($action == 'replace') {
    $customergroupids = $_POST['markedcustomergroupid'] ?? array();

    $groupids = $_POST['customergroupid'];
    if (!is_array($groupids)) {
        $groupids = array($groupids);
    }
    $cid = intval($_GET['id']);

    if (!empty($customergroupids)) {
        foreach ($customergroupids as $customergroupid) {
            $LMS->CustomerAssignmentDelete(array(
                'customerid' => $cid,
                'customergroupid' => $customergroupid,
            ));
        }
    }

    if (!empty($groupids)) {
        foreach ($groupids as $groupid) {
            if ($LMS->CustomerGroupExists($groupid)
                && !$LMS->CustomerassignmentExist($groupid, $cid)
                && $LMS->CustomerExists($cid)) {
                $LMS->CustomerAssignmentAdd(array(
                    'customerid' => $cid,
                    'customergroupid' => $groupid
                ));
            }
        }
    }
} elseif (!empty($_POST['setwarnings'])) {
    $setwarnings = $_POST['setwarnings'];
    $oper = $_GET['oper'] ?? '';

    if (isset($setwarnings['customergroup'])) {
        if (is_array($setwarnings['customergroup'])) {
            $groups = $setwarnings['customergroup'];
        } else {
            $groups = array($setwarnings['customergroup']);
        }
        $groups = Utils::filterIntegers($groups);
    } elseif (!empty($setwarnings['newcustomergroup'])) {
        $groups = array($LMS->CustomergroupAdd(array(
            'name' => $setwarnings['newcustomergroup'],
            'description' => '',
        )));
    } else {
        $groups = null;
    }

    if ($oper != '' && !empty($groups)) {
        foreach (array_filter(Utils::filterIntegers($setwarnings['mcustomerid']), [$LMS, 'checkUserCustomerPermission']) as $cid) {
            $customerassignmentdata['customerid'] = $cid;
            switch ($oper) {
                case 'addtogroups':
                    foreach ($groups as $groupid) {
                        if (!$LMS->CustomerassignmentExist($groupid, $cid)) {
                            $customerassignmentdata['customergroupid'] = $groupid;
                            $LMS->CustomerassignmentAdd($customerassignmentdata);
                        }
                    }
                    break;
                case 'removefromgroups':
                    foreach ($groups as $groupid) {
                        $customerassignmentdata['customergroupid'] = $groupid;
                        $LMS->CustomerassignmentDelete($customerassignmentdata);
                    }
                    break;
                case 'changegroups':
                    unset($customerassignmentdata['customergroupid']);
                    $LMS->CustomerassignmentDelete($customerassignmentdata);
                    foreach ($groups as $groupid) {
                        $customerassignmentdata['customergroupid'] = $groupid;
                        $LMS->CustomerassignmentAdd($customerassignmentdata);
                    }
                    break;
            }
        }
    }
} elseif (!empty($_POST['customerassignments']) && $LMS->CustomerGroupExists($_GET['id'])) {
    $oper = $_POST['oper'];
    $customerassignments = $_POST['customerassignments'];

    if (isset($customerassignments['gmcustomerid']) && $oper=='0') {
        $assignment['customergroupid'] = $_GET['id'];
        foreach (array_filter(Utils::filterIntegers($customerassignments['gmcustomerid']), [$LMS, 'checkUserCustomerPermission']) as $value) {
            $assignment['customerid'] = $value;
            $LMS->CustomerassignmentDelete($assignment);
        }
    } elseif (isset($customerassignments['mcustomerid']) && $oper=='1') {
        $assignment['customergroupid'] = $_GET['id'];
        foreach (array_filter(Utils::filterIntegers($customerassignments['mcustomerid']), [$LMS, 'checkUserCustomerPermission']) as $value) {
            $assignment['customerid'] = $value;
            if (! $LMS->CustomerassignmentExist($assignment['customergroupid'], $value)) {
                $LMS->CustomerassignmentAdd($assignment);
            }
        }
    } elseif ($oper=='2' || $oper=='3') {
        $SESSION->redirect('?' . preg_replace('/&[a-z]*id=[0-9]+/i', '', $SESSION->remove_history_entry()) . '&id=' . $_GET['id']
            . (isset($customerassignments['membersnetid']) && $customerassignments['membersnetid'] != '0' ? '&membersnetid=' . $customerassignments['membersnetid'] : '')
            . (isset($customerassignments['othersnetid']) && $customerassignments['othersnetid'] != '0' ? '&othersnetid=' . $customerassignments['othersnetid'] : ''));
    }
}

$SESSION->redirect_to_history_entry();
