<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$customerFilter = ' AND (customerid IS NULL OR customerid IN (SELECT id FROM customerview))';

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if ($id) {
        $DB->BeginTrans();
        if (isset($_GET['customerid'])) {
            $DB->Execute(
                'DELETE FROM messageitems
                WHERE messageid = ?
                    AND customerid = ?' . $customerFilter,
                array(
                    $id,
                    $_GET['customerid'],
                )
            );
        } else {
            $DB->Execute('DELETE FROM messageitems WHERE messageid = ?' . $customerFilter, array($id));
        }
        if (!$DB->GetOne('SELECT 1 FROM messageitems WHERE messageid = ?', array($id))) {
            $LMS->DeleteFileContainers('messageid', $id, false);
        }
        $DB->Execute(
            'DELETE FROM messages
            WHERE id = ?
                AND NOT EXISTS (SELECT 1 FROM messageitems i WHERE i.messageid = messages.id)',
            array($id)
        );
        $LMS->commitAttachmentChanges();
    }
} elseif (isset($_POST['marks'])) {
    $ids = Utils::filterIntegers($_POST['marks']);
    if (!empty($ids)) {
        $DB->BeginTrans();
        if (isset($_GET['customerid'])) {
            $DB->Execute(
                'DELETE FROM messageitems
                WHERE messageid IN ?
                    AND customerid = ?' . $customerFilter,
                array(
                    $ids,
                    $_GET['customerid'],
                )
            );
        } else {
            $DB->Execute(
                'DELETE FROM messageitems WHERE messageid IN ?' . $customerFilter,
                array(
                    $ids,
                )
            );
        }
        foreach ($ids as $messageId) {
            if (!$DB->GetOne('SELECT 1 FROM messageitems WHERE messageid = ?', array($messageId))) {
                $LMS->DeleteFileContainers('messageid', $messageId, false);
            }
        }
        $DB->Execute(
            'DELETE FROM messages
            WHERE id IN ?
                AND NOT EXISTS (SELECT 1 FROM messageitems i WHERE i.messageid = messages.id)',
            array(
                $ids,
            )
        );
        $LMS->commitAttachmentChanges();
    }
}

$SESSION->redirect_to_history_entry();
