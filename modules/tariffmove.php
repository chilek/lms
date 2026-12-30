<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$from = intval($_GET['from']);
$to = intval($_GET['to']);

if ($LMS->TariffExists($from) && $LMS->TariffExists($to) && $_GET['is_sure'] == 1) {
    $network = ((isset($_GET['netid']) && $LMS->NetworkExists($_GET['netid'])) ? $_GET['netid'] : null);

    if ($network) {
            $net = $LMS->GetNetworkParams($network);
    }

    if ($ids = $DB->GetCol('SELECT assignments.id AS id FROM assignments, customerview c '
            . ($network ? 'LEFT JOIN nodes ON c.id = nodes.ownerid ' : '')
            . 'WHERE customerid = c.id AND deleted = 0 AND tariffid = ' . $from
            . ($network ? ' AND ((ipaddr > ' . $net['address'] . ' AND ipaddr < ' . $net['broadcast'] . ') OR (ipaddr_pub > '
            . $net['address'] . ' AND ipaddr_pub < ' . $net['broadcast'] . ')) ' : ''))) {
        foreach ($ids as $id) {
            $DB->Execute('UPDATE assignments SET tariffid=?
					WHERE id=? AND tariffid=?', array($to, $id, $from));
            if ($SYSLOG) {
                $args = array(
                    SYSLOG::RES_ASSIGN => $id,
                    SYSLOG::RES_TARIFF => $to
                );
                $SYSLOG->AddMessage(SYSLOG::RES_ASSIGN, SYSLOG::OPER_UPDATE, $args);
            }
        }
    }

    $SESSION->redirect('?m=tariffinfo&id=' . $to . ($network ? '&netid=' . $network : ''));
} else {
    $SESSION->redirect_to_history_entry();
}
