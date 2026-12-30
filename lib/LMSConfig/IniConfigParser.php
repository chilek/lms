<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * IniConfigParser
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class IniConfigParser implements ConfigParserInterface
{
    public const NAME = 'INI_CONFIG_PARSER';
    
    /**
     * Converts raw ini config into it's object representation
     *
     * @param array $raw_config Raw config
     * @param array $options Options
     * @return \ConfigContainer Config object
     */
    public function objectify(array $raw_config = array(), array $options = array())
    {
        $config = new ConfigContainer();
        
        foreach ($raw_config as $section_name => $section_variables) {
            $section = new ConfigSection($section_name);
            foreach ($section_variables as $variable_name => $variable_value) {
                $section->addVariable(new ConfigVariable($variable_name, $variable_value));
            }
            $config->addSection($section);
        }
        
        return $config;
    }
}
