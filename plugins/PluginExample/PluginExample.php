<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * PluginExample
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 * @author Tomasz Chiliński <tomasz.chilinski@chilan.com>

 */
class PluginExample extends LMSPlugin
{
    const PLUGIN_NAME = 'Plugin Example';
    const PLUGIN_DESCRIPTION = 'Plugin Example';
    const PLUGIN_DOC_URL = 'https://lms-plus.org';
    const PLUGIN_AUTHOR = 'Maciej Lew &lt;maciej.lew.1987@gmail.com&gt;,<br>Tomasz Chiliński &lt;tomasz.chilinski@chilan.com&gt;';
    const PLUGIN_SOFTWARE_VERSION = '1.0.0';

    public function registerHandlers()
    {
        $this->handlers = array(
            'welcome_on_load' => array(
                'class' => 'WelcomeHandler',
                'method' => 'welcomeOnLoad'
            ),
            'useradd_validation_before_submit' => array(
                'class' => 'UseraddHandler',
                'method' => 'useraddValidationBeforeSubmit'
            ),
            'useradd_after_submit' => array(
                'class' => 'UseraddHandler',
                'method' => 'useraddAfterSubmit'
            ),
        );
    }
}
