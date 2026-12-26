<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2020 LMS Developers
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

if (isset($_GET['oper'])) {
    $customerId = $_GET['oper'] == 'add'
        ? $_POST['customerid']
        : $DB->GetOne(
            'SELECT customerid FROM customernotes WHERE id = ?',
            [intval($_GET['oper'] == 'del' ? $_GET['id'] : $_POST['noteid'])]
        );
    if (!$LMS->checkUserCustomerPermission(intval($customerId))) {
        die('[]');
    }

    switch ($_GET['oper']) {
        case 'add':
            if ($noteid = $LMS->addCustomerNote($_POST)) {
                die(json_encode($LMS->getCustomerNote($noteid)));
            }
            break;
        case 'update':
            if ($LMS->updateCustomerNote($_POST)) {
                die(json_encode($LMS->getCustomerNote($_POST['noteid'])));
            }
            break;
        case 'del':
            $LMS->delCustomerNote($_GET['id']);
            break;
    }
}

die('[]');
