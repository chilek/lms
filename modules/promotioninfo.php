<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$promotion = $DB->GetRow(
    'SELECT
        p.id, p.name, p.description, p.disabled, p.datefrom, p.dateto, p.deleted,
        COUNT(a.id) AS assignments
    FROM promotions p
    LEFT JOIN promotionschemas s ON s.promotionid = p.id
    LEFT JOIN assignments a ON a.promotionschemaid = s.id    
    WHERE p.id = ?
    GROUP BY p.id, p.name, p.description, p.disabled, p.datefrom, p.dateto, p.deleted',
    array(intval($_GET['id']))
);

if (!$promotion) {
    $SESSION->redirect('?m=promotionlist');
}

$promotion['attachments'] = $DB->GetAllByKey(
    'SELECT *
    FROM promotionattachments
    WHERE promotionid = ?',
    'id',
    array(
        $_GET['id'],
    )
);

$promotion['schemas'] = $DB->GetAllByKey(
    'SELECT
        s.name, s.disabled, s.description, s.id, s.deleted, s.datefrom, s.dateto,
        COUNT(a.id) AS assignments
    FROM promotionschemas s
    LEFT JOIN assignments a ON a.promotionschemaid = s.id
    WHERE s.promotionid = ?
    GROUP BY s.name, s.disabled, s.description, s.id, s.deleted
    ORDER BY name',
    'id',
    array($promotion['id'])
);

if (!empty($promotion['schemas'])) {
    $schemas = implode(', ', array_keys($promotion['schemas']));
    $promotion['tariffs'] = $DB->GetAll(
        'SELECT
            t.name, t.id, t.type, t.value, t.netvalue, t.flags, t.upceil, t.downceil
        FROM tariffs t
        WHERE t.id IN (SELECT DISTINCT tariffid
            FROM promotionassignments
            WHERE promotionschemaid IN (' . $schemas . ')
        )
        ORDER BY t.name, t.value, t.netvalue DESC'
    );
}

$layout['pagetitle'] = trans('Promotion Info: $a', htmlspecialchars($promotion['name']));

$SESSION->add_history_entry();

$SMARTY->assign('promotion', $promotion);
$SMARTY->display('promotion/promotioninfo.html');
