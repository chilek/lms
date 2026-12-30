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
        SYSLOG::RES_PROMOSCHEMA => $id
    );
    $DB->Execute(
        'UPDATE promotionschemas SET disabled = ? WHERE id = ?',
        array_values($args)
    );
    if ($SYSLOG) {
        $promotionid = $DB->GetOne('SELECT promotionid
			FROM promotionschemas WHERE id = ?', array($id));
        $args[SYSLOG::RES_PROMO] = $promotionid;
        $SYSLOG->AddMessage(SYSLOG::RES_PROMOSCHEMA, SYSLOG::OPER_UPDATE, $args);
    }
}

$SESSION->redirect_to_history_entry();
