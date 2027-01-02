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
        $errorCount = $DB->GetErrorCount();
        if ($DB->BeginTrans() === false) {
            die(trans('Database errors occurred!'));
        }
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
            if ($LMS->DeleteFileContainers('messageid', $id, false) === false) {
                $LMS->rollbackAttachmentChanges();
                die(trans('Cannot delete file!'));
            }
        }
        $DB->Execute(
            'DELETE FROM messages
            WHERE id = ?
                AND NOT EXISTS (SELECT 1 FROM messageitems i WHERE i.messageid = messages.id)',
            array($id)
        );
        if (!$LMS->commitAttachmentChanges($errorCount)) {
            die(trans('Database errors occurred!'));
        }
    }
} elseif (isset($_POST['marks'])) {
    $ids = Utils::filterIntegers($_POST['marks']);
    if (!empty($ids)) {
        $errorCount = $DB->GetErrorCount();
        if ($DB->BeginTrans() === false) {
            die(trans('Database errors occurred!'));
        }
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
                if ($LMS->DeleteFileContainers('messageid', $messageId, false) === false) {
                    $LMS->rollbackAttachmentChanges();
                    die(trans('Cannot delete file!'));
                }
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
        if (!$LMS->commitAttachmentChanges($errorCount)) {
            die(trans('Database errors occurred!'));
        }
    }
}

$SESSION->redirect_to_history_entry();
