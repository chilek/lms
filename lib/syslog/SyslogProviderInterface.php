<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

namespace Lms\SYSLOG;

interface SyslogProviderInterface
{
    public function newTransaction($module, $userid): void;

    public function addMessage(int $resource, int $operation, array $data, array $keys): void;
}
