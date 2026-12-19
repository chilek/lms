<?php

// Run with php tests/rt-ticket-change.php. No database or message transport is used.
if (PHP_SAPI !== 'cli') {
    exit;
}

function trans($text, $a = '', $b = '')
{
    return strtr($text, ['$a' => $a, '$b' => $b]);
}

function expectSame($expected, $actual)
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

require __DIR__ . '/../lib/Auth.class.php';
require __DIR__ . '/../lib/LMS.class.php';
foreach (['ConfigContainer', 'ConfigSection', 'ConfigVariable', 'LMSConfig', 'ConfigHelper'] as $class) {
    require __DIR__ . '/../lib/LMSConfig/' . $class . '.php';
}
foreach (['LMSManager', 'LMSDivisionManagerInterface', 'LMSDivisionManager', 'LMSHelpdeskManagerInterface', 'LMSHelpdeskManager'] as $class) {
    require __DIR__ . '/../lib/LMSManagers/' . $class . '.php';
}

(new ReflectionProperty(Auth::class, 'auth'))->setValue(null, (object) ['id' => 7, 'logname' => 'Tester']);
(new ReflectionProperty(LMSConfig::class, 'config'))->setValue(null, new ConfigContainer());
$rt = new ConfigSection('rt');
LMSConfig::getConfig()->addSection($rt);
$rt->addVariable(new ConfigVariable('notification_mail_subject', '%author'));
$rt->addVariable(new ConfigVariable('notification_mail_body', '%body'));
$rt->addVariable(new ConfigVariable('notification_sms_body', '%body'));
require __DIR__ . '/../lib/definitions.php';

$_SERVER['HTTP_HOST'] = 'example.invalid';
$_SERVER['REQUEST_URI'] = '/';
$db = new class {
    public $messages = [];
    public $failInsert = false;
    private $id = 10;

    public function Execute($sql, $args)
    {
        if (str_starts_with($sql, 'INSERT INTO rtmessages')) {
            if ($this->failInsert) {
                return false;
            }
            [$userid, $ticketid, $type, $body] = $args;
            $id = ++$this->id;
            $this->messages[$ticketid][] = compact('id', 'userid', 'type', 'body') + ['deleted' => 0];
        }
        return 1;
    }

    public function GetLastInsertID($table)
    {
        expectSame('rtmessages', $table);
        return (string) $this->id;
    }
};

$manager = new class ($db) extends LMSHelpdeskManager {
    public $notification;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function GetTicketContents($id, $short = false)
    {
        return [
            'messages' => $this->db->messages[$id] ?? [], 'state' => RT_NEW, 'status' => ['label' => 'new'],
            'subject' => 'Test', 'categorynames' => [], 'requestor' => '',
        ] + array_fill_keys([
            'owner', 'queueid', 'cause', 'source', 'priority', 'netnodeid', 'invprojectid', 'netdevid', 'verifierid',
            'verifier_rtime', 'deadline', 'service', 'type', 'parentid', 'customerid', 'address_id', 'nodeid',
            'requestor_userid', 'requestor_mail', 'requestor_phone', 'customcreatetime', 'customresolvetime',
        ], null);
    }

    public function GetRelatedTickets($ticketid)
    {
        return [];
    }

    public function getDivisionIdByTicketId($ticketid)
    {
        return null;
    }

    public function GetQueueByTicketId($id)
    {
        return ['id' => 1, 'name' => 'Queue', 'email' => 'queue@example.invalid'];
    }

    public function NotifyUsers(array $params)
    {
        $this->notification = $params;
    }
};

$LMS = new class ($manager) extends LMS {
    public function __construct($manager)
    {
        $this->helpdesk_manager = $manager;
    }

    public function GetUserInfo($id, $details = true)
    {
        return ['name' => 'Tester', 'email' => 'user@example.invalid'];
    }
};

// Both operations by user 7 finish before either notification is rendered.
$db->messages[1] = [
    ['id' => 1, 'body' => 'Start<br>here', 'userid' => 7, 'type' => RTMESSAGE_REGULAR, 'deleted' => 0],
    ['id' => 9, 'body' => 'Note', 'userid' => 7, 'type' => RTMESSAGE_NOTE, 'deleted' => 0],
    ['id' => 10, 'body' => 'Reply', 'userid' => 7, 'type' => RTMESSAGE_REGULAR, 'deleted' => 0],
];
$optIn = ['return_message_id' => true];
$a = $LMS->TicketChange(1, ['subject' => '<A>', 'parentid' => 5, 'relatedtickets' => [2]] + $optIn);
$b = $LMS->TicketChange(1, ['subject' => 'B'] + $optIn);
$messages = $db->messages[1];
$bodyA = $messages[3]['body'];
$bodyB = $messages[4]['body'];

$note = ['type' => 'note', 'ticketid' => 1, 'messageid' => 9, 'body' => 'Note', 'notify' => true, 'references' => ''];
$LMS->TicketNotifyUsers($note + ['changeMessageId' => $a]);
expectSame("Note\n\n" . $bodyA, $manager->notification['mail_body']);
expectSame("Note\n\n" . $bodyA, $manager->notification['sms_body']);
$LMS->TicketNotifyUsers($note);
expectSame('Note', $manager->notification['mail_body']);

expectSame(11, (int) $a);
expectSame(12, $db->messages[2][0]['id']);
expectSame(13, (int) $b);
expectSame($bodyA, $manager::getChangeNotificationBody($messages, $a));
expectSame($bodyB, $manager::getChangeNotificationBody(array_reverse($messages), $b));
expectSame('', $manager::getChangeNotificationBody($messages, null));
expectSame('', $manager::getChangeNotificationBody($messages, 12));
expectSame('', $manager::getChangeNotificationBody($messages, 9));
foreach (['deleted' => 1, 'userid' => 8] as $key => $value) {
    expectSame('', $manager::getChangeNotificationBody([[$key => $value] + $messages[3]], $a));
}

$rt->addVariable(new ConfigVariable('use_first_message_on_ticket_change', true));
expectSame("Start\nhere", $manager::getChangeNotificationBody($messages, $b));
expectSame('', $manager::getChangeNotificationBody([], null));
$reply = [
    'type' => 'message', 'ticketid' => 1, 'messageid' => 10, 'body' => 'Reply', 'subject' => 'Test',
    'queue' => $LMS->GetQueueByTicketId(1), 'user' => $LMS->GetUserInfo(7), 'headers' => [],
    'notify' => true, 'notifyUsers' => true, 'smtpOptions' => [],
    'mailSubjectTemplate' => '%author %url', 'mailBodyTemplate' => '%body', 'smsBodyTemplate' => '%body',
];
$LMS->TicketNotifyUsers($reply + ['changeMessageId' => $b]);
expectSame("Reply\n\n" . $bodyB, $manager->notification['mail_body']);
$LMS->TicketNotifyUsers($reply + ['contenttype' => 'text/html', 'changeMessageId' => $a]);
expectSame('<hr>Reply<br><br>' . nl2br(htmlspecialchars($bodyA), false) . '<hr>', $manager->notification['mail_body']);
expectSame("(HTML content has been omitted)\n\n" . $bodyA, $manager->notification['sms_body']);
expectSame('Tester http://example.invalid/?m=rtticketview&id=1#rtmessage-10', $manager->notification['mail_headers']['Subject']);

expectSame(null, $LMS->TicketChange(1, ['subject' => 'legacy']));
expectSame(null, $LMS->TicketChange(1, $optIn));
$db->failInsert = true;
expectSame(null, $LMS->TicketChange(1, ['subject' => 'failed'] + $optIn));
echo "RT notification tests passed\n";
