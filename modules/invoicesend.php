<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2021 LMS Developers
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

use \Lms\KSeF\KSeF;

$layout['pagetitle'] = trans('Invoice send');

if (isset($_POST['marks'])) {
    $proformaIds = [];
    if (isset($_GET['marks']) && $_GET['marks'] == 'cash' && !ConfigHelper::checkConfig('phpui.proforma_invoice_generates_commitment')) {
        $proformaIds = Utils::filterIntegers(array_keys((array) ($_POST['marks']['proforma'] ?? []) + (array) ($_POST['marks']['invoice'] ?? [])));
        if (!empty($proformaIds)) {
            $proformaIds = $DB->GetCol(
                'SELECT id FROM documents WHERE type = ? AND id IN ?',
                [DOC_INVOICE_PRO, $proformaIds]
            ) ?? [];
        }
        unset($_POST['marks']['proforma']);
        if (isset($_POST['marks']['invoice'])) {
            $_POST['marks']['invoice'] = array_diff_key((array) $_POST['marks']['invoice'], array_flip($proformaIds));
            if (empty($_POST['marks']['invoice'])) {
                unset($_POST['marks']['invoice']);
            }
        }
    }

    if (!empty($_POST['marks']['invoice']) || !empty($_POST['marks']['note'])) {
        $marks = [];
        if (!empty($_POST['marks']['invoice'])) {
            $marks = array_merge($marks, $_POST['marks']['invoice']);
        }
        if (!empty($_POST['marks']['note'])) {
            $marks = array_merge($marks, $_POST['marks']['note']);
        }
    } else {
        if ($_GET['marks'] == 'invoice' || $_GET['marks'] == 'note' || $_GET['marks'] == 'cash') {
            $marks = $_POST['marks'];
        }
    }

    $ids = Utils::filterIntegers($marks);

    if ($_GET['marks'] == 'cash' && !empty($ids)) {
        $ids = $LMS->GetDocumentsForBalanceRecords($ids, array(DOC_INVOICE, DOC_CNOTE, DOC_INVOICE_PRO, DOC_DNOTE));
    }

    if (!empty($proformaIds)) {
        $ids = array_unique(array_merge($ids ?? [], $proformaIds));
    }
} elseif (isset($_GET['id']) && intval($_GET['id'])) {
    $ids = array(intval($_GET['id']));
} else {
    $ids = array();
}

$invoiceSendPreview = isset($_GET['action']) && $_GET['action'] == 'preview' && (isset($_GET['api']) || isset($_GET['ajax']));

$filterInvoicesForKsef = static function (array $docs): array {
    $offlineSupportByDivision = [];
    $skipped = [];
    foreach ($docs as $index => $doc) {
        if (empty($doc['ksefhash']) || $doc['ksefstatus'] == 200) {
            continue;
        }

        $divisionId = $doc['divisionid'];
        if (!isset($offlineSupportByDivision[$divisionId])) {
            ConfigHelper::setFilter($divisionId);
            $offlineSupportByDivision[$divisionId] = ConfigHelper::checkConfig('ksef.offline_support');
        }
        if ($offlineSupportByDivision[$divisionId] && empty($doc['ksefstatus'])) {
            continue;
        }

        $skipped[$doc['id']] = docnumber([
            'number' => $doc['number'],
            'template' => $doc['template'],
            'cdate' => $doc['cdate'] + date('Z'),
            'customerid' => $doc['customerid'],
        ]);
        unset($docs[$index]);
    }

    $warning = $skipped ? trans('Invoices skipped because of their KSeF status: $a', implode(', ', $skipped)) : '';
    return [$docs, $warning];
};

