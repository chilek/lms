<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$layout['pagetitle'] = trans('Tags list');

$tarifftaglist = $LMS->TarifftagGetList();

$listdata['total'] = empty($tarifftaglist) ? 0 : $tarifftaglist['total'];
$listdata['totalcount'] = empty($tarifftaglist) ? 0 : $tarifftaglist['totalcount'];

if (!empty($tarifftaglist)) {
    unset($tarifftaglist['total'], $tarifftaglist['totalcount']);
}

$SMARTY->assign('tarifftaglist', $tarifftaglist);
$SMARTY->assign('listdata', $listdata);
$SMARTY->display('tariff/tarifftaglist.html');
