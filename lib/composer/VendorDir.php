<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2026 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
 */

namespace Lms\Composer;

use Composer\Script\Event;
use Composer\Util\Filesystem;
use Composer\Util\Platform;
use RuntimeException;

class VendorDir
{
    public static function setVendorDir(Event $event): void
    {
        Platform::putEnv('COMPOSER_VENDOR_DIR', $event->getComposer()->getConfig()->get('vendor-dir'));
    }

    public static function syncVendorAssets(Event $event): void
    {
        $vendorDir = $event->getComposer()->getConfig()->get('vendor-dir');
        $root = dirname(__DIR__, 2);
        $filesystem = new Filesystem();
        $assets = [
            'css/fontawesome/less' => 'fortawesome/font-awesome/less',
            'css/fontawesome/webfonts' => 'fortawesome/font-awesome/webfonts',
            'js/clipboardjs' => 'zenorocha/clipboardjs/dist',
            'js/galleria' => 'galleriajs/galleria/dist',
            'js/input-autogrow' => 'westonganger/input-autogrow/dist',
            'js/jquery' => 'components/jquery',
            'js/jquery-chosen' => 'harvesthq/chosen',
            'js/jquery-datatables' => 'datatables/datatables',
            'js/jquery-datatables-responsive' => 'drmonty/datatables-responsive',
            'js/jquery-datetimepicker' => 'xdan/datetimepicker',
            'js/jquery-simple-combobox' => 'ivkremer/jquery-simple-combobox',
            'js/jqueryui' => 'components/jqueryui',
            'js/mousetrap' => 'ccampbell/mousetrap',
            'js/select2' => 'select2/select2/dist',
            'js/sprintf' => 'alexei/sprintf.js/dist',
            'js/tinymce' => 'tinymce/tinymce',
        ];

        $aliases = [
            'js/clipboard.min.js' => 'clipboardjs/clipboard.min.js',
            'js/input-autogrow.min.js' => 'input-autogrow/input-autogrow.min.js',
            'js/sprintf.min.js' => 'sprintf/sprintf.min.js',
            'js/sprintf.min.js.map' => 'sprintf/sprintf.min.js.map',
        ];

        foreach ($aliases as $path => $target) {
            $target = dirname($path) . '/' . $target;
            $assets[$path] = $assets[dirname($target)] . '/' . basename($target);
        }

        // Validate every source and destination before replacing any existing link.
        $links = [];
        $archiveLinks = [];
        foreach ($assets as $path => $asset) {
            $link = $root . '/' . $path;
            $target = $vendorDir . '/' . $asset;
            if (!file_exists($target)) {
                throw new RuntimeException('Missing Composer asset: ' . $target);
            }
            $links[$path] = $aliases[$path] ?? $filesystem->findShortestPath($link, $target);
            if (!is_link($link) && file_exists($link)) {
                // Older ZIP archives may contain a symlink target as an ordinary file.
                $legacyTarget = $filesystem->findShortestPath($link, $root . '/vendor/' . $asset);
                $aliasTarget = $aliases[$path] ?? $legacyTarget;
                $maxLength = max(strlen($legacyTarget), strlen($aliasTarget)) + 1;
                if (!is_file($link) || !is_readable($link)
                    || !in_array(file_get_contents($link, false, null, 0, $maxLength), [$legacyTarget, $aliasTarget], true)) {
                    throw new RuntimeException('Cannot replace existing file or directory: ' . $link);
                }
                $archiveLinks[$path] = true;
            }
        }

        foreach ($links as $path => $target) {
            $link = $root . '/' . $path;
            $filesystem->ensureDirectoryExists(dirname($link));
            if (is_link($link)) {
                if (readlink($link) === $target) {
                    continue;
                }
                $filesystem->unlink($link);
            } elseif (isset($archiveLinks[$path])) {
                $filesystem->unlink($link);
            }
            if (!symlink($target, $link)) {
                throw new RuntimeException('Could not create Composer asset link: ' . $link);
            }
        }
    }
}