if ($invoiceSendPreview) {
    header('Content-Type: application/json');

    $invoiceSendCustomerId = intval($_POST['customerid'] ?? $_GET['customerid'] ?? 0);

    if (empty($ids)) {
        die(json_encode(array(
            'error' => trans("Fatal error: No invoices nor debit notes were selected!"),
        )));
    }

    $docs = $DB->GetAll(
        "SELECT
            d.id,
            d.number,
            d.cdate,
            d.name,
            d.customerid,
            d.type AS doctype,
            d.archived,
            n.template,
            d.divisionid,
            d.div_name,
            d.div_shortname,
            d.div_account,
            (CASE WHEN EXISTS (SELECT 1 FROM documents d2 WHERE d2.reference = d.id AND d2.type < 0) THEN 1 ELSE 0 END) AS documentreferenced,
            kd.ksefnumber,
            kd.status AS ksefstatus,
            kd.hash AS ksefhash,
            kbs.environment AS ksefenvironment,
            d.div_ten AS kseften
        FROM documents d
        JOIN customers c ON c.id = d.customerid
        LEFT JOIN ksefdocuments kd ON kd.docid = d.id AND kd.status IN ?
        LEFT JOIN ksefbatchsessions kbs ON kbs.id = kd.batchsessionid
        LEFT JOIN ksefconfig kc ON kc.divisionid = d.divisionid
        LEFT JOIN numberplans n ON n.id = d.numberplanid
        WHERE (
                d.type IN ?
                AND (
                    d.cdate < kc.boundarydate
                    OR kc.boundarydate IS NULL
                    OR c.type = ? AND (COALESCE(kc.allconsumers, 0) = ? AND NOT EXISTS (SELECT 1 FROM customerconsents cc WHERE cc.customerid = d.customerid AND cc.type = ?) OR kd.status IS NOT NULL)
                    OR c.type = ? AND kd.status IS NOT NULL
                ) OR d.type IN ?
            ) AND d.id IN ?
            AND EXISTS (SELECT 1 FROM customerview cv WHERE cv.id = d.customerid)"
            . ($invoiceSendCustomerId ? " AND d.customerid = " . $invoiceSendCustomerId : "") . "
        ORDER BY d.cdate, d.id",
        [
            [
                0,
                200,
            ],
            [
                DOC_INVOICE,
                DOC_CNOTE,
            ],
            CTYPES_PRIVATE,
            0,
            CCONSENT_KSEF_INVOICE,
            CTYPES_COMPANY,
            [
                DOC_DNOTE,
                DOC_INVOICE_PRO,
            ],
            $ids,
        ]
    );

    if (empty($docs)) {
        die(json_encode(array(
            'error' => trans("Fatal error: No invoices nor debit notes were selected!"),
        )));
    }

    [$docs, $ksefWarning] = $filterInvoicesForKsef($docs);
    if (!$docs) {
        die(json_encode(['error' => $ksefWarning]));
    }

    $customerIds = array_unique(array_map('intval', array_column($docs, 'customerid')));
    $mixedCustomers = count($customerIds) > 1;
    if (!$mixedCustomers) {
        $invoiceSendCustomerId = reset($customerIds);
    }

    $invoiceSendContacts = [];
    if (!$mixedCustomers && $invoiceSendCustomerId) {
        foreach ($LMS->GetCustomerContacts($invoiceSendCustomerId, CONTACT_EMAIL) as $contact) {
            $contactDisabled = ($contact['type'] & CONTACT_DISABLED) == CONTACT_DISABLED;
            $contactInvoices = ($contact['type'] & CONTACT_INVOICES) == CONTACT_INVOICES;
            $invoiceSendContacts[] = [
                'contact' => $contact['contact'],
                'fullname' => $contact['fullname'],
                'disabled' => $contactDisabled,
                'checked' => $contactInvoices && !$contactDisabled,
            ];
        }
    }

    $doc = reset($docs);
    $mixedTemplates = false;
    $subject = $body = $mail_format = null;

    foreach ($docs as $docItem) {
        ConfigHelper::setFilter($docItem['divisionid']);
        $itemSubject = ConfigHelper::getConfig('sendinvoices.mail_subject', 'Invoice No. %invoice');
        $itemBody = ConfigHelper::getConfig('sendinvoices.mail_body', ConfigHelper::getConfig('mail.sendinvoice_mail_body'));
        if (!empty($itemBody) && $itemBody[0] == DIRECTORY_SEPARATOR && is_readable($itemBody)) {
            $itemBody = file_get_contents($itemBody);
        }
        $itemFormat = ConfigHelper::getConfig('sendinvoices.mail_format', 'text');
        if (!isset($subject)) {
            $doc = $docItem;
            $subject = $itemSubject;
            $body = $itemBody;
            $mail_format = $itemFormat;
        } elseif ($itemSubject !== $subject || $itemBody !== $body || $itemFormat !== $mail_format) {
            $mixedTemplates = true;
            break;
        }
    }

    ConfigHelper::setFilter($doc['divisionid']);

    $singleInvoice = count($docs) == 1;
    if ($singleInvoice) {
        $aggregate_documents = ConfigHelper::checkConfig('sendinvoices.aggregate_documents');
        $financial_history_reverse_order = ConfigHelper::checkConfig(
            'sendinvoices.financial_history_reverse_order',
            ConfigHelper::checkConfig(
                'finances.history_reverse_order',
                true
            )
        );
        $financial_history_item_description_format = ConfigHelper::getConfig(
            'sendinvoices.financial_history_item_description_format',
            ConfigHelper::getConfig(
                'finances.history_item_description_format',
                '%comment'
            )
        );

        if ($doc['doctype'] == DOC_DNOTE) {
            $document = $LMS->GetNoteContent($doc['id']);
        } else {
            $document = $LMS->GetInvoiceContent($doc['id']);
        }
        if (empty($document) && !empty($doc['archived'])) {
            $tradeDocument = $LMS->GetTradeDocument($doc);
            $document = $tradeDocument['document'] ?? null;
        }
        if (empty($document)) {
            die(json_encode([
                'error' => trans("Fatal error: No invoices nor debit notes were selected!"),
            ]));
        }

        $mailPlaceholders = $LMS->substituteInvoiceMailPlaceholders(
            $subject,
            $body,
            $doc,
            $document,
            [
                'currtime' => time(),
                'mail_format' => $mail_format,
                'aggregate_documents' => $aggregate_documents,
                'financial_history_reverse_order' => $financial_history_reverse_order,
                'financial_history_item_description_format' => $financial_history_item_description_format,
            ]
        );

        $subject = $mailPlaceholders['subject'];
        $body = $mailPlaceholders['body'];
    }

    if (isset($mail_format) && $mail_format == 'html') {
        $body = str_replace('<eol>', '<br>', $body);
    } else {
        $body = str_replace('<eol>', "\n", $body);
    }

    die(json_encode(array(
        'subject' => $subject,
        'body' => $body,
        'format' => $mail_format,
        'mixedCustomers' => $mixedCustomers,
        'customerid' => $mixedCustomers ? 0 : $invoiceSendCustomerId,
        'contacts' => $invoiceSendContacts,
        'mixedTemplates' => $mixedTemplates,
        'singleInvoice' => $singleInvoice,
        'warning' => $ksefWarning,
    )));
}

