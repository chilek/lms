<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class LMSPdfUniteBackend
{
    public const MAX_PDF_INPUT_FILES = 100;

    private $input_files;
    private $output_file;

    public function __construct()
    {
        $this->input_files = array();
        $this->output_file = null;
    }

    public function __destruct()
    {
        foreach ($this->input_files as $input_file) {
            @unlink($input_file);
        }
        $this->removeOutputfile();
    }

    public function AppendPage($contents = null)
    {
        if (isset($contents)) {
            $tmpfname = tempnam(sys_get_temp_dir(), 'LMS-PDF-UNITE-');
            if ($tmpfname === false) {
                throw new \RuntimeException('Unable to create temporary PDF file!');
            }
            if (file_put_contents($tmpfname, $contents) !== strlen($contents)) {
                @unlink($tmpfname);
                throw new \RuntimeException('Unable to write temporary PDF file!');
            }
            $this->input_files[] = $tmpfname;
        }
    }

    private function prepareOutputFile()
    {
        if (!empty($this->input_files) && empty($this->output_file)) {
            $this->output_file = null;
            $new_output_file = null;

            $input_file_chunks = array_chunk($this->input_files, self::MAX_PDF_INPUT_FILES);
            foreach ($input_file_chunks as $input_file_chunk) {
                $cmd = 'pdfunite';
                if (isset($this->output_file)) {
                    $cmd .= ' ' . escapeshellarg($this->output_file);
                }
                foreach ($input_file_chunk as $input_file) {
                    $cmd .= ' ' . escapeshellarg($input_file);
                }
                $new_output_file = tempnam(sys_get_temp_dir(), 'LMS-PDF-UNITE-');
                if ($new_output_file === false) {
                    $this->removeOutputfile();
                    break;
                }
                $cmd .= ' ' . escapeshellarg($new_output_file);
                $result = 0;
                system($cmd, $result);
                if (isset($this->output_file)) {
                    @unlink($this->output_file);
                }
                $this->output_file = $new_output_file;
                if (!empty($result)) {
                    $this->removeOutputfile();
                    break;
                }
            }

            foreach ($this->input_files as $input_file) {
                @unlink($input_file);
            }

            $this->input_files = array();
        }
    }

    private function removeOutputfile()
    {
        if (isset($this->output_file)) {
            @unlink($this->output_file);
            $this->output_file = null;
        }
    }

    public function WriteToBrowser($filename = null)
    {
        ob_clean();
        header('Pragma: public');
        header('Cache-control: private, must-revalidate');
        header('Content-Type: application/pdf');

        if (!is_null($filename)) {
            header('Content-Disposition: inline; filename=' . $filename);
        }

        $this->prepareOutputFile();

        if (!empty($this->output_file)) {
            echo file_get_contents($this->output_file);
            $this->removeOutputfile();
        }
    }

    public function WriteToString()
    {
        $this->prepareOutputFile();

        if (!empty($this->output_file)) {
            echo file_get_contents($this->output_file);

            $this->removeOutputfile();
        }
    }

    public function WriteToFile($filename)
    {
        $this->prepareOutputFile();

        if (!empty($this->output_file)) {
            file_put_contents($filename, file_get_contents($this->output_file));

            $this->removeOutputfile();
        }
    }
}
