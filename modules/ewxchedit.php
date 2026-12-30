<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!empty($_GET['action'])) {
    if ($_GET['action'] == 'remove') {
        $DB->Execute(
            'UPDATE netdevices SET channelid = NULL WHERE id = ? AND channelid = ?',
            array($_GET['devid'], $_GET['id'])
        );
    } else if ($_GET['action'] == 'add' && !empty($_POST['devid'])) {
        $DB->Execute(
            'UPDATE netdevices SET channelid = ? WHERE id = ?',
            array($_GET['id'], $_POST['devid'])
        );
    }

    $SESSION->redirect_to_history_entry();
}

if (!($channel = $DB->GetRow('SELECT * FROM ewx_channels WHERE id = ?', array($_GET['id'])))) {
        $SESSION->redirect('?m=ewxchlist');
}

$layout['pagetitle'] = trans('Channel Edit: $a', htmlspecialchars($channel['name']));

if (isset($_POST['channel'])) {
    $channel = $_POST['channel'];

    foreach ($channel as $key => $value) {
        $channel[$key] = trim($value);
    }

    $channel['id'] = $_GET['id'];

    if ($channel['name'] == '') {
        $error['name'] = trans('Channel name is required!');
    } else if (mb_strlen($channel['name']) > 32) {
        $error['name'] = trans('Channel name too long!');
    }

    if ($channel['upceil'] == '') {
            $channel['upceil'] = trans('This field must contain number greater than 8!');
    } else if (!preg_match('/^[0-9]+$/', $channel['upceil'])) {
            $error['upceil'] = trans('Integer value expected!');
    } else if ($channel['upceil'] < 8) {
            $error['upceil'] = trans('This field must contain number greater than 8!');
    }

    if ($channel['downceil'] == '') {
            $channel['downceil'] = trans('This field must contain number greater than 8!');
    } else if (!preg_match('/^[0-9]+$/', $channel['downceil'])) {
            $error['downceil'] = trans('Integer value expected!');
    } else if ($channel['downceil'] < 8) {
            $error['downceil'] = trans('This field must contain number greater than 8!');
    }

    if ($channel['upceil_n']) {
        if (!preg_match('/^[0-9]+$/', $channel['upceil_n'])) {
            $error['upceil_n'] = trans('Integer value expected!');
        } else if ($channel['upceil_n'] < 8) {
            $error['upceil_n'] = trans('This field must contain number greater than 8!');
        }
    }

    if ($channel['downceil_n']) {
        if (!preg_match('/^[0-9]+$/', $channel['downceil_n'])) {
                $error['downceil_n'] = trans('Integer value expected!');
        } else if ($channel['downceil_n'] < 8) {
                $error['downceil_n'] = trans('This field must contain number greater than 8!');
        }
    }

    if (!$error) {
        $DB->Execute(
            'UPDATE ewx_channels SET name=?, upceil=?, downceil=?,
			upceil_n=?, downceil_n=?, halfduplex=? WHERE id=?',
            array($channel['name'],
                    $channel['upceil'],
                    $channel['downceil'],
                    !empty($channel['upceil_n']) ? $channel['upceil_n'] : null,
                    !empty($channel['downceil_n']) ? $channel['downceil_n'] : null,
                    !empty($channel['halfduplex']) ? 1 : null,
                $channel['id'],
            )
        );

        $SESSION->redirect('?m=ewxchinfo&id=' . $channel['id']);
    }

    $SMARTY->assign('error', $error);
}

$SMARTY->assign('channel', $channel);
$SMARTY->display('ewxch/ewxchedit.html');
