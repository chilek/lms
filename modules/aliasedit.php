<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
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

function AliasExists($login, $domain)
{
    global $DB;
    return (bool)$DB->GetOne('SELECT id FROM aliases WHERE login = ? AND domainid = ?', array($login, $domain));
}

function AccountExists($login, $domain)
{
    global $DB;
    return (bool)$DB->GetOne('SELECT id FROM passwd WHERE login = ? AND domainid = ?', array($login, $domain));
}

$aliasold = $DB->GetRow('SELECT a.id, a.login, a.domainid, d.name AS domain
		FROM aliases a JOIN domains d ON (a.domainid = d.id)
		WHERE a.id = ?', array(intval($_GET['id'])));

if (!$aliasold) {
    $SESSION->redirect_to_history_entry();
}

$ownerId = $DB->GetOne(
    'SELECT d.ownerid FROM aliases a JOIN domains d ON d.id = a.domainid WHERE a.id = ?',
    [intval($_GET['id'])]
);
if ($ownerId && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}

$layout['pagetitle'] = trans('Alias Edit: $a', $aliasold['login'] .'@'. $aliasold['domain']);

if (isset($_POST['alias'])) {
    $alias = $_POST['alias'];
    $alias['id'] = $aliasold['id'];
    $alias['login'] = trim($alias['login']);
    $alias['accounts'] = $SESSION->get('aliasaccounts') ?: array();
    $alias['mailforwards'] = $SESSION->get('aliasmailforwards') ?: array();

    if (!isset($alias['domainalias'])) {
        if ($alias['login'] == '') {
            $error['login'] = trans('You have to specify alias name!');
        } elseif (!preg_match('/^[a-z0-9._-]+$/', $alias['login'])) {
                $error['login'] = trans('Login contains forbidden characters!');
        }
    } else {
        $alias['login'] = '';
    }
    if (!$alias['domainid']) {
        $error['domainid'] = trans('You have to select domain for alias!');
    } elseif (($ownerId = $DB->GetOne('SELECT ownerid FROM domains WHERE id = ?', [intval($alias['domainid'])])) && !$LMS->checkUserCustomerPermission($ownerId)) {
        $error['domainid'] = trans('You have to select domain for alias!');
    } elseif ($alias['login'] != $aliasold['login'] || $alias['domainid'] != $aliasold['domainid']) {
        if (AliasExists($alias['login'], $alias['domainid'])) {
            $error['login'] = trans('Alias with that login name already exists in that domain!');
        } elseif (AccountExists($alias['login'], $alias['domainid'])) {
            $error['login'] = trans('Account with that login name already exists in that domain!');
        }
    }

    if (!empty($_GET['delaccount'])) {
        unset($alias['accounts'][intval($_GET['delaccount'])]);
    }

    if ($alias['accountid'] && !isset($alias['accounts'][$alias['accountid']])) {
        if ($account = $DB->GetRow('SELECT p.id, p.login, d.name AS domain
				FROM passwd p, domains d WHERE p.domainid = d.id
					AND p.id = ?', array(intval($alias['accountid'])))) {
            $alias['accounts'][$account['id']] = $account;
        }
    }

    if (!empty($_GET['delmailforward'])) {
        $key = array_search($_GET['delmailforward'], $alias['mailforwards'], true);
        if ($key !== false) {
            unset($alias['mailforwards'][$key]);
        }
    }

    if ($alias['mailforward'] && (!is_array($alias['mailforwards']) || !in_array($alias['mailforward'], $alias['mailforwards']))) {
        $alias['mailforwards'][] = $alias['mailforward'];
    }

    if (empty($_GET['addaccount']) && empty($_GET['delaccount'])
        && empty($_GET['addmailforward']) && empty($_GET['delmailforward'])
        && empty($alias['accounts']) && empty($alias['mailforwards'])) {
        $error['accountid'] = trans('You have to select destination account!');
        $error['mailforward'] = trans('You have to specify forward e-mail!');
    }

    if (!$error && empty($_GET['addaccount']) && empty($_GET['delaccount'])
        && empty($_GET['addmailforward']) && empty($_GET['delmailforward'])) {
        $started = $DB->BeginTrans() !== false;
        $saved = $started && $DB->Execute(
            'UPDATE aliases SET login = ?, domainid = ? WHERE id = ?',
            array($alias['login'], $alias['domainid'], $alias['id'])
        ) !== false && $DB->Execute(
            'DELETE FROM aliasassignments WHERE aliasid = ?',
            array($alias['id'])
        ) !== false;

        foreach ($alias['accounts'] as $account) {
            $saved = $saved && $DB->Execute(
                'INSERT INTO aliasassignments (aliasid, accountid) VALUES (?, ?)',
                array($alias['id'], $account['id'])
            ) === 1;
        }
        foreach ($alias['mailforwards'] as $mailforward) {
            $saved = $saved && $DB->Execute(
                'INSERT INTO aliasassignments (aliasid, mail_forward) VALUES (?, ?)',
                array($alias['id'], $mailforward)
            ) === 1;
        }
        if ($saved && $DB->CommitTrans() !== false) {
            $SESSION->remove('aliasaccounts');
            $SESSION->remove('aliasmailforwards');
            $SESSION->redirect('?m=aliaslist');
        } else {
            if ($started) {
                $DB->RollbackTrans();
            }
            $error['accountid'] = trans('Operation failed!');
        }
    }
} else {
    $alias = $aliasold;
    $alias['accounts'] = $DB->GetAllByKey('SELECT p.id, p.login, d.name AS domain
			FROM passwd p JOIN domains d ON (p.domainid = d.id)
			WHERE p.id IN (SELECT accountid FROM aliasassignments
				WHERE aliasid = ? AND mail_forward=\'\')', 'id', array($alias['id'])) ?: array();
    $mailforwards = $DB->GetAllByKey(
        'SELECT mail_forward
			FROM aliasassignments WHERE aliasid = ? AND accountid IS NULL AND mail_forward <> \'\' 
			ORDER BY mail_forward',
        'mail_forward',
        array($alias['id'])
    );
    $alias['mailforwards'] = array();
    if (!empty($mailforwards)) {
        foreach ($mailforwards as $mailforward => $idx) {
            $alias['mailforwards'][] = $mailforward;
        }
    }
    if ($alias['login'] == '') {
        $alias['domainalias'] = true;
    }
}

if (isset($alias['accounts']) && count($alias['accounts'])) {
    $where = 'AND passwd.id NOT IN (' . implode(',', array_keys($alias['accounts'])) . ')';
}

$accountlist = $DB->GetAll('SELECT passwd.id, login, domains.name AS domain 
			FROM passwd, domains 
			WHERE domainid = domains.id '
            . ($where ?? '')
            . ' ORDER BY login, domains.name');

$SESSION->add_history_entry();
$SESSION->save('aliasaccounts', $alias['accounts']);
$SESSION->save('aliasmailforwards', $alias['mailforwards']);

$SMARTY->assign('alias', $alias);
$SMARTY->assign('error', $error);
$SMARTY->assign('accountlist', $accountlist);
$SMARTY->assign('domainlist', $DB->GetAll('SELECT id, name FROM domains WHERE ownerid IS NULL OR ownerid IN (SELECT id FROM customerview) ORDER BY name'));
$SMARTY->display('alias/aliasedit.html');
