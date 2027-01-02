<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (! $LMS->CategoryExists($_GET['id'])) {
    $SESSION->redirect('?m=rtcategorylist');
}

if (isset($_POST['category'])) {
    $category = $_POST['category'];

    $category['id'] = $_GET['id'];

    if ($category['name'] == '') {
        $error['name'] = trans('Category name must be defined!');
    }

    if (isset($category['users'])) {
        foreach ($category['users'] as $key => $value) {
            $category['owners'][] = array('id' => $key, 'value' => $value);
        }
    }

    if (!$error) {
        $DB->Execute(
            'UPDATE rtcategories SET name=?, description=?, style=? WHERE id=?',
            array(trim($category['name']),
                    $category['description'],
                    'background-color:' . $category['background-style'] . ';color:' . $category['text-style'],
                    $category['id'])
        );

        $DB->Execute('DELETE FROM rtcategoryusers WHERE categoryid=?', array($category['id']));

        if (isset($category['owners'])) {
            foreach ($category['owners'] as $val) {
                $DB->Execute(
                    'INSERT INTO rtcategoryusers(userid, categoryid) VALUES(?, ?)',
                    array($val['id'], $category['id'])
                );
            }
        }

        $SESSION->redirect('?m=rtcategoryinfo&id=' . $category['id']);
    }

    $users = $LMS->GetUserNames();

    foreach ($users as $user) {
        $user['owner'] = isset($category['users'][$user['id']]);
        $category['nowners'][] = $user;
    }
    $category['owners'] = $category['nowners'];
} else {
    $category = $LMS->GetCategory($_GET['id']);
}

$layout['pagetitle'] = trans('Category Edit: $a', htmlspecialchars($category['name']));

$SESSION->add_history_entry();

$SMARTY->assign('users', $LMS->getUserNamesIndexedById());
$SMARTY->assign('category', $category);
$SMARTY->assign('error', $error);
$SMARTY->display('rt/rtcategoryedit.html');
