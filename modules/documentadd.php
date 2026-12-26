<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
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

check_file_uploads();

$SMARTY->setDefaultResourceType('file');

require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'customerconsents.php');
include(MODULES_DIR . DIRECTORY_SEPARATOR . 'document.inc.php');

if (isset($_POST['document'])) {
    $document = $_POST['document'];
    $template_dir = GetDocumentTemplateDirectory($document['templ'] ?? null, $doc_dir);
    if ($template_dir === null) {
        $document['templ'] = '';
    }

    $document['customerid'] = isset($_POST['customerid']) ? intval($_POST['customerid']) : intval($_POST['customer']);

    $document['default-consents'] = $LMS->getCustomerConsents($document['customerid']);

    $error = array();

    if (!$LMS->CustomerExists(intval($document['customerid'])) || !$LMS->checkUserCustomerPermission(intval($document['customerid']))) {
        $error['customer'] = trans('Customer not selected!');
        $error['customerid'] = trans('Customer not selected!');
    }

    if (!$document['type']) {
        $error['type'] = trans('Document type is required!');
    }

    if (!$document['title']) {
        $error['title'] = trans('Document title is required!');
    }

    // check if selected customer can use selected numberplan
    if ($document['numberplanid'] && $document['customerid']) {
        if (!$DB->GetOne('SELECT 1 FROM numberplanassignments
                WHERE planid = ? AND divisionid IN (SELECT divisionid
            FROM customers WHERE id = ?)', array($document['numberplanid'], $document['customerid']))) {
            $error['number'] = trans('Selected numbering plan doesn\'t match customer\'s division!');
        } elseif (!$LMS->checkNumberPlanAccess($document['numberplanid'])) {
            $error['numberplanid'] = trans('Permission denied!');
        }
    }

    $currtime = time();

    if (ConfigHelper::checkPrivilege('document_consent_date')) {
        if ($document['cdate']) {
            [$year, $month, $day] = explode('/', $document['cdate']);
            if (checkdate($month, $day, $year)) {
                $document['cdate'] = mktime(
                    date('G', $currtime),
                    date('i', $currtime),
                    date('s', $currtime),
                    $month,
                    $day,
                    $year
                );
                $currmonth = $month;
            } else {
                $error['cdate'] = trans('Incorrect date format!');
                $document['cdate'] = $currtime;
            }
        }
    } else {
        $document['cdate'] = $currtime;
    }

    if (ConfigHelper::checkPrivilege('document_consent_date') && $document['cdate'] && !isset($warnings['document-cdate-'])) {
        if (!ConfigHelper::checkConfig('documents.disable_cdate_validation') && $document['type']) {
            if (empty($document['numberplanid'])) {
                $maxdate = $DB->GetOne(
                    'SELECT MAX(cdate) FROM documents WHERE type = ? AND numberplanid IS NULL',
                    array($document['type'])
                );
            } else {
                $maxdate = $DB->GetOne(
                    'SELECT MAX(cdate) FROM documents WHERE type = ? AND numberplanid = ?',
                    array($document['type'], $document['numberplanid'])
                );
            }

            if ($document['cdate'] < $maxdate) {
                $warning['document[cdate]'] = trans(
                    'Last date of document settlement is $a. If sure, you want to write document with date of $b, then click "Submit" again.',
                    date('Y/m/d H:i', $maxdate),
                    date('Y/m/d H:i', $document['cdate'])
                );
            }
        }
    } elseif (!$document['cdate']) {
        $document['cdate'] = $currtime;
    }

    if (!$error) {
        if ($document['number'] == '') {
            // check number
            $tmp = $LMS->GetNewDocumentNumber(array(
                'doctype' => $document['type'],
                'planid' => $document['numberplanid'],
                'customerid' => $document['customerid'],
                'reference' => empty($document['reference']) ? null : $document['reference'],
                'cdate' => $document['cdate'],
            ));
            $document['number'] = $tmp ?: 0;
            $autonumber = true;
        } elseif (!preg_match('/^[0-9]+$/', $document['number'])) {
            $error['number'] = trans('Document number must be an integer!');
        } elseif ($LMS->DocumentExists(array(
            'number' => $document['number'],
            'doctype' => $document['type'],
            'planid' => $document['numberplanid'],
            'customerid' => $document['customerid'],
            'reference' => empty($document['reference']) ? null : $document['reference'],
            'cdate' => $document['cdate'],
        ))) {
            $error['number'] = trans('Document with specified number exists!');
        }
    }

    $allow_past_date = ConfigHelper::checkConfig('documents.allow_past_date', true);
    if (!$allow_past_date) {
        $today = strtotime('today');
    }

    if (empty($document['fromdate'])) {
        $document['fromdate'] = 0;
    } elseif (!is_numeric($document['fromdate'])) {
        $error['fromdate'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
    } elseif (!$allow_past_date && $document['fromdate'] < $today) {
        die('From date can not be earlier than current date!');
    }

    if (empty($document['todate'])) {
        $document['todate'] = 0;
    } elseif (!is_numeric($document['todate'])) {
        $error['todate'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
    } elseif (!$allow_past_date && $document['todate'] < $today) {
        die('To date can not be earlier than current date!');
    } else {
        $document['todate'] = strtotime('tomorrow', $document['todate']) - 1;
    }

    if (empty($document['startdate'])) {
        $document['startdate'] = 0;
    } elseif (!is_numeric($document['startdate'])) {
        $error['startdate'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
    }
    /*
    elseif (!empty($document['fromdate']) && $document['fromdate'] > $document['startdate']) {
        $error['startdate'] = trans('Start date can not be earlier than "from" date!');
    } elseif ($document['startdate'] < strtotime('today')) {
        $error['startdate'] = trans('Start date can not be earlier than current date!');
    }
    */

    if (!empty($document['todate']) && $document['fromdate'] > $document['todate']) {
        $error['todate'] = trans('Start date can\'t be greater than end date!');
    }

    if (empty($document['confirmdate'])) {
        $document['confirmdate'] = 0;
    } elseif (!is_numeric($document['confirmdate']) && !isset($document['closed'])) {
        $error['confirmdate'] = trans('Incorrect date format! Enter date in YYYY/MM/DD format!');
    }

    // validate tariff selection list when promotions are active only
    if (isset($document['assignment']) && !empty($document['assignment']['schemaid'])) {
        // validate selected promotion schema properties
        $selected_assignment = $document['assignment'];
        $selected_assignment['datefrom'] = $document['fromdate'];
        $selected_assignment['dateto'] = $document['todate'];

        $result = $LMS->ValidateAssignment($selected_assignment);
        if (!empty($result['error'])) {
            $error = array_merge($error, $result['error']);
        }
        unset($result['error']);
        extract($result);

        if (!$LMS->CheckSchemaModifiedValues($a)) {
            $error['promotion-select'] = trans('Illegal promotion schema period value modification!');
        }
    } else {
        $selected_assignment = null;
    }

    $files = array();

    if (!isset($_GET['ajax'])) {
        if (isset($document['reference']) && $document['reference']) {
            $document['reference'] = $DB->GetRow(
                'SELECT
                    d.id,
                    d.type,
                    d.fullnumber,
                    d.cdate,
                    dc.fromdate,
                    dc.todate
                FROM documents d
                JOIN documentcontents dc ON dc.docid = d.id
                JOIN docrights r ON r.doctype = d.type AND r.userid = ? AND (r.rights & ?) > 0
                JOIN customerview c ON c.id = d.customerid
                WHERE d.id = ?',
                array(Auth::GetCurrentUser(), DOCRIGHT_VIEW, $document['reference'])
            );
        }

        $document['template'] = $DB->GetOne('SELECT template FROM numberplans WHERE id = ?', array($document['numberplanid']));
        $fullnumber = docnumber(array(
            'number' => $document['number'],
            'template' => $document['template'],
            'cdate' => $document['cdate'],
            'customerid' => $document['customerid'],
        ));
        $document['nr'] = $document['fullnumber'] = $fullnumber;

        $customer = $LMS->GetCustomer($document['customerid']);
        $division = $LMS->GetDivision($customer['divisionid']);

        if (!empty($document['templ'])) {
            $result = '';
            $script_result = '';

            // read template information
            include($template_dir . DIRECTORY_SEPARATOR . 'info.php');

            if (isset($engine['vhosts']) && isset($engine['vhosts'][$_SERVER['HTTP_HOST']])) {
                $engine = array_merge($engine, $engine['vhosts'][$_SERVER['HTTP_HOST']]);
            }

            if (!isset($document['archive-reference']) && isset($engine['archive-reference-document'])) {
                $document['archive-reference'] = false;
            }

            // call plugin
            if (!empty($engine['plugin'])) {
                if (is_readable($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR
                    . $engine['name'] . DIRECTORY_SEPARATOR . $engine['plugin'] . '.php')) {
                    include($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $engine['name']
                        . DIRECTORY_SEPARATOR . $engine['plugin'] . '.php');
                }
                if (is_readable($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR
                    . $engine['name'] . DIRECTORY_SEPARATOR . $engine['plugin'] . '.js')) {
                    $script_result = '<script src="' . $_SERVER['REQUEST_URI'] . '&template=' . $engine['name'] . '"></script>';
                }
            } else {
                $result = $script_result = '';
            }

            // get plugin content
            $SMARTY->assign('plugin_result', $result);
            $SMARTY->assign('script_result', $script_result);
            $SMARTY->assign('attachment_result', GenerateAttachmentHTML(
                $template_dir,
                $engine,
                $document['attachments'] ?? array()
            ));

            if (empty($error) && empty($warning)) {
                // prepare some useful customer properties to use in document templates
                if (!empty($document['assignment']['location_address_id'])) {
                    $location_address_id = intval($document['assignment']['location_address_id']);
                    $location_address = $LMS->GetAddress($location_address_id);
                } else {
                    $location_address = null;
                }

                if (!empty($document['assignment']['recipient_address_id'])) {
                    $recipient_address_id = intval($document['assignment']['recipient_address_id']);
                    $recipient_address = $LMS->GetAddress($recipient_address_id);
                    $recipient_address['ten'] = $LMS->getRecipientTen($recipient_address_id);
                    $recipient_address['entity_type'] = $LMS->getEntityType($recipient_address_id);
                } else {
                    $recipient_address = null;
                }

                $hook_data = $LMS->executeHook(
                    'documentadd_prepare_data',
                    compact('customer', 'division', 'location_address', 'recipient_address', 'document', 'engine')
                );
                if (!empty($hook_data) && is_array($hook_data)) {
                    extract($hook_data);
                }

                $SMARTY->assign(array(
                    'customer' => $customer,
                    'customerinfo' => $customer,
                    'division' => $division,
                    'location_address' => $location_address,
                    'recipient_address' => $recipient_address,
                    'document' => $document,
                    'engine' => $engine,
                ));

                ConfigHelper::setFilter($customer['divisionid'], Auth::GetCurrentUser());

                $company_logo = ConfigHelper::getConfig('documents.company_logo', '', true);
                if (strlen($company_logo) && strpos($company_logo, DIRECTORY_SEPARATOR) !== 0) {
                    $company_logo = SYS_DIR . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . $company_logo;
                }

                $company_logo_width = intval(ConfigHelper::getConfig('documents.company_logo_width', '150'));

                $project_logo = ConfigHelper::getConfig('documents.project_logo', '', true);
                if (strlen($project_logo) && strpos($project_logo, DIRECTORY_SEPARATOR) !== 0) {
                    $project_logo = SYS_DIR . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . $project_logo;
                }

                $date_format = ConfigHelper::getConfig('documents.date_format', 'd.m.Y');

                $default_header = ConfigHelper::getConfig('documents.default_header', '', true);
                if (strlen($default_header) && is_readable($default_header)) {
                    $header = $SMARTY->fetch($default_header);
                } else {
                    $header = '';
                }

                $default_footer = ConfigHelper::getConfig('documents.default_footer', '', true);
                if (strlen($default_footer) && is_readable($default_footer)) {
                    $footer = $SMARTY->fetch($default_footer);
                } else {
                    $footer = '';
                }

                $SMARTY->assign(
                    compact('company_logo', 'company_logo_width', 'project_logo', 'date_format', 'header', 'footer')
                );

                $outputs = array();

                // run template engine
                if (is_readable($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR
                    . $engine['engine'] . DIRECTORY_SEPARATOR . 'engine.php')) {
                    $SMARTY->AddTemplateDir(
                        array(
                            'documentadd' => $doc_dir . DIRECTORY_SEPARATOR . 'templates'
                                . DIRECTORY_SEPARATOR . $engine['name']
                        )
                    );
                    require_once($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR
                        . $engine['engine'] . DIRECTORY_SEPARATOR . 'engine.php');
                } else {
                    $SMARTY->AddTemplateDir(
                        array(
                            'documentadd' => DOC_DIR . DIRECTORY_SEPARATOR . 'templates'
                                . DIRECTORY_SEPARATOR . 'default'
                        )
                    );
                    require_once(DOC_DIR . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR
                        . 'default' . DIRECTORY_SEPARATOR . 'engine.php');
                }

                if (empty($outputs) && !empty($output)) {
                    $outputs[] = array(
                        'filename' => $engine['output'],
                        'content-type' => $engine['content_type'],
                        'output' => $output
                    );
                }

                if (!empty($outputs)) {
                    $generated_files = [];
                    foreach ($outputs as $output) {
                        $file = tempnam(sys_get_temp_dir(), 'lms-document-attachment-');
                        $written = $file === false ? false : file_put_contents($file, $output['output']);
                        if ($written === false
                            || (is_string($output['output']) && $written !== strlen($output['output']))) {
                            if ($file !== false) {
                                @unlink($file);
                            }
                            foreach ($generated_files as $generated_file) {
                                @unlink($generated_file['tmpname']);
                            }
                            $generated_files = [];
                            $error['templ'] = trans('Problem during file generation!');
                            break;
                        }

                        $generated_files[] = [
                            'tmpname' => $file,
                            'filename' => $output['filename'],
                            'name' => $output['filename'],
                            'type' => $output['content-type'],
                            'md5sum' => md5_file($file),
                            'attachmenttype' => 1,
                        ];
                    }
                    $files = array_merge($files, $generated_files);
                } else {
                    if (empty($error)) {
                        $error['templ'] = trans('Problem during file generation!');
                    }
                }
            }
        }
    }

    $result = handle_file_uploads('attachments', $error);
    extract($result);
    $SMARTY->assign('fileupload', $fileupload);

    if (!empty($attachments)) {
        foreach ($attachments as $attachment) {
            $attachment['tmpname'] = $tmppath . DIRECTORY_SEPARATOR . $attachment['name'];
            $attachment['filename'] = $attachment['name'];
            $attachment['md5sum'] = md5_file($attachment['tmpname']);
            $attachment['attachmenttype'] = 0;
            $files[] = $attachment;
        }
    }
    if (!empty($document['attachments'])) {
        foreach ($document['attachments'] as $attachment => $value) {
            if (isset($engine['attachments'][$attachment])) {
                $filename = $engine['attachments'][$attachment];
            } else {
                foreach ($engine['attachments'] as $idx => $file) {
                    if ($file['label'] == $attachment) {
                        break;
                    }
                }
                $filename = $engine['attachments'][$idx]['name'];
            }
            if ($filename[0] != DIRECTORY_SEPARATOR) {
                $filename = $template_dir . DIRECTORY_SEPARATOR . $filename;
            }
            $files[] = array(
                'tmpname' => null,
                'filename' => basename($filename),
                'name' => $filename,
                'type' => mime_content_type($filename),
                'md5sum' => md5_file($filename),
                'attachmenttype' => 0,
            );
        }
    }

    if (!empty($engine['promotion-schema-selection'])) {
        $promotionattachments = array();
        if (!empty($document['assignment']['promotion-attachments'])) {
            $promotionattachments = array_merge($promotionattachments, $document['assignment']['promotion-attachments']);
        }
        if (!empty($document['assignment']['promotion-schema-attachments'])) {
            $promotionattachments = array_merge($promotionattachments, $document['assignment']['promotion-schema-attachments']);
        }
        $promotionattachments = Utils::filterIntegers($promotionattachments);
        if (!empty($promotionattachments)) {
            $promotionattachments = $DB->GetAll(
                'SELECT *
                FROM promotionattachments
                WHERE id IN ?',
                array(
                    $promotionattachments,
                )
            );
            if (!empty($promotionattachments)) {
                foreach ($promotionattachments as $attachment) {
                    $filename = STORAGE_DIR . DIRECTORY_SEPARATOR
                        . (empty($attachment['promotionschemaid']) ? 'promotions' : 'promotionschemas')
                        . DIRECTORY_SEPARATOR . $attachment[empty($attachment['promotionschemaid']) ? 'promotionid' : 'promotionschemaid']
                        . DIRECTORY_SEPARATOR . $attachment['filename'];
                    if (is_readable($filename)) {
                        $files[] = array(
                            'tmpname' => null,
                            'filename' => basename($filename),
                            'name' => $filename,
                            'type' => $attachment['contenttype'],
                            'md5sum' => md5_file($filename),
                            'attachmenttype' => 0,
                        );
                    }
                }
            }
        }
    }

    if (empty($files) && empty($document['templ'])) {
        $error['files'] = trans('You must to specify file for upload or select document template!');
    }

    if (!$error && !$warning) {
        $error = $LMS->AddDocumentFileAttachments($files);
        if (empty($error) && !empty($tmppath)) {
            rrmdir($tmppath);
        }
    }

    $supported_customer_consents = $CCONSENTS;
    if (!empty($engine['supported-customer-consents'])) {
        $engine['supported-customer-consents'] = array_flip($engine['supported-customer-consents']);
        $supported_customer_consents = array_filter(
            $supported_customer_consents,
            function ($consent, $consent_id) use ($engine) {
                if (is_array($consent)) {
                    return isset($engine['supported-customer-consents'][$consent_id]);
                } else {
                    return isset($engine['supported-customer-consents'][$consent]);
                }
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    if (!$error && !$warning) {
        $time = time();

        $DB->BeginTrans();

        // if document will not be closed now we should store commit flags in documents table
        // to allow restore commit flags later during document close process
        if (isset($document['closed']) || !isset($selected_assignment)) {
            $commit_flags = 0;
        } else {
            $commit_flags = $selected_assignment['existing_assignments']['operation'];
            if ($commit_flags && isset($selected_assignment['existing_assignments']['reference_document_limit'])) {
                $commit_flags += 16;
            }
        }

        if (empty($document['closed'])) {
            $closed = 0;
        } else {
            $confirmPermission = $LMS->checkDocumentPermission($document['type'], DOCRIGHT_CONFIRM);
            if (empty($confirmPermission)) {
                $closed = 0;
            } else {
                $closed = 1;
            }
        }

        $args = [
            'type' => $document['type'],
            'number' => $document['number'],
            SYSLOG::RES_NUMPLAN => empty($document['numberplanid']) ? null : $document['numberplanid'],
            'cdate' => $document['cdate'],
            'sdate' => empty($closed) ? 0 : $time,
            'confirm_' . SYSLOG::getResourceKey(SYSLOG::RES_USER) => empty($closed) ? null : Auth::GetCurrentUser(),
            'confirmdate' => empty($closed) && !empty($document['confirmdate']) ? strtotime('+ 1 day', $document['confirmdate']) - 1 : 0,
            SYSLOG::RES_CUST => $document['customerid'],
            SYSLOG::RES_USER => Auth::GetCurrentUser(),
            'name' => $customer['customername'],
            'address' => $customer['address'] ?: '',
            'zip' => $customer['zip'] ?: '',
            'city' => $customer['city'] ?: '',
            'ten' => $customer['ten'] ?: '',
            'ssn' => $customer['ssn'] ?: '',
            SYSLOG::RES_DIV => $customer['divisionid'] ?: null,
            'div_name' => $division['name'] ?: '',
            'div_shortname' => $division['shortname'] ?: '',
            'div_address' => $division['address'] ?: '',
            'div_city' => $division['city'] ?: '',
            'div_zip' => $division['zip'] ?: '',
            'div_' . SYSLOG::getResourceKey(SYSLOG::RES_COUNTRY) => $division['countryid'] ?: null,
            'div_ten' => $division['ten'] ?: '',
            'div_regon' => $division['regon'] ?: '',
            'div_account' => $division['account'] ?: '',
            'div_inv_header' => $division['inv_header'] ?: '',
            'div_inv_footer' => $division['inv_footer'] ?: '',
            'div_inv_author' => $division['inv_author'] ?: '',
            'div_inv_cplace' => $division['inv_cplace'] ?: '',
            'closed' => empty($closed) ? DOC_OPEN : DOC_CLOSED,
            'fullnumber' => $fullnumber,
            'reference' => empty($document['reference']) ? null : $document['reference']['id'],
            'template' => empty($document['templ']) ? null : $document['templ'],
            'commitflags' => $commit_flags,
        ];

        $DB->Execute(
            'INSERT INTO documents (type, number, numberplanid, cdate, sdate, cuserid, confirmdate,
            customerid, userid, name, address, zip, city, ten, ssn, divisionid,
            div_name, div_shortname, div_address, div_city, div_zip, div_countryid, div_ten, div_regon,
            div_account, div_inv_header, div_inv_footer, div_inv_author, div_inv_cplace, closed, fullnumber,
            reference, template, commitflags)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            $args
        );

        $docid = $DB->GetLastInsertID('documents');

        $args[SYSLOG::RES_DOC] = $docid;

        if ($SYSLOG) {
            $SYSLOG->AddMessage(SYSLOG::RES_DOC, SYSLOG::OPER_ADD, $args);
        }

        $args = [
            SYSLOG::RES_DOC => $docid,
            'title' => $document['title'],
            'fromdate' => $document['fromdate'],
            'todate' => $document['todate'],
            'description' => $document['description'],
            'dynamicperiod' => empty($document['dynamicperiod']) ? 0 : 1,
        ];

        $DB->Execute(
            'INSERT INTO documentcontents (docid, title, fromdate, todate, description, dynamicperiod)
            VALUES (?, ?, ?, ?, ?, ?)',
            $args
        );

        if ($SYSLOG) {
            $SYSLOG->AddMessage(SYSLOG::RES_DOCCONTENT, SYSLOG::OPER_ADD, $args);
        }

        $LMS->AddDocumentAttachments($docid, $files);

        // template post-action
        if (!empty($engine['post-action']) && is_readable($doc_dir . DIRECTORY_SEPARATOR . 'templates'
            . DIRECTORY_SEPARATOR . $engine['name'] . DIRECTORY_SEPARATOR . $engine['post-action'] . '.php')) {
            include($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $engine['name']
                . DIRECTORY_SEPARATOR . $engine['post-action'] . '.php');
        }

        if (!isset($document['assignment']['dont-create-assignments'])) {
            if (isset($selected_assignment)) {
                $selected_assignment['docid'] = $docid;
                $selected_assignment['customerid'] = $document['customerid'];
                $selected_assignment['reference'] = $document['reference']['id'] ?? null;
                if (empty($from)) {
                    [$year, $month, $day] = explode('/', date('Y/n/j'));
                    $selected_assignment['datefrom'] = mktime(0, 0, 0, $month, $day, $year);
                } else {
                    $selected_assignment['datefrom'] = $from;
                }
                if (!empty($document['startdate'])) {
                    $selected_assignment['datefrom'] = $document['startdate'];
                }
                $selected_assignment['dateto'] = $to;
                $schemaid = $selected_assignment['schemaid'];

                // create assignments basing on selected promotion schema
                $selected_assignment['period'] = $period;
                $selected_assignment['at'] = $at;
                $selected_assignment['commited'] = empty($closed) ? 0 : 1;
                $selected_assignment['align-periods'] = isset($document['assignment']['align-periods']);
                $selected_assignment['dynamicperiod'] = empty($document['dynamicperiod']) ? 0 : 1;
                if (!empty($engine['customer-consent-selection'])) {
                    $selected_assignment['consents'] = isset($document['consents']) ? $document['consents'] : array();
                    $selected_assignment['supported-customer-consents'] = array_keys($supported_customer_consents);
                }

                if ($selected_assignment['schemaid'] && is_array($selected_assignment['sassignmentid'][$schemaid])) {
                    $selected_assignment['sassignmentid'] = $selected_assignment['sassignmentid'][$schemaid];
                    $selected_assignment['values'] = $selected_assignment['values'][$schemaid] ?? array();
                    $selected_assignment['counts'] = $selected_assignment['counts'][$schemaid];
                    $selected_assignment['backwardperiods'] = $selected_assignment['backwardperiods'][$schemaid];
                    $selected_assignment['snodes'] = $selected_assignment['snodes'][$schemaid] ?? array();
                    $selected_assignment['sphones'] = $selected_assignment['sphones'][$schemaid] ?? array();
                }

                if (empty($document['dynamicperiod']) || $selected_assignment['commited']) {
                    if ($selected_assignment['commited']) {
                        $LMS->UpdateExistingAssignments($selected_assignment);
                    }

                    $LMS->addAssignmentsForSchema($selected_assignment);
                } else {
                    $selected_assignment['commited'] = 1;

                    $args = [
                        'attributes' => serialize($selected_assignment),
                        SYSLOG::RES_DOC => $docid,
                    ];

                    $DB->Execute(
                        'UPDATE documentcontents SET attributes = ? WHERE docid = ?',
                        $args
                    );

                    if ($SYSLOG) {
                        $SYSLOG->AddMessage(SYSLOG::RES_DOCCONTENT, SYSLOG::OPER_UPDATE, $args);
                    }
                }
            }

            if (!empty($engine['customer-consent-selection']) && !empty($closed)) {
                $LMS->updateCustomerConsents(
                    $document['customerid'],
                    array_keys($document['default-consents']),
                    array_keys($document['consents']),
                    array_keys($supported_customer_consents)
                );
            }
        }

        $DB->CommitTrans();

        if ($LMS->DocumentExists($docid)) {
            if (!empty($document['archive-reference']) && !empty($document['reference'])) {
                $LMS->ArchiveDocuments([$document['reference']['id']]);
            }

            $hook_data = $LMS->executeHook(
                'documentadd_after_submit',
                array(
                    'docid' => $docid,
                    'document' => $document
                )
            );
            $document = $hook_data['document'];

            if (isset($document['closed'])) {
                $LMS->CommitDocuments(array($docid), false, false);
            }

            if (!empty($document['confirmdate'])) {
                $document['id'] = $docid;
                $document['fullnumber'] = $fullnumber;
                $LMS->NewDocumentCustomerNotifications($document);
            }

            if (!empty($document['sendmail'])) {
                $docs = $DB->GetAll(
                    "SELECT
                        d.id,
                        d.type,
                        d.customerid,
                        d.name,
                        m.email,
                        p.phone
                    FROM documents d
                    JOIN (
                        SELECT
                            customerid, "
                            . $DB->GroupConcat('contact') . " AS email
                        FROM customercontacts
                        WHERE (type & ?) = ?
                        GROUP BY customerid
                    ) m ON m.customerid = d.customerid
                    LEFT JOIN (
                        SELECT
                            customerid, "
                            . $DB->GroupConcat('contact') . " AS phone
                        FROM customercontacts
                        WHERE (type & ?) = ?
                        GROUP BY customerid
                    ) p ON p.customerid = d.customerid
                    WHERE d.id = ?",
                    array(
                        CONTACT_EMAIL | CONTACT_DOCUMENTS | CONTACT_DISABLED,
                        CONTACT_EMAIL | CONTACT_DOCUMENTS,
                        CONTACT_MOBILE | CONTACT_DOCUMENTS | CONTACT_DISABLED,
                        CONTACT_MOBILE | CONTACT_DOCUMENTS,
                        $docid,
                    )
                );

                $errors = array();

                if (empty($errors)) {
                    $reference_document = !empty($document['sendmail-with-reference-document']);

                    $result = $LMS->SendDocuments(
                        $docs,
                        'userpanel',
                        compact(
                            'currtime',
                            'reference_document'
                        )
                    );

                    if (!empty($result['errors'])) {
                        $errors = array_merge($errors, $result['errors']);
                    }
                }

                if (!empty($errors)) {
                    $doc = reset($docs);
                    $doc['title'] = trans(
                        '$a no. $b issued on $c',
                        $DOCTYPES[$document['type']],
                        $document['fullnumber'],
                        date('Y/m/d', $document['cdate'])
                    );

                    $SMARTY->display('header.html');

                    echo '<h1>' . trans('Document send') . '</h1>';

                    echo htmlspecialchars($doc['title'] . ': ' . $doc['email']) . '<br>';
                    flush();
                    ob_flush();

                    echo '<span class="red">' . implode('<br>', $errors) . '</span><br>';

                    echo '<script type="text/javascript">';
                    echo "history.replaceState({}, '', location.href.replace(/&(is_sure|sent)=1/gi, '') + '&sent=1');";
                    echo '</script>';

                    $SMARTY->display('footer.html');
                    $SESSION->close();
                    die;
                }
            }
        }

        if (!isset($document['reuse'])) {
            if (isset($_GET['print'])) {
                $SESSION->save('documentprint', $docid);
                $SESSION->save('document-with-attachments', isset($_POST['with-attachments']));
            }

            $SESSION->redirect('?m=documentlist&c=' . $document['customerid']);
        }

        //unset($document['title']);
        unset($document['number']);
        unset($document['description']);
        unset($document['fromdate']);
        unset($document['todate']);
    } else {
        if (isset($autonumber)) {
            $document['number'] = '';
        }

        if (!empty($engine['supported-customer-consents'])) {
            $document['default-consents'] = array_filter(
                $document['default-consents'],
                function ($consent, $consent_id) use ($engine) {
                    if (is_array($consent)) {
                        return isset($engine['supported-customer-consents'][$consent_id]);
                    } else {
                        return isset($engine['supported-customer-consents'][$consent]);
                    }
                },
                ARRAY_FILTER_USE_BOTH
            );
        }
        $SMARTY->assign('supported_customer_consents', $supported_customer_consents);
    }
} else {
    $document['customerid'] = isset($_GET['cid']) ? intval($_GET['cid']) : '';
    if (isset($_GET['type'])) {
        $document['type'] = intval($_GET['type']);
    } else {
        $document['type'] = '';

        $default_type = ConfigHelper::getConfig('documents.default_type', '', true);
        if (strlen($default_type)) {
            $doctype_aliases_flipped = array_flip($DOCTYPE_ALIASES);
            if (ctype_digit($default_type)) {
                if (isset($DOCTYPE_ALIASES[$default_type])) {
                    $document['type'] = $default_type;
                }
            } else {
                if (isset($doctype_aliases_flipped[$default_type])) {
                    $document['type'] = $doctype_aliases_flipped[$default_type];
                }
            }
        }
    }

    $template_dir = GetDocumentTemplateDirectory($_GET['templ'] ?? null, $doc_dir);
    if ($template_dir !== null) {
        $document['templ'] = $_GET['templ'];

        $result = '';
        $script_result = '';

        // read template information
        if (!empty($template_dir)) {
            include($template_dir . DIRECTORY_SEPARATOR . 'info.php');
        }

        if (!empty($engine['title'])) {
            $document['title'] = $engine['title'];
        }

        // call plugin
        if (!empty($engine['plugin'])) {
            if (is_readable($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR
                . $engine['name'] . DIRECTORY_SEPARATOR . $engine['plugin'] . '.php')) {
                include($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $engine['name']
                    . DIRECTORY_SEPARATOR . $engine['plugin'] . '.php');
            }
            if (is_readable($doc_dir . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR
                . $engine['name'] . DIRECTORY_SEPARATOR . $engine['plugin'] . '.js')) {
                $script_result = '<script src="' . $_SERVER['REQUEST_URI'] . '&template=' . $engine['name'] . '"></script>';
            }
        }
        // get plugin content
        $SMARTY->assign('plugin_result', $result);
        $SMARTY->assign('script_result', $script_result);
    }

    $default_document_type = ConfigHelper::getConfig(
        'assignments.default_document_type',
        ConfigHelper::getConfig('phpui.default_assignment_invoice')
    );
    if (!empty($default_document_type)) {
        if (preg_match('/^[0-9]+$/', $default_document_type)) {
            $document['assignment']['invoice'] = $default_document_type;
        } elseif (ConfigHelper::checkValue($default_document_type)) {
            $document['assignment']['invoice'] = DOC_INVOICE;
        }
    }
    $default_assignment_settlement = ConfigHelper::getConfig(
        'assignments.default_begin_period_settlement',
        ConfigHelper::getConfig('phpui.default_assignment_settlement')
    );
    if (!empty($default_assignment_settlement)) {
        if (preg_match('/^[0-9]+$/', $default_assignment_settlement)) {
            $document['assignment']['settlement'] = $default_assignment_settlement;
        } elseif (ConfigHelper::checkValue($default_assignment_settlement)) {
            $document['assignment']['settlement'] = 1;
        }
    }
    $document['assignment']['last-settlement'] = ConfigHelper::checkConfig(
        'assignments.default_end_period_settlement',
        ConfigHelper::checkConfig('phpui.default_assignment_last_settlement')
    );
    $document['assignment']['align-periods'] = ConfigHelper::checkConfig(
        'assignments.default_align_periods',
        ConfigHelper::checkConfig('phpui.default_assignment_align_periods', true)
    );
    $default_assignment_period = ConfigHelper::getConfig(
        'assignments.default_period',
        ConfigHelper::getConfig('phpui.default_assignment_period')
    );
    if (!empty($default_assignment_period)) {
        $document['assignment']['period'] = $default_assignment_period;
    }
    $default_assignment_at = ConfigHelper::getConfig(
        'assignments.default_at',
        ConfigHelper::getConfig('phpui.default_assignment_at')
    );
    if (!empty($default_assignment_at)) {
        $document['assignment']['at'] = $default_assignment_at;
    }

    $document['assignment']['check_all_terminals'] =
        ConfigHelper::checkConfig(
            'promotions.schema_all_terminal_check',
            ConfigHelper::checkConfig('phpui.promotion_schema_all_terminal_check')
        );

    $default_existing_assignment_operation = ConfigHelper::getConfig(
        'assignments.default_existing_operation',
        ConfigHelper::getConfig('phpui.default_existing_assignment_operation', 'keep')
    );
    $existing_assignment_operation_map = array(
        'keep' => EXISTINGASSIGNMENT_KEEP,
        'suspend' => EXISTINGASSIGNMENT_SUSPEND,
        'cut' => EXISTINGASSIGNMENT_CUT,
        'delete' => EXISTINGASSIGNMENT_DELETE,
    );
    if (isset($existing_assignment_operation_map[$default_existing_assignment_operation])) {
        $document['assignment']['existing_assignments']['operation'] = $existing_assignment_operation_map[$default_existing_assignment_operation];
    } else {
        $document['assignment']['existing_assignments']['operation'] = EXISTINGASSIGNMENT_KEEP;
    }

    $document['assignment']['dont-create-assignments'] = ConfigHelper::checkConfig('assignments.default_dont_create_assignments');

    $document['dynamicperiod'] = ConfigHelper::checkConfig('documents.default_dynamic_period');

    $document['consents'] = $document['default-consents'] = isset($document['customerid']) && intval($document['customerid'])
        ? (
            isset($engine['default-customer-consents']) && is_array($engine['default-customer-consents'])
                ? array_flip($engine['default-customer-consents'])
                : $LMS->getCustomerConsents($document['customerid'])
        )
        : array();

    $document['cdate'] = isset($_GET['cdate']) ? strtotime($_GET['cdate']) : time();

    $confirmDateDefaultDays = ConfigHelper::getConfig('documents.confirm_date_default_days', null, true);
    if (isset($confirmDateDefaultDays)) {
        $confirmDateDefaultDays = intval($confirmDateDefaultDays);
        $document['confirmdate'] = strtotime('+ ' . $confirmDateDefaultDays . ' days');
    }

    $document['reuse'] = ConfigHelper::checkConfig('documents.default_reuse');
}

$SMARTY->setDefaultResourceType('extendsall');

$rights = $DB->GetCol(
    'SELECT doctype FROM docrights WHERE userid = ? AND (rights & ?) > 0',
    array(Auth::GetCurrentUser(), DOCRIGHT_CREATE)
);

if (!$rights) {
    $SMARTY->display('noaccess.html');
    die;
}

if (isset($document['type'])) {
    $customerid = $document['customerid'] ?? null;
    $numberplans = GetDocumentNumberPlans($document['type'], $customerid);
} else {
    $numberplans = array();
}
$SMARTY->assign('numberplans', $numberplans);
$SMARTY->assign('planDocumentType', $document['type'] ?? null);

$docengines = GetDocumentTemplates($rights, $document['type'] ?? null);

if (isset($document['type']) && !empty($docengines) && !isset($_POST['document'])) {
    $defaultDocEngine = array_filter(
        $docengines,
        function ($engine) use ($document) {
            return !empty($engine['default'][$document['type']]);
        }
    );
    $defaultDocEngine = reset($defaultDocEngine);
    if (!empty($defaultDocEngine)) {
        $SMARTY->assign('defaultDocEngine', $defaultDocEngine);
    }
}

if (empty($document['type'])) {
    $confirmPermission = false;
} else {
    $confirmPermission = $LMS->checkDocumentPermission($document['type'], DOCRIGHT_CONFIRM);
}
$SMARTY->assign('confirm_permission', $confirmPermission ? 1 : 0);

$references = empty($document['customerid']) ? null : $LMS->GetDocuments($document['customerid']);
$SMARTY->assign('references', $references);

$layout['pagetitle'] = trans('New Document');

$SESSION->add_history_entry();

if (!ConfigHelper::checkConfig('phpui.big_networks')) {
    $SMARTY->assign('customers', $LMS->GetCustomerNames());
}

// +++ promotion support
if (isset($document['customerid'])) {
    $promotions = $LMS->GetPromotions();
    $numberplans = $LMS->GetNumberPlans(array(
        'doctype' => DOC_INVOICE,
        'cdate' => null,
        'division' => empty($document['customerid']) ? null : $LMS->GetCustomerDivision($document['customerid']),
        'next' => false,
    ));
} else {
    $promotions = $numberplans = null;
}

$promotionattachments = array();
foreach ($promotions as $promotionid => $promotion) {
    foreach ($promotion['schemas'] as $schemaid => $schema) {
        if (!isset($promotionattachments[$schemaid])) {
            $promotionattachments[$schemaid] = array(
                'promotions' => array(),
                'promotionschemas' => array(),
            );
        }
        $promotionattachments[$schemaid]['promotions'] = array_merge(
            $promotionattachments[$schemaid]['promotions'],
            $promotion['attachments']
        );
        $promotionattachments[$schemaid]['promotionschemas'] = array_merge(
            $promotionattachments[$schemaid]['promotionschemas'],
            $schema['attachments']
        );
    }
}
$SMARTY->assign('promotionattachments', $promotionattachments);

$SMARTY->assign('promotions', $promotions);
$SMARTY->assign('tariffs', $LMS->GetTariffs());
$defaultTaxIds = $LMS->GetTaxes(null, null, true);
if (is_array($defaultTaxIds)) {
    $defaultTaxId = reset($defaultTaxIds);
    $defaultTaxId = $defaultTaxId['id'];
} else {
    $defaultTaxId = 0;
}
$SMARTY->assign('defaultTaxId', $defaultTaxId);
$SMARTY->assign('numberplanlist', $numberplans);
// --- promotion support

$hook_data = array(
    'document' => $document,
);
$hook_data = $LMS->ExecuteHook('documentadd_init', $hook_data);
$document = $hook_data['document'];

$SMARTY->assign('error', $error);
$SMARTY->assign('docrights', $rights);
$SMARTY->assign('docengines', $docengines);
$SMARTY->assign('document', $document);
$SMARTY->display('document/documentadd.html');
