<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    if (!$DB->GetOne('SELECT COUNT(*) FROM documents WHERE numberplanid=?', array($id))
        && $LMS->checkNumberPlanAccess($id)) {
        $LMS->deleteNumberPlan($id);
    }
}

$SESSION->redirect('?m=numberplanlist');
