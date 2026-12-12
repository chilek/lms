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

class SyslogNativeProvider implements SyslogProviderInterface
{
    private $module;
    private $userid;

    public function newTransaction($module, $userid): void
    {
        $this->module = $module;
        $this->userid = $userid;
    }

    public function addMessage($resource, $operation, array $data, array $keys): void
    {
        $context = array_column($data, 'value', 'name');
        if (isset($context['auth_message'], $context['level'])) {
            $message = str_replace(
                ['client_ip=', 'peer_ip=', 'user_id=', 'customer_id='],
                ['client_ip%3D', 'peer_ip%3D', 'user_id%3D', 'customer_id%3D'],
                $context['auth_message']
            );
            if (isset($context['customer_id'])) {
                $message .= ' customer_id=' . $context['customer_id'];
            }
            if (isset($context['user_id'])) {
                $message .= ' user_id=' . $context['user_id'];
            }
            if (isset($context['peer_ip'])) {
                $message .= ' peer_ip=' . ($context['peer_ip'] ?: 'unknown');
            }
            $message .= ' client_ip=' . ($context['client_ip'] ?: 'unknown');
            if (!writesyslog($message, (int) $context['level'])) {
                throw new RuntimeException('Unable to write authentication event to syslog');
            }
        } else {
            $message = json_encode([
                'module' => $this->module,
                'userid' => $this->userid,
                'resource' => $resource,
                'operation' => $operation,
                'keys' => $keys,
                'data' => $data,
            ], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            if (!writesyslog($message, LOG_INFO)) {
                throw new RuntimeException('Unable to write audit event to syslog');
            }
        }
    }
}