$SMARTY->display('header.html');

if (!isset($_GET['sent']) && isset($_SERVER['HTTP_REFERER']) && !preg_match('/m=invoicesend/', $_SERVER['HTTP_REFERER'])) {
    set_time_limit(0);

    echo '<H1>' . $layout['pagetitle'] . '</H1>';

    $invoiceSendHasEligibleDocs = false;
    $invoiceSendCommonText = false;
    if (isset($_POST['invoicesend']) && is_array($_POST['invoicesend'])) {
        $invoiceSend = $_POST['invoicesend'];
        $invoiceSendCustomerId = intval($invoiceSend['customerid'] ?? 0);

        if (!empty($invoiceSendCustomerId)) {
            $invoiceSendEmails = empty($invoiceSend['recipients']) ? [] : (array) $invoiceSend['recipients'];
            if (!empty($invoiceSend['extraemail'])) {
                $extraEmail = is_string($invoiceSend['extraemail']) ? trim($invoiceSend['extraemail']) : '';
                if (check_email($extraEmail)) {
                    $invoiceSendEmails[] = $extraEmail;
                } else {
                    $invoiceSendInvalidExtraEmail = true;
                }
            }
            $invoiceSendRecipients = [];
            foreach ($invoiceSendEmails as $email) {
                $email = is_string($email) ? trim($email) : '';
                if (check_email($email)) {
                    $invoiceSendRecipients[$email] = $email;
                }
            }
        }

        $invoiceSendCommonText = isset($invoiceSend['commontext']) && ConfigHelper::checkValue($invoiceSend['commontext']);
        if ($invoiceSendCommonText) {
            if (isset($invoiceSend['subject']) && is_string($invoiceSend['subject']) && strlen(trim($invoiceSend['subject']))) {
                $invoiceSendSubject = trim($invoiceSend['subject']);
            }
            if (isset($invoiceSend['body']) && is_string($invoiceSend['body'])) {
                $invoiceSendBody = str_replace("\r\n", "\n", $invoiceSend['body']);
                if (strlen($invoiceSendBody) && $invoiceSendBody[0] == DIRECTORY_SEPARATOR && is_readable($invoiceSendBody)) {
                    unset($invoiceSendBody);
                }
            }
        }
    }

    if (empty($ids)) {
        echo '<span class="red">' . trans("Fatal error: No invoices nor debit notes were selected!") . '</span><br>';
    } elseif (!empty($invoiceSendInvalidExtraEmail)) {
        echo '<span class="red">' . trans('Unable to send message. Invalid e-mail address: $a', htmlspecialchars($extraEmail)) . '</span><br>';
    } elseif (isset($invoiceSendRecipients) && (empty($invoiceSendRecipients) || empty($invoiceSendCustomerId))) {
        echo '<span class="red">' . trans("Unable to send message. No recipients selected!") . '</span><br>';
    } else {
        $docs = $DB->GetAll(
            "SELECT
                d.id,
                d.number,
                d.cdate,
                d.name,
                d.customerid,
                d.type AS doctype,
                d.archived,
                n.template,
                m.email,
                d.divisionid,
                d.div_name,
                d.div_shortname,
                d.div_account,
                (CASE WHEN EXISTS (SELECT 1 FROM documents d2 WHERE d2.reference = d.id AND d2.type < 0) THEN 1 ELSE 0 END) AS documentreferenced,
                kd.ksefnumber,
                kd.status AS ksefstatus,
                kd.hash AS ksefhash,
                kbs.environment AS ksefenvironment,
                d.div_ten AS kseften
            FROM documents d
            JOIN customers c ON c.id = d.customerid
            LEFT JOIN ksefdocuments kd ON kd.docid = d.id AND kd.status IN ?
            LEFT JOIN ksefbatchsessions kbs ON kbs.id = kd.batchsessionid
            LEFT JOIN ksefconfig kc ON kc.divisionid = d.divisionid
            " . (isset($invoiceSendRecipients) ? 'LEFT ' : '') . "JOIN (
                SELECT customerid, " . $DB->GroupConcat('contact') . " AS email
                FROM customercontacts
                WHERE (type & ?) = ?
                GROUP BY customerid
            ) m ON m.customerid = c.id
            LEFT JOIN numberplans n ON n.id = d.numberplanid
            WHERE (
                    d.type IN ?
                    AND (
                        d.cdate < kc.boundarydate
                        OR kc.boundarydate IS NULL
                        OR c.type = ? AND (COALESCE(kc.allconsumers, 0) = ? AND NOT EXISTS (SELECT 1 FROM customerconsents cc WHERE cc.customerid = d.customerid AND cc.type = ?) OR kd.status IS NOT NULL)
                        OR c.type = ? AND kd.status IS NOT NULL
                    ) OR d.type IN ?
                ) AND d.id IN ?
                AND EXISTS (SELECT 1 FROM customerview cv WHERE cv.id = d.customerid)"
            . (isset($invoiceSendRecipients) ? ' AND d.customerid = ' . $invoiceSendCustomerId : '') . "
            ORDER BY d.number",
            [
                [
                    0,
                    200,
                ],
                CONTACT_EMAIL | CONTACT_INVOICES | CONTACT_DISABLED, CONTACT_EMAIL | CONTACT_INVOICES,
                [
                    DOC_INVOICE,
                    DOC_CNOTE,
                ],
                CTYPES_PRIVATE,
                0,
                CCONSENT_KSEF_INVOICE,
                CTYPES_COMPANY,
                [
                    DOC_DNOTE,
                    DOC_INVOICE_PRO,
                ],
                $ids,
            ]
        );

        [$docs, $ksefWarning] = $filterInvoicesForKsef($docs ?: []);
        if ($ksefWarning !== '') {
            echo '<span class="red">' . htmlspecialchars($ksefWarning) . '</span><br>';
        }
        if (!$docs) {
            echo '<span class="red">' . trans('No selected invoices are available for sending.') . '</span><br>';
        }

        if (!empty($docs) && isset($invoiceSendRecipients)) {
            foreach ($docs as &$doc) {
                $doc['email'] = implode(',', $invoiceSendRecipients);
            }
            unset($doc);
        }

        if (!empty($docs)) {
            $invoiceSendHasEligibleDocs = true;
            $which = isset($_GET['which']) ? intval($_GET['which']) : 0;
            if ($which & DOC_ENTITY_DUPLICATE) {
                $duplicate_date = isset($_GET['duplicate-date']) ? intval($_GET['duplicate-date']) : 0;
            } else {
                $duplicate_date = 0;
            }
            if (!$which) {
                $which = DOC_ENTITY_ORIGINAL;
            }

            $currtime = time();

            $combine_documents = false;
            $skip_mail_substitution = $combine_documents && isset($invoiceSendSubject) && isset($invoiceSendBody);

            $divisiondocs = array();
            if ($combine_documents) {
                usort($docs, function ($a, $b) {
                    if ($a['cdate'] == $b['cdate']) {
                        return $a['id'] <=> $b['id'];
                    }
                    return $a['cdate'] <=> $b['cdate'];
                });
                $divisiondocs[$docs[count($docs) - 1]['divisionid']] = $docs;
            } else {
                foreach ($docs as $doc) {
                    $divisionid = $doc['divisionid'];
                    if (!isset($divisiondocs[$divisionid])) {
                        $divisiondocs[$divisionid] = array();
                    }
                    $divisiondocs[$divisionid][] = $doc;
                }
            }

            foreach ($divisiondocs as $divisionid => $docs) {
                ConfigHelper::setFilter($divisionid);

                $smtp_options = array(
                    'host' => ConfigHelper::getConfig('sendinvoices.smtp_host'),
                    'port' => ConfigHelper::getConfig('sendinvoices.smtp_port'),
                    'user' => ConfigHelper::getConfig('sendinvoices.smtp_username', ConfigHelper::getConfig('sendinvoices.smtp_user')),
                    'pass' => ConfigHelper::getConfig('sendinvoices.smtp_password', ConfigHelper::getConfig('sendinvoices.smtp_pass')),
                    'auth' => ConfigHelper::getConfig('sendinvoices.smtp_auth_type', ConfigHelper::getConfig('sendinvoices.smtp_auth')),
                    'secure' => ConfigHelper::getConfig('sendinvoices.smtp_secure'),
                    'ssl_verify_peer' => ConfigHelper::checkConfig('sendinvoices.smtp_ssl_verify_peer', true),
                    'ssl_verify_peer_name' => ConfigHelper::checkConfig('sendinvoices.smtp_ssl_verify_peer_name', true),
                    'ssl_allow_self_signed' => ConfigHelper::checkConfig('sendinvoices.smtp_ssl_allow_self_signed'),
                );

                $debug_email = ConfigHelper::getConfig('sendinvoices.debug_email', '', true);
                $sender_name = ConfigHelper::getConfig('sendinvoices.sender_name', '', true);
                $sender_email = ConfigHelper::getConfig('sendinvoices.sender_email', '', true);
                $mail_subject = ConfigHelper::getConfig('sendinvoices.mail_subject', 'Invoice No. %invoice');
                $mail_body = ConfigHelper::getConfig('sendinvoices.mail_body', ConfigHelper::getConfig('mail.sendinvoice_mail_body'));
                if (isset($invoiceSendSubject)) {
                    $mail_subject = $invoiceSendSubject;
                }
                if (isset($invoiceSendBody)) {
                    $mail_body = $invoiceSendBody;
                }
                $mail_format = ConfigHelper::getConfig('sendinvoices.mail_format', 'text');
                if ($invoiceSendCommonText && isset($invoiceSend['wysiwyg']['body'])) {
                    $mail_format = ConfigHelper::checkValue($invoiceSend['wysiwyg']['body']) ? 'html' : 'text';
                }
                $invoice_filename = ConfigHelper::getConfig('sendinvoices.invoice_filename', 'invoice_%docid');
                $dnote_filename = ConfigHelper::getConfig('sendinvoices.debitnote_filename', 'dnote_%docid');
                $notify_email = ConfigHelper::getConfig('sendinvoices.notify_email', '', true);
                $reply_email = ConfigHelper::getConfig('sendinvoices.reply_email', '', true);
                $add_message = ConfigHelper::checkConfig('sendinvoices.add_message');
                $message_attachments = ConfigHelper::checkConfig('sendinvoices.message_attachments');
                $aggregate_documents = ConfigHelper::checkConfig('sendinvoices.aggregate_documents');
                $financial_history_reverse_order = ConfigHelper::checkConfig(
                    'sendinvoices.financial_history_reverse_order',
                    ConfigHelper::checkConfig(
                        'finances.history_reverse_order',
                        true
                    )
                );
                $financial_history_item_description_format = ConfigHelper::getConfig(
                    'sendinvoices.financial_history_item_description_format',
                    ConfigHelper::getConfig(
                        'finances.history_item_description_format',
                        '%comment'
                    )
                );
                $dsn_email = ConfigHelper::getConfig('sendinvoices.dsn_email', '', true);
                $mdn_email = ConfigHelper::getConfig('sendinvoices.mdn_email', '', true);

                $extrafile = ConfigHelper::getConfig('sendinvoices.extra_file', null, true);
                if ($extrafile && !is_readable($extrafile)) {
                    $extrafile = null;
                }

                if (empty($sender_email)) {
                    echo '<span class="red">' . trans("Fatal error: sender_email unset! Can't continue, exiting.") . '</span><br>';
                }

                $smtp_auth = empty($smtp_auth) ? ConfigHelper::getConfig('mail.smtp_auth_type') : $smtp_auth;
                if (!empty($smtp_auth) && !preg_match('/^LOGIN|PLAIN|CRAM-MD5|NTLM$/i', $smtp_auth)) {
                    echo '<span class="red">' . trans("Fatal error: smtp_auth value not supported! Can't continue, exiting.") . '</span><br>';
                }

                $quiet = false;
                $test = false;

                $LMS->SendInvoices(
                    $docs,
                    'frontend',
                    compact(
                        'SMARTY',
                        'invoice_filename',
                        'dnote_filename',
                        'debug_email',
                        'mail_body',
                        'mail_subject',
                        'mail_format',
                        'currtime',
                        'sender_email',
                        'sender_name',
                        'extrafile',
                        'dsn_email',
                        'reply_email',
                        'mdn_email',
                        'notify_email',
                        'quiet',
                        'test',
                        'add_message',
                        'message_attachments',
                        'aggregate_documents',
                        'financial_history_reverse_order',
                        'financial_history_item_description_format',
                        'which',
                        'duplicate_date',
                        'smtp_options',
                        'combine_documents',
                        'skip_mail_substitution'
                    )
                );
            }
        }
    }

    echo '<script type="text/javascript">';
    echo "history.replaceState({}, '', location.href.replace(/&(is_sure=1|sent=[01])/gi, '') + '&sent="
        . ($invoiceSendHasEligibleDocs ? '1' : '0') . "');";
    echo '</script>';
}

$SMARTY->display('footer.html');
