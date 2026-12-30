<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
$schema = $DB->GetRow('SELECT * FROM promotionschemas WHERE id = ?', array($id));
if ($schema) {
    $DB->Execute(
        'INSERT INTO promotionschemas (name, description, data, length, promotionid, datefrom, dateto, disabled)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        array(
            $schema['name'] . ' (' . trans('copy') . ')',
            $schema['description'],
            $schema['data'],
            $schema['length'],
            $schema['promotionid'],
            $schema['datefrom'],
            $schema['dateto'],
            $schema['disabled'],
        )
    );
    $schemaid = $DB->GetLastInsertID('promotionschemas');
    $DB->Execute('
        INSERT INTO promotionassignments (promotionschemaid, tariffid, data, optional, label, orderid)
        SELECT ?, tariffid, data, optional, label, orderid
        FROM promotionassignments WHERE promotionschemaid = ?', array($schemaid, $schema['id']));
    $SESSION->redirect('?m=promotioninfo&id=' . $schema['promotionid']);
}

$SESSION->redirect('?m=promotionlist');
