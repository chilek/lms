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

if (isset($_GET['id'])) {
    $containerId = intval($_GET['id']);
}

if (isset($_GET['type'])) {
    $containerType = $_GET['type'];
    if (!preg_match('/^[a-z0-9_]+$/', $containerType)) {
        die;
    }
}

$containerType = $containerType ?? null;
$containerId = $containerId ?? null;

if ((string) $containerType !== ''
    && (!isset(FILE_CONTAINER_TYPE_PRIVILEGES[$containerType])
        || !ConfigHelper::checkPrivilege(FILE_CONTAINER_TYPE_PRIVILEGES[$containerType]))) {
    access_denied();
}

function checkMessageAttachmentAccess($messageId)
{
    global $DB;

    $userid = intval(Auth::GetCurrentUser());
    return (bool) $DB->GetOne(
        'SELECT 1
        FROM messageitems i
        LEFT JOIN customers c ON c.id = i.customerid'
        . ($userid ? ' LEFT JOIN userdivisions ud ON ud.divisionid = c.divisionid AND ud.userid = ' . $userid : '')
        . ' LEFT JOIN (
            SELECT DISTINCT a.customerid
            FROM vcustomerassignments a
            JOIN excludedgroups e ON a.customergroupid = e.customergroupid
            WHERE e.userid = lms_current_user()
        ) e ON e.customerid = i.customerid
        WHERE i.messageid = ?
            AND e.customerid IS NULL'
        . ($userid ? ' AND (c.id IS NULL OR ud.userid IS NOT NULL)' : '')
        . ' LIMIT 1',
        [intval($messageId)]
    );
}

if (isset($_GET['attachmentaction'])) {
    switch ($_GET['attachmentaction']) {
        case 'updatecontainer':
            if (!$LMS->checkFileContainerPermission($containerType, $containerId)
                || ($containerType == 'messageid'
                    && !checkMessageAttachmentAccess($DB->GetOne('SELECT messageid FROM filecontainers WHERE id = ?', [$containerId])))) {
                die;
            }

            header('Content-Type: application/json');
            if ($LMS->UpdateFileContainer(array(
                    'id' => $containerId,
                    'description' => $_POST['description'],
                ))) {
                die('[]');
            } else {
                die(json_encode(array(
                    'error' => trans('Cannot update file container description!'),
                )));
            }
            break;
        case 'deletecontainer':
            if (!$LMS->checkFileContainerPermission($containerType, $containerId)
                || ($containerType == 'messageid'
                    && !checkMessageAttachmentAccess($DB->GetOne('SELECT messageid FROM filecontainers WHERE id = ?', [$containerId])))) {
                access_denied();
            }

            $LMS->DeleteFileContainer($containerId);
            break;
        case 'deletefile':
            $fileId = intval($_POST['fileid'] ?? 0);
            if (!$SESSION->validatePostToken()
                || empty($_GET['id'])
                || empty($fileId)
                || !$LMS->checkFileContainerPermission($containerType, $containerId, $fileId)
                || ($containerType == 'messageid'
                    && !checkMessageAttachmentAccess($DB->GetOne('SELECT messageid FROM filecontainers WHERE id = ?', [$containerId])))) {
                access_denied();
            }

            if (!$LMS->DeleteFileFromContainer($containerId, $fileId)) {
                die(trans('Cannot delete file!'));
            }
            break;
        case 'viewfile':
            $fileId = intval($_GET['fileid']);
            if (!$LMS->checkFileContainerPermission($containerType, $containerId, $fileId)
                || ($containerType == 'messageid'
                    && !checkMessageAttachmentAccess($DB->GetOne('SELECT messageid FROM filecontainers WHERE id = ?', [$containerId])))) {
                die;
            }

            $file = $LMS->GetFile($fileId);
            if (empty($file)) {
                die;
            }

            if (!preg_match('/^text/i', $file['contenttype'])) {
                $pdf = preg_match('/pdf/i', $file['contenttype']);
                if (!isset($_GET['save'])) {
                    if ($pdf) {
                        header('Content-Type: ' . $file['contenttype']);
                        header('Content-Disposition: inline; filename="' . $file['filename'] . '"');
                        header('Content-Transfer-Encoding: binary');
                        header('Content-Length: ' . filesize($file['filepath']));
                    } else {
                        if (isset($_GET['thumbnail']) && ($width = intval($_GET['thumbnail'])) > 0
                            && class_exists('Imagick') && strpos($file['contenttype'], 'image/') === 0) {
                            $imagick = new \Imagick($file['filepath']);
                            $imagick->scaleImage($width, 0);
                            header('Content-Type: ' . $file['contenttype']);
                            echo $imagick->getImageBlob();
                            die;
                        } else {
                            $office2pdf_command = ConfigHelper::getConfig('documents.office2pdf_command', '', true);

                            if (!empty($office2pdf_command) && !empty($_GET['preview-type']) && $_GET['preview-type'] == 'office') {
                                $filename = $file['filename'];
                                $i = strpos($filename, '.');
                                if ($i !== false) {
                                    $extension = mb_substr($filename, $i + 1);
                                    if (preg_match('/^(odt|ods|doc|docx|xls|xlsx|rtf)$/i', $extension)) {
                                        $extension = 'pdf';
                                    }
                                    $filename = mb_substr($filename, 0, $i) . '.' . $extension;
                                }

                                header('Content-Type: application/pdf');
                                header('Cache-Control: private');
                                header('Content-Disposition: inline; filename=' . $filename);

                                echo Utils::office2pdf(array(
                                    'content' => file_get_contents($file['filepath']),
                                    'subject' => trans('Document'),
                                    'doctype' => Utils::docTypeByMimeType($file['contenttype']),
                                    'dest' => 'S',
                                ));
                                die;
                            } else {
                                header('Content-Type: ' . $file['contenttype']);
                                header('Content-Disposition: attachment; filename="' . $file['filename'] . '"');
                            }
                        }
                    }
                } else {
                    header('Content-Type: ' . $file['contenttype']);
                    header('Content-Disposition: attachment; filename="' . $file['filename'] . '"');
                }
                header('Pragma: public');
            }
            echo @file_get_contents($file['filepath']);
            die;
            break;

        case 'downloadzippedcontainer':
            if (!$LMS->checkFileContainerPermission($containerType, $containerId)
                || ($containerType == 'messageid'
                    && !checkMessageAttachmentAccess($DB->GetOne('SELECT messageid FROM filecontainers WHERE id = ?', [$containerId])))) {
                access_denied();
            }

            $LMS->GetZippedFileContainer($containerId);
            die;
            break;
    }
    if (!empty($_GET['restore'])) {
        $SESSION->redirect('?' . $SESSION->remove_history_entry() . '&restore=1&resourceid=' . $_GET['resourceid']);
    } else {
        $SESSION->redirect_to_history_entry();
    }
}

