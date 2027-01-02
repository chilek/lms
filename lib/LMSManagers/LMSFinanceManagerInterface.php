<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

/**
 * LMSFinanceManagerInterface
 *
 */
interface LMSFinanceManagerInterface
{
    public function GetPromotionNameBySchemaID($id);

    public function GetPromotionNameByID($id);

    public function GetCustomerTariffsValue($id);

    public function GetCustomerAssignments($id, $show_expired = false, $show_approved = true);

    public function GetCustomerServiceSummary($id);

    public function DeleteAssignment($id);

    public function AddAssignment($data);

    public function addAssignmentsForSchema($data);

    public function ValidateAssignment($data);

    public function CheckSchemaModifiedValues(&$data);

    public function UpdateExistingAssignments($data);

    public function SuspendAssignment($id, $suspend = true);

    public function toggleAssignmentSuspension($id);

    public function GetTradeDocumentArchiveStats($ids);

    public function DeleteArchiveTradeDocument($id);

    public function ArchiveTradeDocument($doc);

    public function GetTradeDocument($doc);

    public function GetInvoiceList(array $params);

    public function AddInvoice($invoice);

    public function setInvoiceExtID(array $invoice);

    public function InvoiceDelete($invoiceid);

    public function InvoiceContentDelete($invoiceid, $itemid = 0);

    public function GetInvoiceContent($invoiceid, $detail_level = LMSFinanceManager::INVOICE_CONTENT_DETAIL_ALL);

    public function GetNoteList(array $params);

    public function GetNoteContent($id);

    public function TariffAdd($tariff);

    public function TariffUpdate($tariff);

    public function TariffDelete($id);

    public function GetTariff($id, $network = null);

    public function GetTariffs($forced_id = null);

    public function TariffSet($id);

    public function TariffExists($id);

    public function ReceiptDelete($docid);

    public function ReceiptContentDelete($docid, $itemid = 0);

    public function DebitNoteDelete($noteid);

    public function DebitNoteContentDelete($docid, $itemid = 0);

    public function GetBalanceList(array $params);

    public function DeferCustomerBalanceUpdates(): bool;

    public function RefreshDeferredCustomerBalances(): bool;

    public function AddBalance($addbalance);

    public function DelBalance($id);

    public function PreserveProforma($docid);

    public function GetPaymentList();

    public function GetPayment($id);

    public function GetPaymentName($id);

    public function GetPaymentIDByName($name);

    public function PaymentExists($id);

    public function PaymentAdd($paymentdata);

    public function PaymentDelete($id);

    public function PaymentUpdate($paymentdata);

    public function GetHostingLimits($customerid);

    public function GetTaxes($from = null, $to = null, $default = null);

    public function CalcAt($period, $date);

    public function PublishDocuments($ids);

    public function isDocumentPublished($id);

    public function isDocumentReferenced($id);

    public function MarkDocumentsAsSent($id);

    public function GetReceiptList(array $params);

    public function AddReceipt(array $receipt, $withTransaction = true);

    public function GetCashRegistries($cid = null);

    public function GetOpenedLiabilities($customerid);

    public function GetPromotions();

    public function AggregateDocuments($list);

    public function GetDocumentsForBalanceRecords($ids, $doctypes);

    public function GetDocumentLastReference($docid);

    public function CheckNodeTariffRestrictions($aid, $nodes, $datefrom, $dateto);

    public function getCurrencyValue($currency, $date = null);

    public function CopyCashRegistryPermissions($src_userid, $dst_userid);

    public function CopyPromotionTariffPermissions($src_userid, $dst_userid);

    public function transformProformaInvoice($docid);

    public function isInvoiceEditable($id);

    public function isTariffEditable($id);

    public function getPromotionSchema($id);

    public function changePromotionSchemaTariffPermissions($schemaid, array $params);

    public function getPromotion($id);

    public function getCashSources();

    public function calculateDebtForDocuments(array $params);

    public function getDefaultPayType($cid);
}
