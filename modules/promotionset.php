<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id) {
    $args = array(
        'disabled' => !empty($_GET['access']) ? 0 : 1,
        SYSLOG::RES_PROMO => $id
    );
    $DB->Execute(
        'UPDATE promotions SET disabled = ? WHERE id = ?',
        array_values($args)
    );

    if ($SYSLOG) {
        $SYSLOG->AddMessage(SYSLOG::RES_PROMO, SYSLOG::OPER_UPDATE, $args);
    }
}

$SESSION->redirect_to_history_entry();
