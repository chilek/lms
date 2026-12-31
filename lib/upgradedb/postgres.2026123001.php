<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 *
 */

if (!$this->ResourceExists('rttickets.periodicity', LMSDB::RESOURCE_TYPE_COLUMN)) {
    $this->Execute("ALTER TABLE rttickets ADD COLUMN periodicity smallint NOT NULL DEFAULT 0");
}
