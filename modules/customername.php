<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2023 LMS Developers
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

if (!isset($_POST['id'])) {
    die;
}
if (is_array($_POST['id'])) {
    $ids = $_POST['id'];
} else {
    $ids = array($_POST['id']);
}

$customernames = array();
foreach ($ids as $id) {
    if (!($id = intval($id)) || !$LMS->checkUserCustomerPermission($id)) {
        continue;
    }
    $customername = $LMS->GetCustomerName($id);
    if (!empty($customername)) {
        $customernames[$id] = htmlspecialchars($customername);
    }
}
header('Content-Type: application/json');

if (empty($customernames)) {
    echo json_encode(array('error' => trans("Not exists")));
} else {
    echo json_encode(array('customernames' => $customernames));
}

die;
