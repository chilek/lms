<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * UseraddHandler
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 * @author Tomasz Chiliński <tomasz.chilinski@chilan.com>
 */
class UseraddHandler
{
    /**
     * Example of additional validation
     *
     * @param mixed $hook_data
     * @return mixed
     */
    public function useraddValidationBeforeSubmit($hook_data)
    {
        if (strpos($hook_data['useradd']['firstname'], 'X') !== 0) {
            $hook_data['error']['firstname'] = 'Firstname must start with "X" ;-)';
        }
        return $hook_data;
    }
    
    /**
     * Example of additional logging
     *
     * @param mixed $hook_data
     * @return null
     */
    public function useraddAfterSubmit($hook_data)
    {
        error_log("User with id $hook_data added");
        return $hook_data;
    }
}
