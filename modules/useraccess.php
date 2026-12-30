<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */


$LMS->UserAccess(intval($_GET['id']), intval($_GET['access']));

$SESSION->redirect_to_history_entry();
