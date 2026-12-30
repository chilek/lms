<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

function smarty_function_document_address($params, $template)
{
    $result = '';

    $lines = document_address(array(
        'name' => $params['name'],
        'address' => $params['address'],
        'street' => $params['street'],
        'zip' => $params['zip'],
        'postoffice' => $params['postoffice'],
        'city' => $params['city'],
    ));

    foreach ($lines as &$line) {
        $line = htmlspecialchars($line, ENT_QUOTES, 'UTF-8', false);
    }
    unset($line);

    $result .= implode('<br>', $lines);

    return $result;
}
