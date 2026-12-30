<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

// register smarty extensions

class Smarty_Resource_Userpanel_Setup_Module extends Smarty_Resource_Custom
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
        global $module_dir;
        $template = explode(':', $name);
        $template_path = $module_dir . $template[0] . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $template[1];
        if (file_exists($template_path)) {
            $mtime = filectime($template_path);
            $source = file_get_contents($template_path);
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
        global $module_dir;
        $template = explode(':', $name);
        $template_path = $module_dir . $template[0] . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $template[1];
        if (file_exists($template_path)) {
            return filectime($template_path);
        } else {
            return 0;
        }
    }
}
