<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

// Checking if connection is from allowed IP
$clientIp = Utils::getClientIp();
if ($clientIp === '' || !Utils::isAllowedIP($clientIp, ConfigHelper::getConfig('phpui.allow_from', ''))) {
    header('HTTP/1.1 403 Forbidden');
    echo '<!DOCTYPE html>
        <html><head>
        <title>403 Forbidden</title>
        </head><body>
        <h1>Forbidden</h1>
        You don\'t have permission to access '
        . htmlspecialchars((string) $_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8') . '
        on this server.<p>
        <hr>
        ' . $_SERVER['SERVER_SIGNATURE'] . '
        </body></html>';
    exit(0);
}
