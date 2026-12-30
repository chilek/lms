<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!$LMS->NetworkExists($_GET['id'])) {
    $SESSION->redirect('?m=netlist');
}

$network['name'] = $LMS->GetNetworkName($_GET['id']);

$LMS->NetworkCompress($_GET['id']);
$SESSION->redirect('?m=' . $SESSION->get('lastmodule') . '&id=' . $_GET['id']);
