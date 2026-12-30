<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

check_file_uploads();

include(ConfigHelper::getConfig('phpui.import_config', 'cashimportcfg.php'));

if (isset($_POST['fileupload'])) {
    $result = handle_file_uploads('files', $error);
    extract($result);
    $SMARTY->assign('fileupload', $fileupload);

    if (!isset($patterns) || !is_array($patterns)) {
        $error['files'] = trans('Configuration error. Patterns array not found!');
        include(MODULES_DIR . DIRECTORY_SEPARATOR . 'cashimport.php');
        die;
    }

    if (empty($files)) {
        $error['files'] = trans('No files selected!');
    } else {
/*
        foreach ($files as $file) {
            if (strpos(mime_content_type($tmppath . DIRECTORY_SEPARATOR . $file['name']), 'text') !== 0) {
                $error['files'] = trans('Non plain text file detected!');
            }
        }
 */
        if (isset($error['files'])) {
            include(MODULES_DIR . DIRECTORY_SEPARATOR . 'cashimport.php');
            die;
        }
    }

    foreach ($files as $file) {
        $filename = $file['name'];
        $filecontent = file_get_contents($tmppath . DIRECTORY_SEPARATOR . $filename);

        $error[$filename] = $LMS->CashImportParseFile($filename, $filecontent, $patterns);
    }

    // deletes uploaded files
    if (!empty($tmppath)) {
        rrmdir($tmppath);
    }

    $SMARTY->clearAssign('fileupload');

    if (ConfigHelper::checkConfig('cashimport.autocommit')) {
        $LMS->CashImportCommit();
    }

    include(MODULES_DIR . DIRECTORY_SEPARATOR . 'cashimport.php');
    die;
} elseif (isset($_FILES['file'])) { // upload errors
    switch ($_FILES['file']['error']) {
        case 1:
        case 2:
            $error['file'] = trans('File is too large.');
            break;
        case 3:
            $error['file'] = trans('File upload has finished prematurely.');
            break;
        case 4:
            $error['file'] = trans('Path to file was not specified.');
            break;
        default:
            $error['file'] = trans('Problem during file upload.');
            break;
    }
}

$layout['pagetitle'] = trans('Cash Operations Import');

$SESSION->add_history_entry();

$sourcefiles = $DB->GetAll('SELECT s.*, u.name AS username,
    (SELECT COUNT(*) FROM cashimport WHERE sourcefileid = s.id) AS count
    FROM sourcefiles s
    LEFT JOIN vusers u ON (u.id = s.userid)
    ORDER BY s.idate DESC LIMIT 10');

$SMARTY->assign('error', $error);
if (!ConfigHelper::checkConfig('phpui.big_networks')) {
    $SMARTY->assign('customerlist', $LMS->GetCustomerNames());
}
$SMARTY->assign('sourcelist', $LMS->getCashSources());
$SMARTY->assign('sourcefiles', $sourcefiles);
$SMARTY->display('cash/cashimport.html');
