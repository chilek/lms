<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$cid = $document['customerid'];

$assignments = $LMS->GetCustomerAssignments($cid);
$customernodes = $LMS->GetCustomerNodes($cid);
$tariffs = $LMS->GetTariffs();

unset($customernodes['total']);

if ($customernodes) {
    foreach ($customernodes as $idx => $row) {
        $customernodes[$idx]['net'] = $DB->GetRow('SELECT *, inet_ntoa(address) AS ip FROM networks WHERE address = (inet_aton(mask) & ?)', array($row['ipaddr']));
    }
}

if ($customeraccounts = $DB->GetAll(
    'SELECT
        passwd.*,
        domains.name AS domain
    FROM passwd
    LEFT JOIN domains ON (domainid = domains.id)
    WHERE passwd.ownerid = ?
    ORDER BY login',
    array($cid)
)) {
    foreach ($customeraccounts as $idx => $account) {
        $customeraccounts[$idx]['aliases'] = $DB->GetCol(
            'SELECT login FROM aliases a 
            LEFT JOIN aliasassignments aa ON a.id = aa.aliasid
            WHERE aa.accountid = ?',
            array($account['id'])
        );
        /*// create random password
        $pass = '';
        for ($i = 0; $i < 8; $i++)
               $pass .= substr('0123456789abcdefghijklmnopqrstuvwxyz', rand(0,36), 1);
        $customeraccounts[$idx]['password'] = $pass;
        */
    }
}

$SMARTY->assign(
    array(
        'customernodes' => $customernodes,
        'assignments' => $assignments,
        'tariffs' => $tariffs,
        'customeraccounts' => $customeraccounts,
        'document' => $document,
        'engine' => $engine,
    )
);

$output = $SMARTY->fetch(DOC_DIR . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $engine['name'] . DIRECTORY_SEPARATOR . $engine['template']);
