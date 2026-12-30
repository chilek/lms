<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$LMS->UserDelete($_GET['id']);

$SESSION->redirect_to_history_entry('m=userlist');
