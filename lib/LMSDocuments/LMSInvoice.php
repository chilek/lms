<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

abstract class LMSInvoice extends LMSDocument
{
    abstract public function invoice_body_standard();

    abstract public function invoice_body_ft0100();

    public function Draw($data)
    {
        parent::Draw($data);
        $template = ConfigHelper::getConfig('invoices.template_file');
        if (isset($this->data['invoice'])) {
            $template = ConfigHelper::getConfig('invoices.cnote_template_file', $template);
        }
        switch ($template) {
            case "standard":
                $this->invoice_body_standard();
                break;
            case "FT-0100":
                $this->invoice_body_ft0100();
                break;
        }
    }
}
