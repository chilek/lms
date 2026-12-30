<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$USERPANEL->AddModule(
    trans('Documents'),    // Display name
    'documents',         // Module name - must be the same as directory name
    trans('Document management'), // Tip
    15,         // Priority
    trans('This module allows to manage documents'),   // Description
    array(      // Array of submenus in LMS
        'documentlist' => array(
            'name' => trans('Documents to review'),
            'link' => '?m=documentlist&s=2',
            'tip' => trans('Documents which require your review'),
            'prio' => 40,
        ),
    ),
    'lms-ui-icon-document fa-fw'
);

require_once('UserpanelDocumentHandler.php');
$document_handler = new UserpanelDocumentHandler($DB, $SMARTY, $SESSION->id ?? null);

$USERPANEL->registerCallback('documents', function ($db, $smarty, $mod_dir) use ($document_handler) {
    $document_warnings = $document_handler->getDocumentWarnings();
    if (empty($document_warnings)) {
        return '';
    }
    $smarty->assign('document_warnings', $document_warnings);

    global $module_dir;
    $old_module_dir = $module_dir;
    $module_dir = $mod_dir;

    $html = $smarty->fetch('module:documents-callback-handler.html');

    $module_dir = $old_module_dir;

    return $html;
});
