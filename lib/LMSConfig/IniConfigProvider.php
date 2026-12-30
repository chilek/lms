<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * IniConfigProvider
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class IniConfigProvider implements ConfigProviderInterface
{
    public const NAME = 'INI_CONFIG_PROVIDER';
    
    /**
     * Loads ini file and returns it as raw config
     *
     * Avaliable options are:
     * ini_file_path - path to ini file
     *
     * By default searches for ini file in defined CONFIG_FILE path.
     *
     * @param array $options Associative array of options
     * @return array Raw config
     * @throws Exception Throws exception when unable to read ini file
     */
    public function load(array $options = array())
    {
        $ini_file_path = CONFIG_FILE;
        
        if (isset($options['ini_file_path'])) {
            $ini_file_path = $options['ini_file_path'];
        }
        
        if (!is_readable($ini_file_path)) {
            throw new Exception('Unable to read ini file!');
        }
        
        return parse_ini_file($ini_file_path, true);
    }
}
