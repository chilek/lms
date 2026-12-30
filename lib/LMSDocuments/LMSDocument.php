<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

use \Lms\KSeF\KSeF;

abstract class LMSDocument
{
    protected $data;
    protected $backend;

    public function __construct($backendclass, $title, $pagesize = 'A4', $orientation = 'portrait')
    {
        $this->data = null;
        $this->backend = new $backendclass($pagesize, $orientation, $title);
    }

    public function Draw($data)
    {
        if (isset($data['divisionid'])) {
            ConfigHelper::setFilter($data['divisionid']);
        }

        $this->data = $data;
    }

    protected function getKsefPaymentTitle($use_customer_balance = false)
    {
        if (!$use_customer_balance
            && in_array($this->data['doctype'], [DOC_INVOICE, DOC_CNOTE])
            && ($this->data['ksefenvironment'] ?? null) == KSeF::ENVIRONMENT_PROD
            && ($this->data['ksefstatus'] ?? null) == 200
            && !empty($this->data['ksefnumber'])) {
            return $this->data['ksefnumber'];
        }

        return null;
    }

    public function NewPage()
    {
        $this->backend->AppendPage();
    }

    public function WriteToBrowser($filename = null)
    {
        $this->backend->WriteToBrowser($filename);
    }

    public function WriteToString()
    {
        return $this->backend->WriteToString();
    }
}
