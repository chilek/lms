<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
$schema = $DB->GetRow(
    'SELECT s.promotionid, s.deleted, COUNT(a.id) AS assignments
    FROM promotionschemas s
    LEFT JOIN assignments a ON a.promotionschemaid = s.id
    WHERE s.id = ?
    GROUP BY s.promotionid, s.deleted',
    array($id)
);

if (empty($schema['assignments'])) {
    if ($SYSLOG) {
        $args = array(
            SYSLOG::RES_PROMOSCHEMA => $id,
            SYSLOG::RES_PROMO => $schema['promotionid'],
        );
        $SYSLOG->AddMessage(SYSLOG::RES_PROMOSCHEMA, SYSLOG::OPER_DELETE, $args);
    }
} elseif ($SYSLOG) {
    $args = array(
        SYSLOG::RES_PROMOSCHEMA => $id,
        SYSLOG::RES_PROMO => $schema['promotionid'],
        'deleted' => 1,
    );
    $SYSLOG->AddMessage(SYSLOG::RES_PROMOSCHEMA, SYSLOG::OPER_UPDATE, $args);
}

if ($SYSLOG) {
    $assigns = $DB->GetAll(
        'SELECT id, tariffid FROM promotionassignments WHERE promotionschemaid = ?',
        array($id)
    );
    if (!empty($assigns)) {
        foreach ($assigns as $assign) {
            $args[SYSLOG::RES_PROMOASSIGN] = $assign['id'];
            $args[SYSLOG::RES_TARIFF] = $assign['tariffid'];
            $SYSLOG->AddMessage(SYSLOG::RES_PROMOASSIGN, SYSLOG::OPER_DELETE, $args);
        }
    }
}

if (empty($schema['assignments'])) {
    $attachments = $DB->GetAll(
        'SELECT *
        FROM promotionattachments
        WHERE promotionschemaid = ?',
        array(
            $id,
        )
    );
    if (!empty($attachments)) {
        $schema_dir = STORAGE_DIR . DIRECTORY_SEPARATOR . 'promotionschemas' . DIRECTORY_SEPARATOR . $id;
        foreach ($attachments as $attachment) {
            $filename = $schema_dir . DIRECTORY_SEPARATOR . $attachment['filename'];
            @unlink($filename);
        }
        rrmdir($schema_dir);
    }

    $DB->Execute('DELETE FROM promotionschemas WHERE id = ?', array($id));
} else {
    $DB->Execute('UPDATE promotionschemas SET deleted = 1 WHERE id = ?', array($id));
}

$SESSION->redirect('?m=promotioninfo&id=' . $schema['promotionid']);
