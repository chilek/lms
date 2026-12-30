<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$netid = isset($_GET['netid']) ? intval($_GET['netid']) : null;
$id = isset($_GET['id']) ? intval($_GET['id']) : null;

if (!$LMS->TariffExists($_GET['id']) || ($netid != 0 && !$LMS->NetworkExists($netid))) {
       $SESSION->redirect('?m=tarifflist');
}

$tariff = $LMS->GetTariff($id, $netid);

$tariff['promotions'] = $DB->GetAll('SELECT DISTINCT p.name, p.id
    FROM promotionassignments a
    JOIN promotionschemas s ON (s.id = a.promotionschemaid)
    JOIN promotions p ON (p.id = s.promotionid)
    WHERE a.tariffid = ?
    ORDER BY p.name', array($tariff['id']));

if (!empty($tariff['numberplanid'])) {
    $tariff['numberplan'] = $DB->GetRow('SELECT template, period FROM numberplans WHERE id = ?', array($tariff['numberplanid']));
}


$layout['pagetitle'] = trans('Subscription Info: $a', htmlspecialchars($tariff['name']));

$SESSION->add_history_entry();

// if selected tariff is phone tariff then load prefixes assigned to this tariff
if ($tariff['type'] == SERVICE_PHONE) {
    $SMARTY->assign('voip_fields', $DB->GetRow("SELECT
                                                    vt.name as pricelist, vt.id as pricelist_id,
                                                    vr.name as rule_name, vr.id as rule_name_id
                                                FROM
                                                    tariffs t
                                                    left join voip_tariffs vt on t.voip_tariff_id = vt.id
                                                    left join voip_rule_groups vr on t.voip_tariff_rule_id = vr.id
                                                WHERE
                                                    t.id = ?", array($id)));
}

$SMARTY->assign('netid', $netid);
$SMARTY->assign('tariff', $tariff);
$SMARTY->assign('tariffs', $LMS->GetTariffs());
$SMARTY->assign('networks', $LMS->GetNetworks());
$SMARTY->display('tariff/tariffinfo.html');
