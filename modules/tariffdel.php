<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id && $LMS->TariffExists($id) && $LMS->isTariffEditable($id)) {
    $LMS->TariffDelete($id);
}

$SESSION->redirect('?m=tarifflist');
