<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = !empty($_GET['id']) ? $_GET['id'] : null;

if (!$id || !$LMS->TarifftagExists($id)) {
    $SESSION->redirect('?m=tarifftaglist');
}

$tarifftag = $LMS->TarifftagGet($id);

$tariffs = $LMS->GetTariffWithoutTagNames($id);

$tariffscount = empty($tariffs) ? 0 : count($tariffs);

$layout['pagetitle'] = trans('Tag Info: $a', $tarifftag['name']);

$SESSION->add_history_entry();

$SMARTY->assign('tarifftag', $tarifftag);
$SMARTY->assign('tariffs', $tariffs);
$SMARTY->assign('tariffscount', $tariffscount);
$SMARTY->display('tariff/tarifftaginfo.html');
