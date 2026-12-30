<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * UserRightsConfigProvider
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 * @author Tomasz Chiliński <tomasz.chilinski@chilan.com>
 */
class UserRightsConfigProvider implements ConfigProviderInterface
{
    public const NAME = 'USER_RIGHTS_CONFIG_PROVIDER';
    
    /**
     * Return user rights array
     *
     * @param array $options Associative array of options
     * @return array
     */
    public function load(array $options = array())
    {
        if (!isset($options['user_id'])) {
            throw new Exception('User id not set. Cannot find user rights config!');
        }
        $id = $options['user_id'];
        $db = LMSDB::getInstance();
        $rights = $db->GetOne('SELECT rights FROM users WHERE id = ?', array($id));
        $rights = empty($rights) ? array() : explode(',', $rights);

        return array($rights);
    }
}
