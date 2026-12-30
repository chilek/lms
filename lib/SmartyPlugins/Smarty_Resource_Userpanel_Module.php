<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class Smarty_Resource_Userpanel_Module extends Smarty_Resource_Custom
{
    /**
      * Fetch a template and its modification time from database
      *
      * @param string $name template name
      * @param string $source template source
      * @param integer $mtime template modification timestamp (epoch)
      * @return void
      */
    protected function fetch($name, &$source, &$mtime)
    {
        global $module_dir, $modules_dirs, $USERPANEL;

        $dir = $module_dir;

        $i = strpos($name, ':');
        if ($i === false) {
            $module = $this->userpanelModuleName($_GET['m'] ?? '');
        } else {
            [$module, $name] = explode(':', $name, 2);
            $module = $this->userpanelModuleName($module);

            foreach ($modules_dirs as $suspected_module_dir) {
                if (file_exists($suspected_module_dir . $module . DIRECTORY_SEPARATOR . 'functions.php')
                    && isset($USERPANEL->MODULES[$module])) {
                    $dir = $suspected_module_dir;
                    break;
                }
            }
        }
        $name = $this->userpanelTemplateName($name);
        if ($module === '' || $name === '') {
            $mtime = 0;
            $source = null;
            return;
        }

        $style = $this->userpanelStyleName();
        $template_path = $dir . $module . DIRECTORY_SEPARATOR . 'style' . DIRECTORY_SEPARATOR
            . $style . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $name;
        if (file_exists($template_path)) {
            $mtime = filectime($template_path);
            $source = file_get_contents($template_path);
        } else {
            $template_path = $dir . $module . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $name;
            if (file_exists($template_path)) {
                $mtime = filectime($template_path);
                $source = file_get_contents($template_path);
            } else {
                $mtime = 0;
                $source = null;
            }
        }
    }

    /**
      * Fetch a template's modification time from database
      *
      * @note implementing this method is optional. Only implement it if modification times can be accessed faster than loading the comple template source.
      * @param string $name template name
      * @return integer timestamp (epoch) the template was modified
      */
    protected function fetchTimestamp($name)
    {
        global $module_dir, $modules_dirs, $USERPANEL;

        $dir = $module_dir;

        $i = strpos($name, ':');
        if ($i === false) {
            $module = $this->userpanelModuleName($_GET['m'] ?? '');
        } else {
            [$module, $name] = explode(':', $name, 2);
            $module = $this->userpanelModuleName($module);

            foreach ($modules_dirs as $suspected_module_dir) {
                if (file_exists($suspected_module_dir . $module . DIRECTORY_SEPARATOR . 'functions.php')
                    && isset($USERPANEL->MODULES[$module])) {
                    $dir = $suspected_module_dir;
                    break;
                }
            }
        }
        $name = $this->userpanelTemplateName($name);
        if ($module === '' || $name === '') {
            return 0;
        }

        $style = $this->userpanelStyleName();
        $template_path = $dir . $module . DIRECTORY_SEPARATOR . 'style' . DIRECTORY_SEPARATOR
            .  $style . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $name;
        if (file_exists($template_path)) {
            return filectime($template_path);
        } else {
            $template_path = $dir . $module . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $name;
            if (file_exists($template_path)) {
                return filectime($template_path);
            } else {
                return 0;
            }
        }
    }

    private function userpanelModuleName($module)
    {
        $module = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $module);

        return is_string($module) ? $module : '';
    }

    private function userpanelTemplateName($name)
    {
        $name = str_replace('\\', '/', (string) $name);
        if ($name === '' || strpos($name, '..') !== false || !preg_match('/^[a-zA-Z0-9_.-]+$/D', $name)) {
            return '';
        }

        return $name;
    }

    private function userpanelStyleName()
    {
        $style = ConfigHelper::getConfig('userpanel.style', 'default');
        if (!is_string($style) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $style)) {
            return 'default';
        }

        return $style;
    }
}
