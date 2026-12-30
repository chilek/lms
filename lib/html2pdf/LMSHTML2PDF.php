<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class LMSHTML2PDF extends \Spipu\Html2Pdf\Html2Pdf
{
    // default font
    public const TCPDF_FONT = 'liberationsans';

    /**
     * class constructor
     *
     * @access public
     * @param  string      $orientation page orientation, same as TCPDF
     * @param  mixed       $format      The format used for pages, same as TCPDF
     * @param  $tring      $langue      Lang : fr, en, it...
     * @param  boolean     $unicode     TRUE means that the input text is unicode (default = true)
     * @param  String      $encoding    charset encoding; default is UTF-8
     * @param  array       $marges      Default margins (left, top, right, bottom)
     * @return LMSHTML2PDF $this
     */
    public function __construct(
        $orientation = 'P',
        $format = 'A4',
        $langue = 'fr',
        $unicode = true,
        $encoding = 'UTF-8',
        $margins = array(5, 5, 5, 8),
        $pdfa = false
    ) {
        parent::__construct(
            $orientation,
            $format,
            $langue,
            $unicode,
            $encoding,
            $margins,
            $pdfa
        );

        $this->pdf->AddFont(self::TCPDF_FONT, 'I', LIB_DIR . DIRECTORY_SEPARATOR . 'tcpdf' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'liberationsansi');
        $this->pdf->AddFont(self::TCPDF_FONT, 'B', LIB_DIR . DIRECTORY_SEPARATOR . 'tcpdf' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'liberationsansb');
        $this->pdf->AddFont(self::TCPDF_FONT, 'BI', LIB_DIR . DIRECTORY_SEPARATOR . 'tcpdf' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'liberationsansbi');
        $this->pdf->AddFont(self::TCPDF_FONT, '', LIB_DIR . DIRECTORY_SEPARATOR . 'tcpdf' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'liberationsans');

        // init the CSS parsing object
        $cssConverter = new \Spipu\Html2Pdf\CssConverter();
        $textParser = new \Spipu\Html2Pdf\Parsing\TextParser($encoding);
        $tagParser = new \Spipu\Html2Pdf\Parsing\TagParser($textParser);
        $security = new \Spipu\Html2Pdf\Security\Security();
        $this->parsingCss = new LMSHTML2PDF_parsingCss($this->pdf, $tagParser, $cssConverter, $security);
        $this->parsingCss->fontSet();

        return $this;
    }
}
