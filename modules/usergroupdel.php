<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$LMS->UsergroupDelete($_GET['id']);

$SESSION->redirect('?m=usergrouplist');
