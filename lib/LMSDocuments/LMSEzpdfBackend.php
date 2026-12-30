<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class LMSEzpdfBackend extends Cezpdf
{
    private $margin;

    private $margin_top;
    private $margin_bottom;
    private $margin_left;
    private $margin_right;

    public function __construct($pagesize, $orientation, $title)
    {
        global $layout;

        // brzydkie hacki dla ezpdf
        @setlocale(LC_NUMERIC, 'C');

        $diff = array(
            177=>'aogonek',
            161=>'Aogonek',
            230=>'cacute',
            198=>'Cacute',
            234=>'eogonek',
            202=>'Eogonek',
            241=>'nacute',
            209=>'Nacute',
            179=>'lslash',
            163=>'Lslash',
            182=>'sacute',
            166=>'Sacute',
            188=>'zacute',
            172=>'Zacute',
            191=>'zdot',
            175=>'Zdot',
            185=>'scaron',
            169=>'Scaron',
            232=>'ccaron',
            200=>'Ccaron',
            236=>'edot',
            204=>'Edot',
            231=>'iogonek',
            199=>'Iogonek',
            249=>'uogonek',
            217=>'Uogonek',
            254=>'umacron',
            222=>'Umacron',
            190=>'zcaron',
            174=>'Zcaron'
        );

        parent::__construct($pagesize, $orientation); //landscape/portrait
        $this->isUnicode = true;

        $this->addInfo('Producer', 'LMS Developers');
        $this->addInfo('Title', $title);
        $this->addInfo('Creator', 'LMS' . (isset($layout['lmsv']) ? ' ' . $layout['lmsv'] : ''));
        $this->setPreferences('FitWindow', '1');
        [$margin_top, $margin_right, $margin_bottom, $margin_left] =
            explode(',', ConfigHelper::getConfig('invoices.ezpdf_margins', '40,30,40,30'));
        $this->margin_top = trim($margin_top);
        $this->margin_bottom = trim($margin_bottom);
        $this->margin_left = trim($margin_left);
        $this->margin_right = trim($margin_right);
        $this->ezSetMargins($this->margin_top, $this->margin_bottom, $this->margin_left, $this->margin_right);
        $this->setLineStyle(0.5);
        $this->setFontFamily('arial', array('b' => 'arialbd'));
        $this->selectFont(
            'arial',
            array('encoding' => 'WinAnsiEncoding', 'differences' => $diff),
            1,
            true
        );
    }

    public function AppendPage()
    {
        $this->ezNewPage();
    }

    public function WriteToBrowser($filename = null)
    {
        header('Pragma: private');
        header('Cache-control: private, must-revalidate');
        if (isset($filename)) {
            $options = array('Content-Disposition' => $filename);
        } else {
            $options = array();
        }
        $this->ezStream($options);
    }

    public function WriteToString()
    {
        return $this->ezOutput();
    }

    public function WriteToFile($filename)
    {
        $content = $this->ezOutput();
        $fh = fopen($filename, 'w');
        fwrite($fh, $content, strlen($content));
        fclose($fh);
    }

    public function text_autosize($x, $y, $size, $text, $width)
    {
        while ($this->getTextWidth($size, $text) > $width) {
            $size = $size - 1;
        }
        $this->addtext($x, $y, $size, $text);
    }

    public function text_align_right($x, $y, $size, $text)
    {
        $this->addText($x - $this->getTextWidth($size, $text), $y, $size, $text);
        return $this->getFontHeight($size);
    }

    public function text_align_left($x, $y, $size, $text)
    {
        $this->addText($x, $y, $size, $text);
        return $this->getFontHeight($size);
    }

    public function text_align_center($x, $y, $size, $text)
    {
        $this->addText($x - $this->getTextWidth($size, $text) / 2, $y, $size, $text);
        return $this->getFontHeight($size);
    }

    public function text_wrap($x, $y, $width, $size, $text, $justify)
    {
        while ($text!='') {
            $text = $this->addText($x, $y, $size, $text, $width, $justify);
            $y = $y - $this->getFontHeight($size);
        }
        return $y;
    }

    public function getWrapTextWidth($font_size, $txt)
    {
        $long = '';
        if ($words = explode(' ', $txt)) {
            foreach ($words as $word) {
                if (strlen($word) > strlen($long)) {
                    $long = $word;
                }
            }
        } else {
            $long = $txt;
        }

        return $this->getTextWidth($font_size, $long) + 2 * $this->margin + 1;
    }

    // page break checking
    public function check_page_length(&$y, $len = 0)
    {
        if ($y - $len < $this->margin_bottom) {
            $this->ezNewPage();
            $y = $this->ez['pageHeight'] - $this->margin_top;
        }
    }
}
