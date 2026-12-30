<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class EtherCodes
{
    private static $producers = array();

    public static function GetProducer($mac)
    {
        $mac = strtoupper(str_replace(':', '-', substr($mac, 0, 8)));

        if (empty(self::$producers)) {
            $maclines = @file(LIB_DIR . DIRECTORY_SEPARATOR . 'ethercodes.txt', FILE_SKIP_EMPTY_LINES | FILE_IGNORE_NEW_LINES);
            if (!empty($maclines)) {
                foreach ($maclines as $line) {
                    [$prefix, $producer] = explode(':', $line);
                    self::$producers[$prefix] = $producer;
                }
            }
        }

        return $mac && isset(self::$producers[$mac]) ? self::$producers[$mac] : '';
    }
}
