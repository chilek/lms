<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

global $SMARTY;

if (isset($_POST['document'])) {
/* short example of errors handling

    $error['notes'] = 'Error';
    $result = 'Error';
    return;
*/
} else { // AJAX request
    // Variables accessible in AJAX request
    // $customerid    - selected customer ID
    // $JSResponse  - xajaxResponse object
}

$result = $SMARTY->fetch(DOC_DIR . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $engine['name'] . DIRECTORY_SEPARATOR . 'plugin.html');
