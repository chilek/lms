<?php

/*
 *  LMS version 1.11-git
 *
 *  Copyright (C) 2001-2020 LMS Developers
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

class LMSFileManager extends LMSManager implements LMSFileManagerInterface
{
    public function checkFileContainerPermission($containerType, $containerId, $fileId = null)
    {
        if (!isset(FILE_CONTAINER_TYPE_PRIVILEGES[$containerType])) {
            return false;
        }

        $containerId = intval($containerId);
        if ($containerId <= 0) {
            return false;
        }

        if ($fileId === null) {
            $result = $this->db->GetOne(
                'SELECT
                    c.id
                FROM filecontainers c
                WHERE
                    c.id = ?
                    AND c.' . $containerType . ' IS NOT NULL',
                [
                    $containerId,
                ]
            );
        } else {
            $fileId = intval($fileId);
            if ($fileId <= 0) {
                return false;
            }

            $result = $this->db->GetOne(
                'SELECT
                    f.id
                FROM filecontainers c
                JOIN files f ON f.containerid = c.id
                WHERE
                    c.id = ?
                    AND c.' . $containerType . ' IS NOT NULL
                    AND f.id = ?',
                [
                    $containerId,
                    $fileId,
                ]
            );
        }

        return !empty($result);
    }

    public function GetFileContainers($type, $id)
    {
        if (!preg_match('/^[a-z0-9_]+$/', $type)) {
            return null;
        }

        if (is_array($id)) {
            $id = Utils::filterIntegers($id);
            if (empty($id)) {
                return null;
            }

            $containerFiles = $this->db->GetAll(
                'SELECT
                    c.*,
                    u.name AS creatorname,
                    f.*,
                    f.id AS fileid
                FROM filecontainers c
                JOIN files f ON f.containerid = c.id
                LEFT JOIN vusers u ON u.id = c.creatorid
                WHERE c.' . $type . ' IN ?',
                [
                    $id,
                ]
            );

            if (empty($containerFiles)) {
                return null;
            }

            $result = [];

            foreach ($containerFiles as $containerFile) {
                if (!isset($result[$containerFile[$type]])) {
                    $result[$containerFile[$type]] = [];
                }

                if (!isset($result[$containerFile[$type]][$containerFile['containerid']])) {
                    $result[$containerFile[$type]][$containerFile['containerid']] = [
                        'creationdate' => $containerFile['creationdate'],
                        'creatorid' => $containerFile['creatorid'],
                        'netdevid' => $containerFile['netdevid'],
                        'netnodeid' => $containerFile['netnodeid'],
                        'messageid' => $containerFile['messageid'],
                        'netdevmodelid' => $containerFile['netdevmodelid'],
                        'description' => wordwrap($containerFile['description'], 120, '<br>', true),
                        'files' => [],
                        'images' => [],
                    ];
                }

                $filepath = DOC_DIR . DIRECTORY_SEPARATOR
                    . substr($containerFile['md5sum'], 0, 2)
                    . DIRECTORY_SEPARATOR . $containerFile['md5sum'];

                $result[$containerFile[$type]][$containerFile['containerid']]['files'][] = [
                    'id' => $containerFile['fileid'],
                    'containerid' => $containerFile['containerid'],
                    'filename' => $containerFile['filename'],
                    'contenttype' => $containerFile['contenttype'],
                    'md5sum' => $containerFile['md5sum'],
                    'size' => filesize($filepath),
                ];

                if (strpos($containerFile['contenttype'], 'image') === 0) {
                    $url = '?m=attachments&type=' . $type . '&attachmentaction=viewfile&id='
                        . $containerFile['containerid'] . '&fileid=' . $containerFile['fileid'] . '&api=1';
                    $result[$containerFile[$type]][$containerFile['containerid']]['images'][] = [
                        'image' => $url,
                        'thumb' => $url . '&thumbnail=200',
                        'title' => $containerFile['filename'],
                    ];
                }
            }

            return $result;
        } else {
            if (!preg_match('/^[0-9]+$/', $id)) {
                return null;
            }

            $result = $this->db->GetAll(
                'SELECT
                    c.*,
                    u.name AS creatorname
                FROM filecontainers c
                LEFT JOIN vusers u ON u.id = c.creatorid
                WHERE c.' . $type . ' = ?',
                array($id)
            );
            if (empty($result)) {
                return null;
            }

            foreach ($result as &$container) {
                $container['description'] = wordwrap($container['description'], 120, '<br>', true);
                $container['files'] = $this->db->GetAll(
                    'SELECT *
                    FROM files
                    WHERE containerid = ?',
                    array($container['id'])
                );

                $container['images'] = array();
                foreach ($container['files'] as &$file) {
                    $filepath = DOC_DIR . DIRECTORY_SEPARATOR
                        . substr($file['md5sum'], 0, 2)
                        . DIRECTORY_SEPARATOR . $file['md5sum'];
                    $file['size'] = filesize($filepath);

                    if (strpos($file['contenttype'], 'image') === 0) {
                        $url = '?m=attachments&type=' . $type . '&attachmentaction=viewfile&id='
                            . $container['id'] . '&fileid=' . $file['id'] . '&api=1';
                        $container['images'][] = array(
                            'image' => $url,
                            'thumb' => $url . '&thumbnail=200',
                            'title' => $file['filename'],
                        );
                    }
                }
                unset($file);
            }
            unset($container);

            return $result;
        }
    }

    public function GetFile($id)
    {
        if (!preg_match('/^[0-9]+$/', $id)) {
            return null;
        }

        $file = $this->db->GetRow('SELECT * FROM files WHERE id = ?', array($id));
        if (empty($file)) {
            return null;
        }

        $file['filepath'] = DOC_DIR . DIRECTORY_SEPARATOR . substr($file['md5sum'], 0, 2) . DIRECTORY_SEPARATOR . $file['md5sum'];

        return $file;
    }

    public function GetZippedFileContainer($id)
    {
        if (!preg_match('/^[0-9]+$/', $id)) {
            return null;
        }

        $container = $this->db->GetRow('SELECT *
			FROM filecontainers
			WHERE id = ?', array($id));
        if (empty($container)) {
            return null;
        }

        $files = $this->db->GetAll('SELECT *
			FROM files
			WHERE containerid = ?', array($id));
        if (empty($files)) {
            return null;
        }

        $zipname = mb_substr($container['description'], 0, 20);
        $zipname = preg_replace('/[^a-zA-Z0-9\._]/', '_', $zipname) . '.zip';

        if (!extension_loaded('zip')) {
            die('<B>Zip extension not loaded! In order to use this extension you must compile PHP with zip support by using the --enable-zip configure option. </B>');
        }

        $filename = tempnam(sys_get_temp_dir(), 'LMS_ZIPPED_CONTAINER_') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($filename, ZIPARCHIVE::CREATE)) {
            foreach ($files as $file) {
                $filepath = DOC_DIR . DIRECTORY_SEPARATOR . substr($file['md5sum'], 0, 2) . DIRECTORY_SEPARATOR . $file['md5sum'];
                $zip->addFile($filepath, $file['filename']);
            }
            $zip->close();
        }

        // send zip archive package to web browser
        header('Content-type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zipname . '"');
        header('Pragma: public');
        readfile($filename);

        // remove already unneeded zip archive package file
        unlink($filename);
    }

    /**
     * @param array $params
     *      description - string - container description
     *      files - array() of file description structures
     *          if 'data' component of file structure is defined then we treat it as file contents
     *      type - string - type of assigned resource (customerid, netdevid, netnodeid, etc.)
     */
    public function AddFileContainer(array $params)
    {
        if (!isset($params['type'], $params['resourceid'], FILE_CONTAINER_TYPE_PRIVILEGES[$params['type']])
            || !preg_match('/^[0-9]+$/', $params['resourceid'])) {
            return null;
        }

        $this->db->Execute(
            'INSERT INTO filecontainers (' . $params['type'] . ', creationdate, creatorid,
			description) VALUES (?, ?NOW?, ?, ?)',
            array($params['resourceid'], Auth::GetCurrentUser(), $params['description'])
        );
        $containerid = $this->db->GetLastInsertID('filecontainers');
        if (empty($containerid)) {
            return null;
        }

        $document_manager = new LMSDocumentManager($this->db, $this->auth, $this->cache, $this->syslog);

        foreach ($params['files'] as $file) {
            if (isset($file['data'])) {
                $md5sum = md5($file['data']);
            } else {
                $md5sum = md5_file($file['name']);
            }
            $filename = basename($file['name']);

            $path = DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2);
            $name = $path . DIRECTORY_SEPARATOR . $md5sum;

            if ($document_manager->DocumentAttachmentExists($md5sum)
                || $this->FileExists($md5sum)) {
                if (isset($file['data'])) {
                    $filesize = strlen($file['data']);
                    $sha256sum = hash('sha256', $file['data']);
                } else {
                    $filesize = filesize($file['name']);
                    $sha256sum = hash_file('sha256', $file['name']);
                }
                if (filesize($name) != $filesize
                    || hash_file('sha256', $name) != $sha256sum) {
                    $this->db->Execute('DELETE FROM filecontainers WHERE id = ?', array($containerid));
                    die(trans('Specified file exists in database!'));
                    break;
                }
            }

            $this->db->Execute('INSERT INTO files (containerid, filename, contenttype, md5sum)
				VALUES(?, ?, ?, ?)', array($containerid, $filename, $file['type'], $md5sum));

            @mkdir($path, 0700);
            if (!file_exists($name)) {
                if (isset($file['data'])) {
                    if (file_put_contents($name, $file['data']) === false) {
                        $this->db->Execute('DELETE FROM filecontainers WHERE id = ?', array($containerid));
                        die(trans('Can\'t save file in "$a" directory!', $path));
                    }
                } elseif (!@rename($file['name'], $name)) {
                    $this->db->Execute('DELETE FROM filecontainers WHERE id = ?', array($containerid));
                    die(trans('Can\'t save file in "$a" directory!', $path));
                }
            }
        }
    }

    /**
     * @param array $params
     *      id - integer - container id
     *      description - string - container description
     */
    public function UpdateFileContainer(array $params)
    {
        if (!isset($params['id']) || !preg_match('/^[0-9]+$/', $params['id'])) {
            return null;
        }

        return $this->db->Execute(
            'UPDATE filecontainers SET description = ? WHERE id = ?',
            array($params['description'], $params['id'])
        );
    }

    protected function DeleteFileByMD5SUM($md5sum)
    {
        $document_manager = new LMSDocumentManager($this->db, $this->auth, $this->cache, $this->syslog);
        if ((string) $document_manager->DocumentAttachmentExists($md5sum) === '0'
            && (string) $this->FileExists($md5sum) === '0') {
            @unlink(DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2)
                . DIRECTORY_SEPARATOR . $md5sum);
        }
    }

    public function DeleteFileFromContainer($containerId, $fileId)
    {
        if ($this->db->BeginTrans() === false) {
            return false;
        }

        $params = [$containerId, $fileId];
        $md5sum = $this->db->GetOne(
            'SELECT f.md5sum
            FROM filecontainers c
            JOIN files f ON f.containerid = c.id
            WHERE c.id = ?
                AND f.id = ?
            FOR UPDATE',
            $params
        );

        if (!$md5sum) {
            $this->db->RollbackTrans();
            return false;
        }

        $deletedFiles = $this->db->Execute(
            'DELETE FROM files WHERE containerid = ? AND id = ?',
            $params
        );
        if ($deletedFiles !== 1) {
            $this->db->RollbackTrans();
            return false;
        }

        $deletedContainers = $this->db->Execute(
            'DELETE FROM filecontainers
            WHERE id = ?
                AND NOT EXISTS (SELECT 1 FROM files WHERE containerid = filecontainers.id)',
            [$containerId]
        );
        if ($deletedContainers === false) {
            $this->db->RollbackTrans();
            return false;
        }

        if ($this->db->CommitTrans() === false) {
            return false;
        }

        $this->DeleteFileByMD5SUM($md5sum);

        return true;
    }

    public function DeleteFileContainer($id)
    {
        return $this->DeleteFileContainers('id', $id);
    }

    public function DeleteFileContainers($type, $resourceid)
    {
        if (!preg_match('/^[a-z0-9_]+$/', $type)
            || !preg_match('/^[0-9]+$/', $resourceid)) {
            return null;
        }

        $md5sums = $this->db->GetCol('SELECT DISTINCT md5sum
			FROM files f
			JOIN filecontainers c ON c.id = f.containerid
			WHERE c.' . $type . ' = ?', array($resourceid));
        $deleted = $this->db->Execute('DELETE FROM filecontainers
			WHERE ' . $type . ' = ?', array($resourceid));
        if ($deleted && !empty($md5sums)) {
            foreach ($md5sums as $md5sum) {
                $this->DeleteFileByMD5SUM($md5sum);
            }
        }

        return $deleted;
    }

    public function FileExists($md5sum)
    {
        return $this->db->GetOne('SELECT COUNT(containerid) FROM files WHERE md5sum = ?', array($md5sum));
    }
}
