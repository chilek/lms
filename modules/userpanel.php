<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if (file_exists(ConfigHelper::getConfig('directories.userpanel_dir') . "/lib/LMS.setup.php")) {
    include(ConfigHelper::getConfig('directories.userpanel_dir') . "/lib/LMS.setup.php");
}
