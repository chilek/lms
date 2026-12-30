<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * UserRightsConfigParser
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 * @author Tomasz Chiliński <tomasz.chilinski@chilan.com>
 */
class UserRightsConfigParser implements ConfigParserInterface
{
    public const NAME = 'USER_RIGHTS_CONFIG_PARSER';
    
    /**
     * Converts user rights array into it's object representation
     *
     * @param array $raw_config Raw config
     * @param array $options Associative array of options
     * @return \ConfigContainer Config object
     */
    public function objectify(array $raw_config = array(), array $options = array())
    {
        $config = new ConfigContainer();

        $rights = $raw_config[0];

        $access = AccessRights::getInstance();
        $variables = array();

        foreach ($rights as $right) {
            if ($right === 'full_access') {
                $variables[] = new ConfigVariable('superuser', true);
            }
            if ($access->checkPrivilege($right)) {
                $variables[] = new ConfigVariable($right, true);
            }
        }

        $section = new ConfigSection('privileges');
        $section->addVariables($variables);
        $config->addSection($section);

        return $config;
    }
}
