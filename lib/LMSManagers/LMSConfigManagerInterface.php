<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSConfigManagerInterface
 *
 */
interface LMSConfigManagerInterface
{
    public function GetConfigSections();

    public function ConfigOptionExists($params);

    public function GetConfigDefaultType($option);

    public function CheckOption($option, $value, $type);

    public function GetConfigVariable($config_id);

    public function DeleteConfigOption($id);

    public function cloneConfigs($params);

    public function importConfigs($params);

    public function getRelatedDivisions($id);

    public function getRelatedUsers($id, $divisionid = null);

    public function getRelatedOptions($id);

    public function getOptionHierarchy($id);

    public function addConfigOption($option);

    public function editConfigOption($option);

    public function getParentOption($id);

    public function toggleConfigOption($id);

    public function getConfigSectionsByPattern($sectionNamePattern);
}
