<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!empty($_POST['invprojectadd'])) {
    $invproject = $_POST['invprojectadd'];

    if ($invproject['project']=='') {
        $SESSION->redirect('?m=invprojectadd');
    }

    if ($LMS->ProjectByNameExists($invproject['project'])) {
        $error['project'] = trans('Investment project with specified name already exists!');
    }

    if (!$error) {
        $LMS->AddProject(array(
            'project' => $invproject['project'],
            'divisionid' => $invproject['divisionid'],
            'cdate' => $invproject['cdate'],
        ));

        if (!isset($invproject['reuse'])) {
            $SESSION->redirect('?m=invprojectlist');
        }
    }
}

$layout['pagetitle'] = trans('New investment project');

$SESSION->add_history_entry();

$SMARTY->assign('invprojectadd', $invproject ?? []);
$SMARTY->assign('divisions', $LMS->GetDivisions());
$SMARTY->assign('error', $error);
$SMARTY->display('invproject/invprojectadd.html');
