<?php

class LMSTicketPreview
{
    private const SYMBOL = '%userpanel-ticket-url';
    private const DEFAULT_TTL = 604800;
    private const ACTIVE_TICKET = 'rttickets t
        JOIN customers c ON c.id = t.customerid AND c.deleted = 0
        JOIN rtqueues q ON q.id = t.queueid AND q.deleted = 0';

    private static function lifetime(array $ticket): int
    {
        $allowed = Utils::filterIntegers(preg_split('/[;,\s]+/', ConfigHelper::getConfig('userpanel.ticket_preview_queues', '')));
        if (!in_array($ticket['queueid'], $allowed)) {
            return 0;
        }

        $modules = ConfigHelper::getConfig('userpanel.enabled_modules', null, true);
        $queues = Utils::filterIntegers(explode(';', (string) ConfigHelper::getConfig('userpanel.queues')));
        $sources = Utils::filterIntegers(explode(';', (string) ConfigHelper::getConfig('userpanel.visible_ticket_sources')));
        if (($modules !== null && !in_array('helpdesk', array_map('trim', explode(',', $modules))))
            || ($queues && !in_array($ticket['queueid'], $queues))
            || ($sources && !in_array($ticket['source'], $sources))) {
            return 0;
        }
        return max(0, min(2592000, (int) ConfigHelper::getConfig('userpanel.ticket_preview_link_validity', self::DEFAULT_TTL, true)));
    }

    private static function baseUrl($divisionUrl): ?string
    {
        $url = trim((string) $divisionUrl);
        if ($url === '') {
            $url = trim((string) ConfigHelper::getConfig('userpanel.url', '', true));
        }
        $parts = parse_url($url);
        if (!check_url($url)
            || strcasecmp($parts['scheme'] ?? '', 'https') !== 0
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }
        return $url . (empty($parts['path']) ? '/' : '');
    }

    public static function replaceUrl($db, $text, $ticketId, bool $append = false, bool $html = false, bool $allowPreview = true)
    {
        $text = (string) $text;
        $hasSymbol = strpos($text, self::SYMBOL) !== false;
        if (!$hasSymbol && !$append) {
            return $text;
        }

        $url = self::ticketUrl($db, (int) $ticketId, $allowPreview);
        $safeUrl = $html ? htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $url;
        if ($hasSymbol) {
            return str_replace(self::SYMBOL, $safeUrl, $text);
        }
        if ($url !== '' && strpos($text, $url) === false && strpos($text, $safeUrl) === false) {
            $text .= $html ? '<br><br><a href="' . $safeUrl . '">' . $safeUrl . '</a>' : "\n\n" . $url;
        }
        return $text;
    }

    private static function ticketUrl($db, int $ticketId, bool $allowPreview): string
    {
        if ($ticketId <= 0) {
            return '';
        }
        $ticket = $db->GetRow(
            'SELECT t.customerid, t.queueid, t.source, c.divisionid, d.userpanel_url
            FROM ' . self::ACTIVE_TICKET . '
            LEFT JOIN divisions d ON d.id = c.divisionid
            WHERE t.id = ? AND t.deleted = 0',
            [$ticketId]
        );
        if (!$ticket) {
            return '';
        }

        $divisionId = LMSDivisionManager::getCurrentDivision();
        $switchDivision = !empty($ticket['divisionid']) && $ticket['divisionid'] != $divisionId;
        if ($switchDivision) {
            ConfigHelper::setFilter($ticket['divisionid'], Auth::GetCurrentUser());
        }
        try {
            $ttl = self::lifetime($ticket);
            $base = $ttl ? self::baseUrl($ticket['userpanel_url'] ?? null) : null;
            if ($base === null) {
                return '';
            }

            $url = $base . '?m=helpdesk&op=view&id=' . $ticketId;
            if (!$allowPreview) {
                return $url;
            }

            $token = bin2hex(random_bytes(32));
            $db->Execute('DELETE FROM up_ticket_preview_tokens WHERE expires <= ?NOW?');
            $created = $db->Execute(
                'INSERT INTO up_ticket_preview_tokens (token, ticketid, customerid, queueid, source, expires)
                SELECT ?, t.id, t.customerid, t.queueid, t.source, ?NOW? + ?
                FROM ' . self::ACTIVE_TICKET . '
                WHERE t.id = ? AND t.customerid = ? AND t.queueid = ? AND t.source = ? AND t.deleted = 0',
                [hash('sha256', $token), $ttl, $ticketId, $ticket['customerid'], $ticket['queueid'], $ticket['source']]
            );
            return $created === 1 ? $base . '?ticketview=' . $token : $url;
        } finally {
            if ($switchDivision) {
                ConfigHelper::setFilter($divisionId, Auth::GetCurrentUser());
            }
        }
    }

    public static function getTicket($db, $token): ?array
    {
        if (!is_string($token) || !preg_match('/\A[0-9a-f]{64}\z/D', $token)) {
            return null;
        }
        $rows = $db->GetAll(
            'SELECT t.id AS ticketid, t.subject AS ticket_subject, t.state, t.queueid, t.source, c.divisionid,
                m.id AS messageid, m.subject, m.body, m.contenttype, m.createtime, m.userid
            FROM ' . self::ACTIVE_TICKET . '
            JOIN up_ticket_preview_tokens p ON p.ticketid = t.id AND p.customerid = t.customerid
                AND p.queueid = t.queueid AND p.source = t.source
            LEFT JOIN rtmessages m ON m.ticketid = t.id AND m.type = ? AND m.deleted = 0
            WHERE p.token = ? AND p.expires > ?NOW? AND t.deleted = 0
            ORDER BY m.createtime, m.id',
            [RTMESSAGE_REGULAR, hash('sha256', $token)]
        );
        if (!$rows) {
            return null;
        }

        $first = reset($rows);
        ConfigHelper::setFilter($first['divisionid'] ?: null);
        if (!self::lifetime($first)) {
            return null;
        }

        $result = ['id' => $first['ticketid'], 'subject' => $first['ticket_subject'], 'state' => $first['state'], 'messages' => []];
        foreach ($rows as $row) {
            if (empty($row['messageid'])) {
                continue;
            }
            $result['messages'][] = [
                'subject' => $row['subject'],
                'body' => $row['contenttype'] === 'text/html' ? Utils::generateTextFromHtml((string) $row['body']) : (string) $row['body'],
                'createtime' => $row['createtime'],
                'staff' => !empty($row['userid']),
            ];
        }
        return $result;
    }
}
