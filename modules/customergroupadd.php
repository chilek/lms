<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_POST['customergroupadd'])) {
    $customergroupadd = $_POST['customergroupadd'];

    foreach ($customergroupadd as $key => $value) {
        $customergroupadd[$key] = trim($value);
    }

    if ($customergroupadd['name']=='' && $customergroupadd['description']=='') {
        $SESSION->redirect('?m=customergrouplist');
    }

    if ($customergroupadd['name'] == '') {
        $error['name'] = trans('Group name required!');
    } elseif (mb_strlen($customergroupadd['name']) > 255) {
        $error['name'] = trans('Group name is too long!');
    } elseif (!preg_match('/^[\._\-0-9\pL]+$/u', $customergroupadd['name'])) {
        $error['name'] = trans('Invalid chars in group name!');
    } elseif ($LMS->CustomergroupGetId($customergroupadd['name'])) {
        $error['name'] = trans('Group with name $a already exists!', $customergroupadd['name']);
    }

    if (!$error) {
        $SESSION->redirect('?m=customergrouplist&id=' . $LMS->CustomergroupAdd($customergroupadd));
    }

    $SMARTY->assign('error', $error);
    $SMARTY->assign('customergroupadd', $customergroupadd);
}

$layout['pagetitle'] = trans('New Group');

$SMARTY->display('customer/customergroupadd.html');
