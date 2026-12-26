<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2016 LMS Developers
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

$layout['pagetitle'] = trans('Price lists');

$pricelist = $_POST['pricelist'] ?? null;
$error = array();

if (isset($_GET['id'])) {
    $pricelist_id = (int) $_GET['id'];
}

/*!
 * \brief Build groups based on array forwarded as parameter.
 *
 * WARNING !
 * You will not see effect when group have one price within himself.
 *
 * \param  array &$result handle to array
 * \return array
 */
function buildGroups(&$result)
{
    $groups = array();

    foreach ($result as $groupName => $content) {
        if (count($content) == 1) {
            $groups[$groupName] = $content;
        } else {
            foreach ($content as $price => $groupContent) {
                $groups[$groupName." ($price)"][$price] = $groupContent;
            }
        }
    }

    return $groups;
}


/*!
 * \brief Delete pricelist prefix groups from database by pricelist id.
 *
 * \param int $id pricelist id to clear
 */
function clearPricelist($id)
{
    $DB = LMSDB::getInstance();
    return $DB->Execute(
        "DELETE FROM
                     voip_prefix_groups
                  WHERE
                     id in (SELECT prefix_group_id
                            FROM voip_price_groups
                            WHERE voip_tariff_id = ?)",
        array($id)
    );
}

/*!
 * \brief Change text to asociative array.
 *
 * \param string $row single row to parse
 * \return array associative array with paremeters
 */
function parseRow($row)
{
    $pattern = '(?<prefix>.*)\|' .
               '(?<name>.*)\|' .
               '(?<unitsize>.*)\|' .
               '(?<purchase>.*)\|' .
               '(?<sell>.*)';

    $row = str_replace("\r", '', $row);
    preg_match('/^'.$pattern.'$/', $row, $matches);

    foreach ($matches as $k => $v) {
        if (is_numeric($k)) {
            unset($matches[$k]);
        }
    }

    return $matches;
}

function loadFromFile($list_id)
{
    $prefixList = array();
    $error      = array();
    $result     = [];
    $lines      = file($_FILES['file']['tmp_name']);

    if (empty($lines)) {
        return 1;
    }

    while (($line = next($lines)) !== false) {
        if (trim($line) === '') {
            continue;
        }

        $row    = parseRow($line);
        if (!isset($row['prefix'], $row['name'], $row['sell'])
            || strlen($row['prefix']) > 30 || !is_numeric($row['sell'])
            || !is_finite((float) $row['sell'])
        ) {
            return 1;
        }
        $name   = $row['name'];
        $prefix = $row['prefix'];
        $sell   = $row['sell'];

        $result[$name][$sell][] = $prefix;

        // CHECK FOR DUPLICATE PREFIXES
        if (isset($prefixList[$prefix])) {
            $error['duplicate_item'][] = $prefix;
        } else {
            $prefixList[$prefix] = $name;
        }
    }

    if ($error) {
        return $error;
    }
    if (!$result) {
        return 1;
    }

    $DB = LMSDB::getInstance();
    $groups = buildGroups($result);

    // -----------------------------------------------------
    // GENERATE INSERT QUERY TO `voip_prefix_groups` TABLE
    // -----------------------------------------------------
    $values = [];
    foreach ($groups as $groupName => $prefixArray) {
        $values[] = (string) $groupName;
        $values[] = '';
    }
    if ($DB->Execute(
        'INSERT INTO voip_prefix_groups (name, description) VALUES '
            . implode(',', array_fill(0, count($groups), '(?, ?)')),
        $values
    ) <= 0) {
        return 1;
    }

    // -----------------------------------------------------
    // GENERATE INSERT QUERY TO `voip_prefixes` TABLE
    // -----------------------------------------------------
    $groupHelperArray = $DB->GetAllByKey("SELECT id, name FROM voip_prefix_groups", "name");
    $values = [];
    foreach ($groups as $groupName => $v) {
        if (!isset($groupHelperArray[$groupName]['id'])) {
            return 1;
        }
        foreach ($v as $prefixArray) {
            foreach ($prefixArray as $singlePrefix) {
                $values[] = $singlePrefix;
                $values[] = $groupHelperArray[$groupName]['id'];
            }
        }
    }
    if ($DB->Execute(
        'INSERT INTO voip_prefixes (prefix, groupid) VALUES '
            . implode(',', array_fill(0, intdiv(count($values), 2), '(?, ?)')),
        $values
    ) <= 0) {
        return 1;
    }

    // -----------------------------------------------------
    // CREATE TARIFFS
    // -----------------------------------------------------
    $values = [];
    foreach ($groups as $groupName => $prefixArray) {
        $values[] = $groupHelperArray[$groupName]['id'];
        $values[] = $list_id;
        $values[] = key($prefixArray);
        $values[] = 60;
    }
    if ($DB->Execute(
        'INSERT INTO voip_price_groups (prefix_group_id, voip_tariff_id, price, unitsize) VALUES '
            . implode(',', array_fill(0, count($groups), '(?, ?, ?, ?)')),
        $values
    ) <= 0) {
        return 1;
    }

    return 0;
}

