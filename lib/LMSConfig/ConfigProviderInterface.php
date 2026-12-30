<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * ConfigProviderInterface
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
interface ConfigProviderInterface
{
    public function load(array $options = array());
}
