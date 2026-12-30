<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * WelcomeHandler
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
class WelcomeHandler
{
    /**
     * Example handler that does nothing
     *
     * @param mixed $hook_data
     */
    public function welcomeOnLoad($hook_data)
    {
        error_log('welcome on load hook triggered');
        return $hook_data;
    }
}
