<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/*!
 * \class Kd_node
 * \brief Assistant class for Kd_tree.
 */
class Kd_node
{

    public $loc   = null;
    public $left  = null;
    public $right = null;

    public function __construct(?array $p = null)
    {
        if ($p) {
            $this->loc = $p;
        }
    }
}
