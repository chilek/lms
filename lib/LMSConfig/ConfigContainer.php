<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * ConfigContainer
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class ConfigContainer
{
    /**
     * @var ConfigSection[] Config sections
     */
    private $config_sections;
    
    /**
     * Constructs config sections container
     */
    public function __construct()
    {
        $this->config_sections = array();
    }
    
    /**
     * Adds config section to sections container
     *
     * @param ConfigSection $section Config sections to add
     */
    public function addSection(ConfigSection $section)
    {
        $this->config_sections[$section->getSectionName()] = $section;
    }
    
    /**
     * Adds multiple config sections to sections container
     *
     * @param ConfigSection[] $sections Config sections to add
     */
    public function addSections(array $sections)
    {
        foreach ($sections as $section) {
            $this->addSection($section);
        }
    }
    
    /**
     * Returns config section
     *
     * @param string $section_name
     * @return ConfigSection
     * @throws Exception Throws exception when section is unknown
     */
    public function getSection($section_name)
    {
        if (isset($this->config_sections[$section_name])) {
            return $this->config_sections[$section_name];
        } else {
            throw new Exception('Unknown config section!');
        }
    }
    
    /**
     * Return config sections
     *
     * @return ConfigSection[]
     */
    public function getSections()
    {
        return $this->config_sections;
    }
    
    public function getSubSections($section_name)
    {
        return array_filter(
            array_keys(array_map(
                function ($config_section) use ($section_name) {
                    return $config_section->getSectionName();
                },
                $this->config_sections
            )),
            function ($config_section_name) use ($section_name) {
                if (strpos($config_section_name, $section_name) === 0) {
                    $section_suffix = mb_substr($config_section_name, mb_strlen($section_name));
                    return preg_match('/^-[[:alnum:]]+:[a-z0-9_-]+$/', $section_suffix) === 1;
                } else {
                    return false;
                }
            }
        );
    }

    /**
     * Checks if section exists
     *
     * @param string $section_name
     * @return boolean
     */
    public function hasSection($section_name)
    {
        return isset($this->config_sections[$section_name]);
    }
}
