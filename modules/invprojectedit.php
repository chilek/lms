<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

$oldinv = $LMS->GetProject($id);

if (!empty($_POST['invprojectedit'])) {
    $invproject = $_POST['invprojectedit'];
    $invproject['id'] = $oldinv['id'];

    if ($invproject['name'] == '') {
        $error['name'] = trans('Investment project name is required!');
    } elseif ($oldinv['name'] != $invproject['name'] && $LMS->ProjectByNameExists($invproject['name'])) {
        $error['name'] = trans('Investment project with specified name already exists!');
    }

    if (!$error) {
        $LMS->UpdateProject($invproject['id'], array(
            'projectname' => $invproject['name'],
            'divisionid' => $invproject['divisionid'],
            'cdate' => $invproject['cdate'],
        ));
        $SESSION->redirect('?m=invprojectlist');
    }
}

$layout['pagetitle'] = trans('Edit investment project: $a', $oldinv['name']);
$layout['pagetitle_escape'] = true;

$SESSION->add_history_entry();
$SMARTY->assign('invprojectedit', !empty($invproject) ? $invproject : $oldinv);
$SMARTY->assign('divisions', $LMS->GetDivisions());
$SMARTY->assign('error', $error);
$SMARTY->display('invproject/invprojectedit.html');
