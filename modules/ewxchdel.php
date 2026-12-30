<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$DB->Execute('DELETE FROM ewx_channels WHERE id = ?', array(intval($_GET['id'])));

$SESSION->redirect_to_history_entry();
