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

if ($api) {
    if (!isset($_POST['in'])) {
        $SESSION->close();
        die;
    }
    $netnodedata = json_decode(base64_decode($_POST['in']), true);
} else {
    $LMS->InitXajax();
    include(MODULES_DIR . DIRECTORY_SEPARATOR . 'geocodexajax.inc.php');
    $SMARTY->assign('xajax', $LMS->RunXajax());

    if (isset($_POST['netnode'])) {
        $netnodedata = $_POST['netnode'];
    }
}


require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'customercontacttypes.php');

if (isset($netnodedata)) {
    if ($netnodedata['name'] == '') {
        $error['name'] = trans('Network node name is required!');
    }

    $contacts = [];
    validate_customer_phones($netnodedata, $contacts, $error);
    validate_customer_emails($netnodedata, $contacts, $error);
    $netnodedata['contacts'] = $contacts;

    if ($api) {
        if (isset($netnodedata['division'])) {
            $division = $LMS->GetDivisionByName($netnodedata['division']);
            if (empty($division)) {
                $error['divisionid'] = trans('Division is required!');
            } else {
                $netnodedata['divisionid'] = $division['id'];
            }
        } else {
            $error['divisionid'] = trans('Division is required!');
        }
    } elseif ($netnodedata['divisionid'] == '-1') {
        $error['divisionid'] = trans('Division is required!');
    }

    if (!strlen($netnodedata['projectid']) && !empty($netnodedata['project'])) {
        $project = $LMS->GetProjectByName($netnodedata['project']);
        if (empty($project)) {
            $netnodedata['projectid'] = -1;
        } else {
            $netnodedata['projectid'] = $project['id'];
        }
    }

    if (!empty($netnodedata['location_country_id'])) {
        Localisation::setSystemLanguage($LMS->getCountryCodeById($netnodedata['location_country_id']));
    }
    if ($netnodedata['location_zip'] && !check_zip($netnodedata['location_zip'])) {
        $error['location_zip'] = trans('Incorrect ZIP code!');
    }
    Localisation::resetSystemLanguage();

    if (in_array($netnodedata['ownership'], array(NET_ELEMENT_OWNERSHIP_SHARED, NET_ELEMENT_OWNERSHIP_FOREIGN))) { // węzeł współdzielony lub obcy
        if (!strlen(trim($netnodedata['coowner']))) {
            $error['coowner'] = trans('Co-owner identifier is required');
        }
    }

    if (isset($netnodedata['terc']) && isset($netnodedata['simc']) && isset($netnodedata['ulic'])) {
        $teryt = $LMS->TerytToLocation($netnodedata['terc'], $netnodedata['simc'], $netnodedata['ulic']);
        $netnodedata['teryt'] = 1;
        $netnodedata['location_state'] = $teryt['location_state'];
        $netnodedata['location_state_name'] = $teryt['location_state_name'];
        $netnodedata['location_city'] = $teryt['location_city'];
        $netnodedata['location_city_name'] = $teryt['location_city_name'];
        $netnodedata['location_street'] = $teryt['location_street'];
        $netnodedata['location_street_name'] = $teryt['location_street_name'];
    }

    if (!empty($netnodedata['ownerid']) && (!$LMS->CustomerExists($netnodedata['ownerid']) || !$LMS->checkUserCustomerPermission($netnodedata['ownerid']))) {
        $error['ownerid'] = trans('Customer doesn\'t exist!');
    }

    if (intval($netnodedata['lastinspectiontime']) > time()) {
        $error['lastinspectiontime'] = trans('Date from the future not allowed!');
    }

    if (empty($netnodedata['ownerid']) && !ConfigHelper::checkPrivilege('full_access')
        && !empty($netnodedata['location_city_name']) && ($netnodedata['location_country_id'] == 2 || empty($netnodedata['location_country_id']))
        && (!isset($netnodedata['teryt']) || empty($netnodedata['location_city'])) && $LMS->isTerritState($netnodedata['location_state_name'])) {
        $terytRequired = ConfigHelper::getConfig('phpui.teryt_required', 'false');
        if ($terytRequired === 'error') {
            $terytRequired = true;
        } elseif ($terytRequired !== 'warning') {
            $terytRequired = ConfigHelper::checkValue($terytRequired);
        }
        if (is_bool($terytRequired) && $terytRequired) {
            $error['netnode[teryt]'] = trans('TERYT address is required!');
        } elseif ($terytRequired === 'warning' && !isset($warnings['netnode-teryt-'])) {
            $warning['netnode[teryt]'] = trans('TERYT address recommended!');
        }
    }

    $allow_empty_streets = ConfigHelper::checkConfig('teryt.allow_empty_streets', true);
    $allow_empty_building_numbers = ConfigHelper::checkConfig('teryt.allow_empty_building_numbers', true);
    if (empty($netnodedata['ownerid']) && !empty($netnodedata['teryt'])) {
        if ($allow_empty_streets && empty($netnodedata['location_street'])
            || $allow_empty_building_numbers && !strlen($netnodedata['location_house'])) {
            if (!strlen($netnodedata['longitude'])) {
                $error['netnode[longitude]'] = trans('Longitude and latitude cannot be empty!');
            }
            if (!strlen($netnodedata['latitude'])) {
                $error['netnode[latitude]'] = trans('Longitude and latitude cannot be empty!');
            }
        }
    }

    if (!$error && !$warning) {
        if ($netnodedata['projectid'] == -1) {
            $netnodedata['projectid'] = $LMS->AddProject($netnodedata);
        } elseif (empty($netnodedata['projectid'])) {
            $netnodedata['projectid'] = null;
        }

        $netnodeid = $LMS->NetNodeAdd($netnodedata);

        if ($api) {
            if ($netnodeid) {
                header('Content-Type: application/json');
                echo json_encode(array('id' => $netnodeid));
            }
            $SESSION->close();
            die;
        }

        $SESSION->redirect('?m=netnodeinfo&id=' . $netnodeid);
    } elseif ($api) {
        header('Content-Type: application/json');
        echo json_encode($error);
        $SESSION->close();
        die;
    }

    if (!empty($netnodedata['ownerid'])) {
        $netnodedata['address_id'] = $netnodedata['customer_address_id'];
    }

    $SMARTY->assign('error', $error);
} else {
    $netnodedata = array();
    $netnodedata['uip'] = 0;
    $netnodedata['miar'] = 0;
    $netnodedata['invprojectid'] = '-2'; // no investment project selected
    $netnodedata['ownership'] = NET_ELEMENT_OWNERSHIP_OWN;
    if (isset($_GET['customerid']) && $LMS->checkUserCustomerPermission(intval($_GET['customerid']))) {
        $netnodedata['ownerid'] = $_GET['customerid'];
        $netnodedata['ownership'] = NET_ELEMENT_OWNERSHIP_FOREIGN;
    }
}

$layout['pagetitle'] = trans('New Net Device Node');

if (!empty($netnodedata['ownerid']) && $LMS->checkUserCustomerPermission($netnodedata['ownerid'])) {
    $addresses = $LMS->getCustomerAddresses($netnodedata['ownerid']);
    $LMS->determineDefaultCustomerAddress($addresses);
    $SMARTY->assign('addresses', $addresses);
}

$SMARTY->assign('netnode', $netnodedata);
$SMARTY->assign('divisions', $LMS->GetDivisions());
$SMARTY->assign('NNprojects', $LMS->GetProjects());
$SMARTY->assign('foreign_entities', Utils::getForeignEntities());

$SMARTY->display('netnode/netnodemodify.html');
