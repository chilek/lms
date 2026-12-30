<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function module_main()
{
    global $DB,$LMS,$SESSION,$SMARTY;

    if (isset($_POST['confirm_old']) && $SESSION->validatePostToken()) {
         $DB->Execute('UPDATE nodes SET warning=0 WHERE ownerid = ?', array($SESSION->id));
    } elseif ($DB->GetOne('SELECT MAX(warning) FROM vnodes WHERE ownerid = ?', array($SESSION->id))) {
        $warning = $LMS->GetCustomerMessage($SESSION->id);
        $SMARTY->assign('warning', $warning);
    }


    if (isset($_POST['confirm']) && $SESSION->validatePostToken()) {
        $confirm = $_POST['confirm'];
        UserpanelNoticeHandler::getInstance()->markNoticeAsDelivered($confirm);
        $SESSION->redirect('?m=notices');
    } else {
        $notices = $DB->GetAllByKey(
            'SELECT
                m.subject,
                m.cdate,
                (CASE WHEN mi.body IS NULL THEN m.body ELSE mi.body END) AS body,
                m.type,
                m.contenttype,
                mi.id,
                mi.messageid,
                mi.destination,
                mi.status,
                mi.lastdate,
                mi.lastreaddate
            FROM customers c
            JOIN messageitems mi ON mi.customerid = c.id
            JOIN messages m ON m.id = mi.messageid
            WHERE m.type IN ?
                AND c.id = ?
            ORDER BY mi.status asc, m.cdate desc',
            'messageid',
            array(
                array(MSG_USERPANEL, MSG_USERPANEL_URGENT,),
                $SESSION->id,
            )
        );
        if (!empty($notices)) {
            foreach ($notices as &$notice) {
                $notice['body'] = UserpanelNoticeHandler::formatBody($notice['body'], $notice['contenttype']);
            }
            unset($notice);
            $attachments = $DB->GetAll(
                'SELECT
                    c.messageid,
                    f.*
                FROM filecontainers c
                JOIN files f ON f.containerid = c.id
                WHERE c.messageid IN ?',
                array(
                    array_keys($notices),
                )
            );
            if (!empty($attachments)) {
                foreach ($attachments as $attachment) {
                    if (!isset($notices[$attachment['messageid']]['attachments'])) {
                        $notices[$attachment['messageid']]['attachments'] = array();
                    }
                    $notices[$attachment['messageid']]['attachments'][$attachment['id']] = $attachment;
                }
            }
        }

        $SMARTY->assign('notices', $notices);
    }

    if (isset($_POST['confirm_urgent']) && $SESSION->validatePostToken()) {
        $notice_handler = UserpanelNoticeHandler::getInstance();
        $notice_handler->markNoticeAsDelivered($_POST['confirm_urgent']);
        if (isset($_GET['ajax'])) {
            header('Content-Type: application/json');
            print json_encode(array(
                'urgent_notice' => $notice_handler->getUrgentNotice(),
                'unread_notices' => $notice_handler->getUnreadNotices(),
            ));
            return;
        }
        $SESSION->redirect('?m=notices');
    }
    $SMARTY->display('module:notices.html');
}

function module_attachmentview()
{
    global $DB, $SESSION;

    if (!isset($_GET['id'])) {
        die;
    }

    $attachmentid = intval($_GET['id']);

    $attachment = $DB->GetRow(
        'SELECT
            f.*
        FROM files f
        JOIN filecontainers c ON c.id = f.containerid
        JOIN messages m ON m.id = c.messageid
        JOIN messageitems mi ON mi.messageid = m.id
        WHERE mi.customerid = ?
            AND m.type IN ? AND f.id = ?',
        array(
            $SESSION->id,
            array(MSG_USERPANEL, MSG_USERPANEL_URGENT),
            $attachmentid,
        )
    );
    if (empty($attachment)) {
        die;
    }

    $filename = DOC_DIR . DIRECTORY_SEPARATOR . substr($attachment['md5sum'], 0, 2) . DIRECTORY_SEPARATOR . $attachment['md5sum'];
    USERPANEL::sendAttachment($filename, $attachment['filename'], $attachment['contenttype']);
    die;
}

function setNoticeRead($noticeid)
{
    $db = LMSDB::getInstance();
    $result = new xajaxResponse();

    $notice_handler = UserpanelNoticeHandler::getInstance();
    $notice_handler->markNoticeAsRead($noticeid);
    $unread_notices = $notice_handler->getUnreadNotices();
    if (empty($unread_notices)) {
        $result->script("$('.lms-userpanel-notices').removeClass('lms-userpanel-icon-warning');");
    }

    return $result;
}

$LMS->InitXajax();
$LMS->RegisterXajaxFunction('setNoticeRead');
$SMARTY->assign('xajax', $LMS->RunXajax());
