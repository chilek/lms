<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function queue_changed($queue)
{
    global $LMS, $SMARTY;

    $JSResponse = new xajaxResponse();
    if (empty($queue)) {
        return $JSResponse;
    }

    $templates = $LMS->GetMessageTemplatesByQueueAndType($queue, RTMESSAGE_NOTE);
    if ($templates) {
        $SMARTY->assign('templates', $templates);
        $JSResponse->assign('note-templates', 'innerHTML', $SMARTY->fetch('rt/rtmessagetemplates.html'));
        $JSResponse->assign('note-template-row', 'style', '');
    } else {
        $JSResponse->assign('note-template-row', 'style', 'display: none;');
    }

    $vid = $LMS->GetQueueVerifier($queue);

    if (empty($vid)) {
        return $JSResponse;
    }

    $userlist = $LMS->GetUserNames();

    $SMARTY->assign('userlist', $userlist);
    $SMARTY->assign('ticket', array('verifierid'=>$vid));
    $content = $SMARTY->fetch('rt/rtverifiers.html');

    $JSResponse->assign('rtverifiers', 'innerHTML', $content);

    $JSResponse->script('initAdvancedSelectsTest("#rtverifiers select")');

    return $JSResponse;
}

$LMS->RegisterXajaxFunction(array('queue_changed'));
