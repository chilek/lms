<?php

/**
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

header('Content-Type: text/html');

if (!isset($_GET['variable'])) {
    die;
}

$description = Utils::LoadMarkdownDocumentation($_GET['variable']);
if (empty($description)) {
    die;
}

die(Utils::MarkdownToHtml($description));
