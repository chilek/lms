<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

class LMSHtmlDocument extends LMSDocument
{
    protected $smarty;
    protected $contents;
    protected $config_section;
    private $header_file;

    public function __construct($smarty, $config_section, $header_file)
    {
        $this->smarty = $smarty;
        $this->contents = '';
        $this->config_section = $config_section;
        $this->header_file = $header_file;
    }

    public function NewPage()
    {
    }

    private function PrepareFullContents()
    {
        $this->smarty->assign('css', file(SYS_DIR . DIRECTORY_SEPARATOR
            . 'img' . DIRECTORY_SEPARATOR . 'style_print.css'));
        $this->contents = $this->smarty->fetch($this->header_file) . $this->contents
            . $this->smarty->fetch('clearfooter.html');
    }

    public function WriteToBrowser($filename = null)
    {
        $this->PrepareFullContents();
        header('Content-Type: ' . ConfigHelper::getConfig($this->config_section . '.content_type'));
        if (!is_null($filename)) {
            header('Content-Disposition: inline; filename=' . $filename);
        }
        echo $this->contents;
    }

    public function WriteToString()
    {
        $this->PrepareFullContents();
        return $this->contents;
    }
}
