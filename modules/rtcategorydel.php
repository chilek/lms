<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!$LMS->CategoryExists($_GET['id'])) {
    $layout['pagetitle'] = trans('Remove category ID: $a', sprintf("%04d", $_GET['id']));
    $body = '<p>' . trans('Specified ID is not proper or does not exist!') . '</p>';
    $body .= '<a HREF="?' . $SESSION->get_history_entry() . '">' . trans('Back') . '</a></p>';
    $SMARTY->assign('body', $body);
    $SMARTY->display('dialog.html');
} else {
    $category = intval($_GET['id']);

    $DB->Execute('DELETE FROM rtcategories WHERE id=?', array($category));
    $userpanel_rtcategories = $DB->GetOne('SELECT value FROM uiconfig WHERE section = \'userpanel\' AND var = \'default_categories\'');

    // Remove userpanel helpdesk default category
    if (!empty($userpanel_rtcategories)) {
        $cats = array_filter(
            explode(',', $userpanel_rtcategories),
            function ($elem) use ($category) {
                return $elem != $category;
            }
        );
        $DB->Execute('UPDATE uiconfig SET value = ? WHERE section = \'userpanel\' AND var = \'default_categories\'', array(implode(',', $cats)));
    }

    $SESSION->redirect('?m=rtcategorylist');
}
