<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2020 LMS Developers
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

$allowed_mime_types = ConfigHelper::getConfig('phpui.allowed_document_scan_mime_types', 'application/pdf,image/jpeg,image/jpg,image/png');

check_file_uploads();

$scans = array();

if (isset($_POST['documentscans'])) {
    $files = array();

    $result = handle_file_uploads('attachments', $error);
    extract($result);
    $SMARTY->assign('fileupload', $fileupload);

    if (!empty($attachments)) {
        if (isset($_GET['action'])) {
            rrmdir($tmppath);
            switch ($_GET['action']) {
                case 'cancel':
                    $SESSION->redirect('?m=documentlist');
                    break;
                case 'clear':
                    $SESSION->redirect('?m=documentscanadd');
                    break;
            }
        }

        foreach ($attachments as $attachment) {
            if (strpos($attachment['type'], 'image') !== 0
                && strpos($attachment['type'], 'pdf') === false) {
                continue;
            }
            $attachment['tmpname'] = $tmppath . DIRECTORY_SEPARATOR . $attachment['name'];
            $attachment['filename'] = $attachment['name'];
            $attachment['md5sum'] = md5_file($attachment['tmpname']);
            $attachment['attachmenttype'] = 0;
            $files[$attachment['name']] = $attachment;
        }
    }

    if (empty($files)) {
        $error['files'] = trans('No image files!');
    }

    if (isset($_POST['documents'])) {
        foreach ($files as $filename => $file) {
            if (isset($_POST['documents'][$filename])) {
                $docid = $_POST['documents'][$filename];
                if ($LMS->isDocumentAccessible($docid)) {
                    $LMS->AddDocumentFileAttachments(array($file));
                    $LMS->AddDocumentAttachments($docid, array($file));
                }
            }
        }
        rrmdir($tmppath);
        $SESSION->redirect('?m=documentscanadd');
    } elseif (!empty($files)) {
        if (!class_exists('Imagick')) {
            die(trans('No PHP Imagick extension installed!'));
        }

        $zbarDecoder = new \RobbieP\ZbarQrdecoder\ZbarDecoder();
        $image = new \Imagick();

        foreach ($files as &$file) {
            $file['duplicates'] = $LMS->getDocumentsByChecksum($file['md5sum']);
            $imageFormat = strpos($file['type'], 'pdf') === false ? Utils::getRasterImageFormat($file['tmpname']) : 'pdf';

            if (empty($file['duplicates']) && $imageFormat) {
                $image->setResolution(300, 300);
                $image->readImage($imageFormat . ':' . $file['tmpname'] . '[0]');
                $image->writeImage($file['tmpname'] . '.png');

                try {
                    $result = $zbarDecoder->make($file['tmpname'] . '.png');
                } catch (Exception $e) {
                    die($e->getMessage());
                }

                @unlink($file['tmpname'] . '.png');

                if ($result->code == 200) {
                    $file['fullnumber'] = $result->text;
                    $file['documents'] = $LMS->getDocumentsByFullNumber($result->text);
                }

                $image->clear();
            }
        }
        unset($file);

        $SMARTY->assign('files', $files);
    }
}

$layout['pagetitle'] = trans('Add Scans');

$SMARTY->assign('error', $error);
$SMARTY->assign('scans', $scans);
$SMARTY->assign('allowed_mime_types', $allowed_mime_types);
$SMARTY->display('document/documentscanadd.html');
