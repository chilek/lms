<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function validateManagementUrl($params)
{
    $error = null;

    if (!strlen($params['url'])) {
        $error['url'] = trans('Management URL cannot be empty!');
    } elseif (strlen($params['url']) < 7) {
        $error['url'] = trans('Management URL is too short!');
    }

    return $error;
}

function _getManagementUrls($type, $result)
{
    $lms = LMS::getInstance();
    $mgmurls = $lms->GetManagementUrls($type, $_GET['id']);

    $smarty = LMSSmarty::getInstance();
    $smarty->assign('mgmurls', $mgmurls);
    $mgmurllist = $smarty->fetch('managementurl/managementurllist.html');

    $result->assign('managementurltable', 'innerHTML', $mgmurllist);
}

function _addManagementUrl($type, $params)
{
    $result = new xajaxResponse();

    $formdata = array();
    parse_str($params, $formdata);

    $error = validateManagementUrl($formdata);

    if (!$error) {
        if (!preg_match('/^[[:alnum:]]+:\/\/.+/i', $formdata['url'])) {
            $formdata['url'] = 'http://' . $formdata['url'];
        }

        $lms = LMS::getInstance();
        $lms->AddManagementUrl($type, $_GET['id'], $formdata);

        $result->call('hideAddManagementUrl');

        _getManagementUrls($type, $result);
    } else {
        $result->call('managementUrlErrors', $error);
    }

    return $result;
}

function _delManagementUrl($type, $id)
{
    $result = new xajaxResponse();

    $lms = LMS::getInstance();
    if (in_array($id, array_column($lms->GetManagementUrls($type, $_GET['id']) ?: array(), 'id'))) {
        $lms->DeleteManagementUrl($type, $id);
    }

    _getManagementUrls($type, $result);

    return $result;
}

function _updateManagementUrl($type, $id, $params)
{
    $result = new xajaxResponse();

    $res = validateManagementUrl($params);

    $error = array();
    foreach ($res as $key => $val) {
        $error[$key . '_edit_' . $id] = $val;
    }

    if (!$error) {
        if (!preg_match('/^[[:alnum:]]+:\/\/.+/i', $params['url'])) {
            $params['url'] = 'http://' . $params['url'];
        }

        $lms = LMS::getInstance();
        if (in_array($id, array_column($lms->GetManagementUrls($type, $_GET['id']) ?: array(), 'id'))) {
            $lms->UpdateManagementUrl($type, $id, $params);
        }

        _getManagementUrls($type, $result);
    } else {
        $result->call('managementUrlErrors', $error);
    }

    return $result;
}
