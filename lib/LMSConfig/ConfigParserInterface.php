<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * ConfigParserInterface
 *
 * @author Maciej Lew <maciej.lew.1987@gmail.com>
 */
interface ConfigParserInterface
{
    public function objectify(array $raw_config = array(), array $options = array());
}
