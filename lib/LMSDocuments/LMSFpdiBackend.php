<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

use setasign\Fpdi\Tcpdf\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

class LMSFpdiBackend extends Fpdi
{
    public function __construct($pagesize = 'A4', $orientation = 'portrait', $title = 'LMSFpdiBackend')
    {
        global $layout;

        parent::__construct($orientation, PDF_UNIT, $pagesize, true, 'UTF-8', false, false);

        //$this->SetProducer('LMS Developers');
        $this->SetSubject($title);
        $this->SetCreator('LMS ' . $layout['lmsv']);
        $this->SetDisplayMode('fullwidth', 'SinglePage', 'UseNone');

        $this->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
        $this->SetAutoPageBreak(true, PDF_MARGIN_BOTTOM);
        $this->SetHeaderMargin(PDF_MARGIN_HEADER);
        $this->SetFooterMargin(PDF_MARGIN_FOOTER);

        //$this->setImageScale(PDF_IMAGE_SCALE_RATIO);
        //$this->setLanguageArray($l);

        //$this->AppendPage();

        $this->setPrintHeader(false);
        $this->setPrintFooter(false);
    }

    public function AppendPage($contents = null)
    {
        if (isset($contents)) {
            $pageCount = $this->setSourceFile(StreamReader::createByString($contents));
            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                // import a page
                $templateId = $this->importPage($pageNo);
                // get the size of the imported page
                $size = $this->getTemplateSize($templateId);

                // create a page (landscape or portrait depending on the imported page size)
                if ($size['width'] > $size['height']) {
                    $this->AddPage('L', array($size['width'], $size['height']));
                } else {
                    $this->AddPage('P', array($size['width'], $size['height']));
                }
                //$this->AddPage($size['orientation'], $size);

                // use the imported page
                $this->useTemplate($templateId);
            }
        } else {
            $this->AddPage();
        }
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
        return $this->Output($filename, 'F');
    }
}
