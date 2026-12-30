<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * UiConfigParser
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class UiConfigParser implements ConfigParserInterface
{
    public const NAME = 'UI_CONFIG_PARSER';

    /**
     * Converts raw ui config into it's object representation
     *
     * @param array $raw_config Raw config
     * @param array $options Associative array of options
     * @return \ConfigContainer Config object
     */
    public function objectify(array $raw_config = array(), array $options = array())
    {
        $config = new ConfigContainer();
        $sections = array();

        foreach ($raw_config as $sectionkey => $section) {
            foreach ($section as $varkey => $section_variable) {
                $section_name = $sectionkey;
                $variable_name = $section_variable['var'];
                $variable_value = $section_variable['value'];
                $variable_comment = $section_variable['description'];
                $variable = new ConfigVariable($variable_name, $variable_value, $variable_comment);
                if (isset($sections[$section_name])) {
                    $sections[$section_name][] = $variable;
                } else {
                    $sections[$section_name] = array($variable);
                }
            }
            unset($section_variable);
        }
        unset($section);

        foreach ($sections as $section_name => $section_variables) {
            $section = new ConfigSection($section_name);
            $section->addVariables($section_variables);
            $config->addSection($section);
        }

        return $config;
    }
}
