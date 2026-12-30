<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);

if ($id) {
    $assignments = $DB->GetOne(
        'SELECT COUNT(a.id) FROM assignments a
        JOIN promotionschemas s ON s.id = a.promotionschemaid
        WHERE s.promotionid = ?',
        array($id)
    );

    if (empty($assignments)) {
        if ($SYSLOG) {
            $args = array(
                SYSLOG::RES_PROMO => $id,
            );
            $SYSLOG->AddMessage(SYSLOG::RES_PROMO, SYSLOG::OPER_DELETE, $args);
        }
    } elseif ($SYSLOG) {
        $args = array(
            SYSLOG::RES_PROMO => $id,
            'deleted' => 1,
        );
        $SYSLOG->AddMessage(SYSLOG::RES_PROMO, SYSLOG::OPER_UPDATE, $args);
    }
    if ($SYSLOG) {
        unset($args['deleted']);
        $schemas = $DB->GetAll(
            'SELECT s.id, COUNT(a.id) AS assignments
            FROM promotionschemas s
            LEFT JOIN assignments a ON a.promotionschemaid = s.id
            WHERE s.promotionid = ?
            GROUP BY s.id',
            array_values($args)
        );
        if (!empty($schemas)) {
            foreach ($schemas as $schema) {
                $args[SYSLOG::RES_PROMOSCHEMA] = $schema['id'];
                if (empty($schema['assignments'])) {
                    $SYSLOG->AddMessage(SYSLOG::RES_PROMOSCHEMA, SYSLOG::OPER_DELETE, $args);
                } else {
                    $SYSLOG->AddMessage(SYSLOG::RES_PROMOSCHEMA, SYSLOG::OPER_UPDATE, $args);
                }
                $assigns = $DB->GetCol(
                    'SELECT id FROM promotionassignments
                    WHERE promotionschemaid = ?',
                    array($schema['id'])
                );
                if (!empty($assigns)) {
                    foreach ($assigns as $assign) {
                        $args[SYSLOG::RES_PROMOASSIGN] = $assign;
                        $SYSLOG->AddMessage(SYSLOG::RES_PROMOASSIGN, SYSLOG::OPER_DELETE, $args);
                    }
                }
            }
        }
    }
    if (empty($assignments)) {
        $attachments = $DB->GetAll(
            'SELECT a.*
            FROM promotionattachments a
            WHERE a.promotionid = ?
                OR a.promotionschemaid IN (
                    SELECT s.id
                    FROM promotionschemas s
                    WHERE s.id = a.promotionschemaid
                        AND s.promotionid = ?
                )',
            array(
                $id,
                $id,
            )
        );
        if (!empty($attachments)) {
            $promo_dir = STORAGE_DIR . DIRECTORY_SEPARATOR . 'promotions' . DIRECTORY_SEPARATOR . $id;
            $schema_dir = STORAGE_DIR . DIRECTORY_SEPARATOR . 'promotionschemas';
            $schemaids = array();
            foreach ($attachments as $attachment) {
                if (empty($attachment['promotionid'])) {
                    $schemaid = $attachment['promotionschemaid'];
                    $filename = $schema_dir . DIRECTORY_SEPARATOR
                        . $schemaid . DIRECTORY_SEPARATOR
                        . $attachment['filename'];
                    $schemaids[$schemaid] = true;
                } else {
                    $filename = $promo_dir . DIRECTORY_SEPARATOR . $attachment['filename'];
                }
                @unlink($filename);
            }
            rrmdir($promo_dir);
            foreach (array_keys($schemaids) as $schemaid) {
                rrmdir($schema_dir . DIRECTORY_SEPARATOR . $schemaid);
            }
        }
        $DB->Execute('DELETE FROM promotions WHERE id = ?', array($id));
    } else {
        $DB->Execute('UPDATE promotions SET deleted = 1 WHERE id = ?', array($id));
    }
}

$SESSION->redirect('?m=promotionlist');
