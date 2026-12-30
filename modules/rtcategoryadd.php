<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (isset($_POST['category'])) {
    $category = $_POST['category'];

    if ($category['name']=='' && $category['description']=='') {
        $SESSION->redirect('?m=rtcategorylist');
    }

    if ($category['name'] == '') {
        $error['name'] = trans('Category name must be defined!');
    }

    if ($category['name'] != '' && $LMS->GetCategoryIdByName($category['name'])) {
        $error['name'] = trans('Category with specified name already exists!');
    }

    if (isset($category['users'])) {
        foreach ($category['users'] as $key => $value) {
            $category['owners'][] = array('id' => $key, 'value' => $value);
        }
    }

    if (!$error) {
        $DB->Execute(
            'INSERT INTO rtcategories (name, description, style) VALUES (?, ?, ?)',
            array(
                trim($category['name']),
                $category['description'],
                'background-color:' . $category['background-style'] . ';color:' . $category['text-style'],
            )
        );

        $id = $DB->GetLastInsertId('rtcategories');

        if (isset($category['owners']) && $id) {
            foreach ($category['owners'] as $val) {
                $DB->Execute(
                    'INSERT INTO rtcategoryusers(userid, categoryid) VALUES(?, ?)',
                    array($val['id'], $id)
                );
            }
        }

        $SESSION->redirect('?m=rtcategoryinfo&id=' . $id);
    }
} elseif (isset($_GET['id'])) {
    $category = $LMS->GetCategory($_GET['id']);
    $category['name'] = trans('$a (clone)', $category['name']);
    $category['users'] = array_filter(
        Utils::array_column($category['owners'], null, 'id'),
        function ($user) {
            return $user['owner'] > 0;
        }
    );
}

$users = $LMS->GetUserNames();

foreach ($users as $user) {
    $user['owner'] = isset($category['users'][$user['id']]);
    $category['nowners'][] = $user;
}
$category['owners'] = $category['nowners'];

$layout['pagetitle'] = trans('New Category');

$SESSION->add_history_entry();

$SMARTY->assign('users', $LMS->getUserNamesIndexedById());
$SMARTY->assign('category', $category);
$SMARTY->assign('error', $error);
$SMARTY->display('rt/rtcategoryadd.html');
