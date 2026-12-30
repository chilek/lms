<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (!isset($_GET['action'])) {
    die;
}
$action = $_GET['action'];

switch ($action) {
    case 'get-geoportal-link':
        $latitude = filter_var($_GET['latitude'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $longitude = filter_var($_GET['longitude'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $geoportalMapUrl = ConfigHelper::getConfig('geoportal.map_url', 'https://mapy.geoportal.gov.pl/imap/Imgp_2.html?composition=default&bbox=');
        $geoportalDefaultMapZoom = ConfigHelper::getConfig('geoportal.default_map_zoom', 100);
        //converts URL containing coordinates in latitude/longitude format to Geoportal BBOX (EPSG:2180)
        $mapPosition = Utils::convertToGeoportalCoordinates($latitude, $longitude);
        $pos = array(
            'xMin' => number_format($mapPosition[0] - $geoportalDefaultMapZoom, 6, '.', ''),
            'xMax' => number_format($mapPosition[0] + $geoportalDefaultMapZoom, 6, '.', ''),
            'yMin' => number_format($mapPosition[1] - $geoportalDefaultMapZoom, 6, '.', ''),
            'yMax' => number_format($mapPosition[1] + $geoportalDefaultMapZoom, 6, '.', ''),
        );

        $SESSION->redirect($geoportalMapUrl . $pos['xMin'] . ',' . $pos['yMin'] . ',' . $pos['xMax'] . ',' . $pos['yMax']);
        break;
    case 'get-sidusis-link':
        $latitude = filter_var($_GET['latitude'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $longitude = filter_var($_GET['longitude'], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        $sidusisMapUrl = ConfigHelper::getConfig('uke.sidusis_map_url', 'https://internet.gov.pl/map/?center=');
        $sidusisDefaultMapZoom = ConfigHelper::getConfig('uke.sidusis_default_map_zoom', 20);
        //converts URL containing coordinates in latitude/longitude format to SIDUSIS (EPSG:3857) format
        $mapPosition = Utils::convertToSidusisCoordinates($latitude, $longitude);
        $pos = array(
            'x' => number_format($mapPosition[0], 6, '.', ''),
            'y' => number_format($mapPosition[1], 6, '.', ''),
        );
        $SESSION->redirect($sidusisMapUrl . $pos['x'] . ';' . $pos['y'] . '&zoom=' . $sidusisDefaultMapZoom);
        break;
    case 'geocoding':
        if (!isset($_POST['address'])) {
            die('[]');
        }
        $address = json_decode(base64_decode($_POST['address']), true);
        if (empty($address)) {
            die('[]');
        }
        $coordinates = $LMS->getCoordinatesForAddress($address);
        if (empty($coordinates)) {
            die('[]');
        }
        die(json_encode($coordinates));
        break;
    default:
        break;
}
