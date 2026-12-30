<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (! $LMS->CategoryExists($_GET['id'])) {
    $SESSION->redirect('?m=rtcategorylist');
}

$category = $LMS->GetCategory($_GET['id']);

$layout['pagetitle'] = trans('Category Info: $a', htmlspecialchars($category['name']));

$SESSION->add_history_entry();

$SMARTY->assign('users', $LMS->getUserNamesIndexedById());
$SMARTY->assign('category', $category);
$SMARTY->display('rt/rtcategoryinfo.html');
