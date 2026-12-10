<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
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

function smarty_function_location_address(array $params, $template)
{
    $address = isset($params['address']) ? trim((string) $params['address']) : '';
    $address = trim($address, " \t\n\r\0\x0B,");
    if ($address === '') {
        return '';
    }

    $safe = htmlspecialchars($address, ENT_QUOTES, 'UTF-8');

    $prefix = '';
    if (!empty($params['name'])) {
        $prefix .= htmlspecialchars((string) $params['name'], ENT_QUOTES, 'UTF-8') . ', ';
    }
    if (!empty($params['ten'])) {
        $prefix .= trans('TEN') . ' ' . htmlspecialchars((string) $params['ten'], ENT_QUOTES, 'UTF-8') . ', ';
    }

    $visible = $safe;
    if (!empty($params['teryt']) && $params['teryt'] !== '0' && $params['teryt'] !== 'false') {
        if (array_key_exists('show_numeric_identifiers', $params)) {
            $show_numeric = !in_array($params['show_numeric_identifiers'], array(false, 0, '0', 'false', ''), true);
        } else {
            $show_numeric = ConfigHelper::checkConfig('teryt.show_numeric_identifiers');
        }

        if ($show_numeric) {
            $terc = htmlspecialchars((string) ($params['terc'] ?? ''), ENT_QUOTES, 'UTF-8');
            $simc = htmlspecialchars((string) ($params['simc'] ?? ''), ENT_QUOTES, 'UTF-8');
            $ulic = htmlspecialchars((string) ($params['ulic'] ?? ''), ENT_QUOTES, 'UTF-8');
            if (empty($params['street'])) {
                $comment = '<span class="nobr">TERC: ' . $terc . ',</span> <span class="nobr">SIMC: ' . $simc . '</span>';
            } else {
                $comment = '<span class="nobr">TERC: ' . $terc . ',</span> <span class="nobr">SIMC: ' . $simc . ',</span> <span class="nobr">ULIC: ' . $ulic . '</span>';
            }
            $visible = trans('$a ($b)', $safe, $comment);
        } else {
            $visible = trans('$a (TERYT)', $safe);
        }
    }

    $title = '';
    if (!empty($params['title'])) {
        $title = ' title="' . htmlspecialchars(trans($params['title']), ENT_QUOTES, 'UTF-8') . '"';
    }

    return LMSSmartyPlugins::iconFunction(array(
        'name' => 'location',
        'class' => 'lms-ui-button-clipboard',
        'tip' => 'Copy to clipboard',
        'data_clipboard_text' => $safe,
    ), $template) . ' <span' . $title . '>' . $prefix . $visible . '</span>';
}