if (isset($_GET['resourceid'])) {
    $attachmentresourceid = $_GET['resourceid'];
}
if (!preg_match('/^[0-9]+$/', $attachmentresourceid)) {
    die;
}

if (isset($_POST['upload'])) {
    $uploaded_attachmenttype = $_POST['upload']['attachmenttype'] ?? null;
    if (!is_string($uploaded_attachmenttype)
        || !isset(FILE_CONTAINER_TYPE_PRIVILEGES[$uploaded_attachmenttype])
        || !ConfigHelper::checkPrivilege(FILE_CONTAINER_TYPE_PRIVILEGES[$uploaded_attachmenttype])) {
        access_denied();
    }
    $files = 'files-' . $uploaded_attachmenttype;
    $result = handle_file_uploads($files, $error);
    extract($result);
    $SMARTY->assign('fileupload', $fileupload);

    if ($uploaded_attachmenttype == 'messageid' && !checkMessageAttachmentAccess($attachmentresourceid)) {
        access_denied();
    }

    $upload = $_POST['upload'];

    header('Content-Type: application/json');

    if (!$error) {
        $files = $result[$files];
        if (!empty($files)) {
            foreach ($files as &$file) {
                $file['name'] = $tmppath . DIRECTORY_SEPARATOR . $file['name'];
            }
            unset($file);
            $LMS->AddFileContainer(array(
                'description' => $upload['description'],
                'files' => $files,
                'type' => $uploaded_attachmenttype,
                'resourceid' => $attachmentresourceid,
            ));
        }

        // deletes uploaded files
        if (!empty($files)) {
            rrmdir($tmppath);
        }

        if (!empty($upload['restore'])) {
            die(json_encode(array('url' => '?' . $SESSION->remove_history_entry() . '&restore=1&resourceid=' . $attachmentresourceid)));
        } else {
            die(json_encode(array('url' => '?' . $SESSION->remove_history_entry())));
        }
    }

    die('{}');
}

$SESSION->add_history_entry();
