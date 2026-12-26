<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2017 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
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