if ((!empty($pricelist) || isset($_GET['action']) && $_GET['action'] == 'delete')
    && !AccessRights::getInstance()->checkRights('voiptariffrules', (array) $LMS->GetUserRights(Auth::GetCurrentUser()))) {
    access_denied();
}

if (isset($_GET['action']) && $_GET['action'] == 'delete') {
    clearPricelist($pricelist_id);

    $DB->Execute('DELETE FROM voip_tariffs WHERE id = ?', array($pricelist_id));
    unset($pricelist_id);
} else if (!empty($pricelist)) {
    $pricelist_exists = $DB->GetOne(
        "SELECT id
                                     FROM voip_tariffs
                                     WHERE
                                        name = ? AND
                                        id != ?",
        array($pricelist['name'], (int) $pricelist_id)
    );

    if (!$pricelist['name']) {
        $error['name'] = trans("Price list name is required!");
    } else if ($pricelist_exists) {
        $error['name'] = trans("Price list with specified name already exists!");
    }

    if (empty($_FILES['file']['name']) && !$pricelist_id) {
        $error['file'] = trans('Price list must contain at least one group!');
    }

    if (!$error) {
        $DB->BeginTrans();

        if ($pricelist_id == null) {
            $DB->Execute("INSERT INTO voip_tariffs (name, description)
                         VALUES (?, ?)", array($pricelist['name'], $pricelist['description']));
            $pricelist_id = $DB->GetOne("SELECT id FROM voip_tariffs WHERE name = ?", array($pricelist['name']));
        } else {
            $DB->Execute('UPDATE
                             voip_tariffs SET name = ?, description = ?
                          WHERE
                             id = ?', array($pricelist['name'], $pricelist['description'], $pricelist_id));
        }

        $file_err = 0;
        if (!empty($_FILES['file']['name'])) {
            $affected = clearPricelist($pricelist_id);
            $file_err = $affected === false || $affected < 0 ? 1 : loadFromFile($pricelist_id);
        }

        if (!$file_err) {
            $DB->CommitTrans();
        } else {
            $SMARTY->assign('file_err', $file_err);
            $error['file'] = trans("Incorrect value!");
            $DB->RollbackTrans();
        }
    }

    unset($pricelist);
}

if (isset($_GET['id']) && $pricelist_id) {
    $tmp_rule = $DB->GetAll('SELECT
                                 t.id as tariffid, t.name, t.description,
                                 p.price, p.unitsize, g.id as groupid, g.name as groupname
                             FROM
                                 voip_tariffs t
                                 left join voip_price_groups p on t.id = p.voip_tariff_id
                                 left join voip_prefix_groups g on g.id = p.prefix_group_id
                             WHERE
                                 t.id = ?', array($pricelist_id));
    $pricelist = array();
    foreach ($tmp_rule as $v) {
        $gid = $v['groupid'];

        $pricelist['group'][$gid] = array('id'    => $gid,
                                          'name'  => $v['groupname'],
                                          'price' => $v['price'],
                                          'units' => $v['unitsize']);
    }

    $pricelist['id'] = $tmp_rule[0]['tariffid'];
    $pricelist['description'] = $tmp_rule[0]['description'];
    $pricelist['name'] = $tmp_rule[0]['name'];
}

$SMARTY->assign('pricelist', $pricelist);
$SMARTY->assign('price_list', $DB->GetAll('SELECT id, name FROM voip_tariffs'));
$SMARTY->assign('error', $error);
$SMARTY->display('voipaccount/voippricelist.html');
