<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

use \Lms\KSeF\KSeF;

class LMSHtmlInvoice extends LMSHtmlDocument
{
    public function __construct($smarty)
    {
        parent::__construct($smarty, 'invoices', 'invoice' . DIRECTORY_SEPARATOR . 'invoiceheader.html');
    }

    public function Draw($data)
    {
        parent::Draw($data);

        $this->smarty->clearAssign('ksefurl');
        $this->smarty->clearAssign('ksefcertificateurl');
        $this->smarty->clearAssign('ksefnumber');

        $ksef_offline_support = ConfigHelper::checkConfig('ksef.offline_support');

        if (!empty($this->data['ksefenvironment'])
            && ($ksef_offline_support || !empty($this->data['ksefnumber']) && !empty($this->data['ksefstatus']))) {
            $this->smarty->assign(
                'ksefurl',
                KSeF::getQrCodeUrl([
                    'environment' => $this->data['ksefenvironment'],
                    'ten' => $this->data['division_ten'],
                    'date' => $this->data['cdate'],
                    'hash' => $this->data['ksefhash'],
                ])
            );

            if (empty($this->data['ksefnumber']) || empty($this->data['ksefstatus'])) {
                $this->smarty->assign(
                    'ksefcertificateurl',
                    KSeF::getCertificateQrCodeUrl([
                        'environment' => $this->data['ksefenvironment'],
                        'ten' => $this->data['division_ten'],
                        'divisionid' => $this->data['divisionid'],
                        'hash' => $this->data['ksefhash'],
                    ])
                );
            }

            $this->smarty->assign('ksefnumber', empty($this->data['ksefnumber']) || empty($this->data['ksefstatus']) ? 'OFFLINE' : $this->data['ksefnumber']);
        }

        $template_file = ConfigHelper::getConfig('invoices.template_file');
        if (isset($this->data['invoice'])) {
            $template_file = ConfigHelper::getConfig('invoices.cnote_template_file', $template_file);
        }
        if (!$this->smarty->templateExists('file:' . $template_file)) {
            $template_file = 'invoice' . DIRECTORY_SEPARATOR . $template_file;
        }

        $this->smarty->assign('type', $this->data['type']);
        $this->smarty->assign('duplicate', $this->data['type'] == DOC_ENTITY_DUPLICATE);
        $this->smarty->assign('invoice', $this->data);

        $this->contents .= $this->smarty->fetch('file:' . $template_file);
    }
}
