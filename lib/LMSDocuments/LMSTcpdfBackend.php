<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/*  To improve performance of TCPDF
 *  install and configure a PHP opcode cacher like XCache
 *  http://xcache.lighttpd.net/
 *  This reduces execution time by ~30-50%
 */

require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'tcpdf' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR . 'pol.php');

class LMSTcpdfBackend extends LMSTCPDF
{
    public function __construct($pagesize, $orientation, $title)
    {
        global $layout;

        parent::__construct($orientation, PDF_UNIT, $pagesize, true, 'UTF-8', false, false);

        $this->SetProducer('LMS Developers');
        $this->SetSubject($title);
        $this->SetCreator('LMS' . (isset($layout['lmsv']) ? ' ' . $layout['lmsv'] : ''));
        $this->SetDisplayMode('fullwidth', 'SinglePage', 'UseNone');

        $this->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
        $this->SetAutoPageBreak(true, PDF_MARGIN_BOTTOM);
        $this->SetHeaderMargin(PDF_MARGIN_HEADER);
        $this->SetFooterMargin(PDF_MARGIN_FOOTER);

        $this->setImageScale(PDF_IMAGE_SCALE_RATIO);
        //$this->setLanguageArray($l);

        /* disable font subsetting to improve performance */
        $this->setFontSubsetting(true);

        $this->AppendPage();
    }

    public function AppendPage()
    {
        $this->AddPage();
    }

    public function WriteToBrowser($filename = null)
    {
        ob_clean();
        header('Pragma: private');
        header('Cache-control: private, must-revalidate');
        if (!is_null($filename)) {
            $this->Output($filename);
        } else {
            $this->Output();
        }
    }

    public function WriteToString()
    {
        return $this->Output('', 'S');
    }

    public function WriteToFile($filename)
    {
        $this->Output($filename, 'F');
    }
}
