<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$taxrateadd = $_POST['taxrateadd'] ?? null;

if (is_array($taxrateadd) && count($taxrateadd)) {
    foreach ($taxrateadd as $idx => $key) {
        $taxrateadd[$idx] = trim($key);
    }

    if ($taxrateadd['label']=='' && $taxrateadd['value']=='') {
        $SESSION->redirect('?m=taxratelist');
    }

    if ($taxrateadd['label'] == '') {
        $error['label'] = trans('Tax rate label is required!');
    } elseif (strlen($taxrateadd['label'])>16) {
        $error['label'] = trans('Label is too long (max.16)!');
    }

    $taxrateadd['value'] = str_replace(',', '.', $taxrateadd['value']);
    if (!is_numeric($taxrateadd['value'])) {
        $error['value'] = trans('Tax rate value is not numeric!');
    } elseif ($taxrateadd['value']<0 || $taxrateadd['value']>100) {
        $error['value'] = trans('Incorrect tax rate percentage value (0-100)!');
    }

    if (!$taxrateadd['taxed']) {
        $taxrateadd['taxed'] = 0;
    }

    if (!$taxrateadd['taxed'] && $taxrateadd['value']!=0) {
        $error['value'] = trans('Incorrect tax rate percentage value (non-zero value and taxing not checked)!');
    }

    if (!empty($taxrateedit['validfrom'])) {
            $validfrom = date_to_timestamp($taxrateedit['validfrom']);
        if (empty($validfrom)) {
                $error['validfrom'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
        }
    } else {
        $validfrom = 0;
    }

    if (!empty($taxrateedit['validto'])) {
            $validto = date_to_timestamp($taxrateedit['validto']);
        if (empty($validto)) {
                $error['validto'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
        }
    } else {
        $validto = 0;
    }

    if (!$error) {
        $args = array(
            'label' => $taxrateadd['label'],
            'value' => $taxrateadd['value'],
            'taxed' => $taxrateadd['taxed'],
            'reversecharge' => isset($taxrateadd['reversecharge']) ? intval($taxrateadd['reversecharge']) : 0,
            'validfrom' => $validfrom,
            'validto' => $validto,
        );
        $DB->Execute('INSERT INTO taxes (label, value, taxed, reversecharge, validfrom, validto)
				VALUES (?,?,?,?,?,?)', array_values($args));

        if ($SYSLOG) {
            $args[SYSLOG::RES_TAX] = $DB->GetLastInsertID('taxes');
            $SYSLOG->AddMessage(SYSLOG::RES_TAX, SYSLOG::OPER_ADD, $args);
        }

        if (!isset($taxrateadd['reuse'])) {
            $SESSION->redirect('?m=taxratelist');
        }
        unset($taxrateadd['label']);
        unset($taxrateadd['value']);
        unset($taxrateadd['validfrom']);
        unset($taxrateadd['validto']);
    }
}

$layout['pagetitle'] = trans('New Tax Rate');

$SESSION->add_history_entry();

$SMARTY->assign('taxrateadd', $taxrateadd);
$SMARTY->assign('error', $error);
$SMARTY->display('taxrate/taxrateadd.html');
