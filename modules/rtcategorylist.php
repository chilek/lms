<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Category List');

$categories = $LMS->GetCategoryList();

$SESSION->add_history_entry();

$SMARTY->assign('categories', $categories);
$SMARTY->display('rt/rtcategorylist.html');
