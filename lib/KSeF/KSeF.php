<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
 */

namespace Lms\KSeF;

use N1ebieski\KSEFClient\ValueObjects\Requests\KsefNumber;

class KSeF
{
    const CERTIFICATE_FORMAT_UNKNOWN = 0;
    const CERTIFICATE_FORMAT_PEM = 1;
    const CERTIFICATE_FORMAT_PKCS12 = 2;

    const CERTIFICATE_TYPE_ONLINE = 1;
    const CERTIFICATE_TYPE_OFFLINE = 2;

    const ENVIRONMENT_TEST = 1;
    const ENVIRONMENT_PROD = 2;
    const ENVIRONMENT_DEMO = 3;
    const STATUS_PENDING = 0;
    const STATUS_ACCEPTED = 200;
    const STATUS_DUPLICATE = 440;

    const IDENTIFIER_TEN = 1;
    const IDENTIFIER_VAT_UE = 2;
    const IDENTIFIER_OTHER = 3;
    const IDENTIFIER_NONE = 4;
    const IDENTIFIER_INTERNAL_ID = 5;

    const INVOICING_MODE_ONLINE = 1;
    const INVOICING_MODE_OFFLINE = 2;

    const DOC_ZAL = 100;
    const DOC_ROZ = 101;
    const DOC_UPR = 102;
    const DOC_KOR_ZAL = 103;
    const DOC_KOR_ROZ = 104;
    const DOC_VAT_PEF = 105;
    const DOC_VAT_PEF_SP = 106;
    const DOC_KOR_PEF = 107;
    const DOC_VAT_RR = 108;
    const DOC_KOR_VAT_RR = 109;

    const PAYTYPE_OTHER = 0;
    const PAYTYPE_CASH = 1;
    const PAYTYPE_CARD = 2;
    const PAYTYPE_NOTE = 3;
    const PAYTYPE_CHECK = 4;
    const PAYTYPE_CREDIT = 5;
    const PAYTYPE_TRANSFER = 6;
    const PAYTYPE_MOBILE = 7;

    const KSEF_UPO_DIR = STORAGE_DIR . DIRECTORY_SEPARATOR . 'ksef' . DIRECTORY_SEPARATOR . 'upo';
    const KSEF_INVOICE_DIR = STORAGE_DIR . DIRECTORY_SEPARATOR . 'ksef' . DIRECTORY_SEPARATOR . 'invoice';

    private static $upoStorage = null;
    private static $invoiceStorage = null;

    private static $savedInvoices = [];

    private static $docTypes;

    private static $identifierTypes = [
        'Nip' => self::IDENTIFIER_TEN,
        'VatUe' => self::IDENTIFIER_VAT_UE,
        'Other' => self::IDENTIFIER_OTHER,
        'None' => self::IDENTIFIER_NONE,
        'InternalId' => self::IDENTIFIER_INTERNAL_ID,
    ];

    private static $invoicingModes = [
        'Online' => self::INVOICING_MODE_ONLINE,
        'Offline' => self::INVOICING_MODE_OFFLINE,
    ];

    private static $invoiceTypes = [
        'Vat' => DOC_INVOICE,
        'Zal' => self::DOC_ZAL,
        'Kor' => DOC_CNOTE,
        'Roz' => self::DOC_ROZ,
        'Upr' => self::DOC_UPR,
        'KorZal' => self::DOC_KOR_ZAL,
        'KorRoz' => self::DOC_KOR_ROZ,
        'VatPef' => self::DOC_VAT_PEF,
        'VatPefSp' => self::DOC_VAT_PEF_SP,
        'KorPef' => self::DOC_KOR_PEF,
        'VatRr' =>  self::DOC_VAT_RR,
        'KorVatRr' => self::DOC_KOR_VAT_RR,
    ];

    private static $deadlineUnits = [
        'dni' => 'days',
    ];

    private $db;
    private $lms;
    private $divisions = [];
    private $countries;
    private $defaultCurrency;
    private $taxes;

    private $payTypes;
    private static $ksefPayTypes;
    private static $ksefTaxProperties;
    private static $taxProperties;

    private $showOnlyAlternativeAccounts;
    private $showAllAccounts;
    private $showMemo;

    private $smartNumberFormatter;

    public static function formatStatusDetails($statusDetails)
    {
        if (!is_string($statusDetails) || $statusDetails === '') {
            return $statusDetails;
        }

        $decoded = json_decode($statusDetails, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $statusDetails;
        }

        if (is_array($decoded)) {
            return implode(', ', array_map([self::class, 'formatStatusDetailValue'], $decoded));
        }

        return is_scalar($decoded) ? strval($decoded) : $statusDetails;
    }

    private static function formatStatusDetailValue($value)
    {
        if (is_scalar($value) || $value === null) {
            return strval($value);
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);

        return $encoded === false ? '' : $encoded;
    }

    public function __construct($db, $lms)
    {
        $this->db = $db;
        $this->lms = $lms;
        $this->countries = $db->GetAllByKey('SELECT * FROM countries', 'id');
        $this->defaultCurrency = \Localisation::getCurrentCurrency();
        $this->taxes = $lms->GetTaxes();

        $this->payTypes = [
            PAYTYPE_CASH => 1,
            PAYTYPE_CARD => 2,
            PAYTYPE_BANK_LOAN => 5,
            PAYTYPE_TRANSFER => 6,
            PAYTYPE_BARTER => 'barter',
            PAYTYPE_CASH_ON_DELIVERY => 'za pobraniem',
            PAYTYPE_COMPENSATION => 'kompensacja',
            PAYTYPE_CONTRACT => 'umowa',
            PAYTYPE_INSTALMENTS => 'raty',
            PAYTYPE_PAID => 'zapłacono',
            PAYTYPE_TRANSFER_CASH => 'przelew/gotówka',
        ];

        $this->showOnlyAlternativeAccounts = \ConfigHelper::checkConfig('invoices.show_only_alternative_accounts');
        $this->showAllAccounts = \ConfigHelper::checkConfig('invoices.show_all_accounts');
        $this->showMemo = \ConfigHelper::checkConfig('invoices.show_memo', true);
    }

    public function updateConfig(): array
    {
        $divisionConfigs = $this->db->GetAllByKey(
            'SELECT
                d.id AS divisionid,
                kc.id AS configid,
                kc.delay,
                kc.retrydelay,
                kc.allconsumers,
                kc.boundarydate,
                kc.showbalancesummary,
                kc.xmladdallvalues
            FROM divisions d
            LEFT JOIN ksefconfig kc ON kc.divisionid = d.id
            ORDER BY d.id',
            'divisionid'
        );
        if (empty($divisionConfigs)) {
            $divisionConfigs = [];
        }

        $uiConfigVariables = $this->db->GetAll(
            'SELECT
                c.var,
                c.value,
                COALESCE(c.divisionid, 0) AS divisionid
            FROM uiconfig c
            WHERE section = ?
                AND var in ?
                AND disabled = ?
            ORDER BY COALESCE(c.divisionid, 0)',
            [
                'ksef',
                [
                    'delay',
                    'retry_delay',
                    'all_consumers',
                    'boundary_date',
                    'show_balance_summary',
                    'xml_add_all_values',
                ],
                0,
            ]
        );
        if (empty($uiConfigVariables)) {
            $uiConfigVariables = [];
        }

        $existingDivisionConfigs = [];

        foreach ($uiConfigVariables as $uiConfigVariable) {
            $divisionId = $uiConfigVariable['divisionid'];
            $var = $uiConfigVariable['var'];
            $value = $uiConfigVariable['value'];

            if (!isset($existingDivisionConfigs[$divisionId])) {
                $existingDivisionConfigs[$divisionId] = [];
            }

            switch ($var) {
                case 'delay':
                case 'retry_delay':
                    $value = intval($value);
                    break;
                case 'all_consumers':
                    $value = \ConfigHelper::checkValue($value) ? 1 : 0;
                    $var = 'allconsumers';
                    break;
                case 'show_balance_summary':
                    $value = \ConfigHelper::checkValue($value) ? 1 : 0;
                    $var = 'showbalancesummary';
                    break;
                case 'xml_add_all_values':
                    $value = \ConfigHelper::checkValue($value) ? 1 : 0;
                    $var = 'xmladdallvalues';
                    break;
                case 'boundary_date':
                    $value = strtotime($value);
                    if ($value === false) {
                        $value = strtotime('2026/04/01');
                    }
                    $var = 'boundarydate';
                    break;
            }
            $existingDivisionConfigs[$divisionId][$var] = $value;
        }

        if (isset($existingDivisionConfigs[0])) {
            $existingDivisionConfigs[0]['delay'] = isset($existingDivisionConfigs[0]['delay']) ? $existingDivisionConfigs[0]['delay'] : 3600;
            $existingDivisionConfigs[0]['retrydelay'] = isset($existingDivisionConfigs[0]['retrydelay']) ? $existingDivisionConfigs[0]['retrydelay'] : 3600;
            $existingDivisionConfigs[0]['allconsumers'] = isset($existingDivisionConfigs[0]['allconsumers']) && $existingDivisionConfigs[0]['allconsumers'] ? 1 : 0;
            $existingDivisionConfigs[0]['boundarydate'] = isset($existingDivisionConfigs[0]['boundarydate']) ? $existingDivisionConfigs[0]['boundarydate'] : strtotime('2026/04/01');
            if ($existingDivisionConfigs[0]['boundarydate'] === false) {
                $existingDivisionConfigs[0]['boundarydate'] = strtotime('2026/04/01');
            }
            $existingDivisionConfigs[0]['showbalancesummary'] = isset($existingDivisionConfigs[0]['showbalancesummary']) && $existingDivisionConfigs[0]['showbalancesummary'] ? 1 : 0;
            $existingDivisionConfigs[0]['xmladdallvalues'] = isset($existingDivisionConfigs[0]['xmladdallvalues']) && $existingDivisionConfigs[0]['xmladdallvalues'] ? 1 : 0;
        } else {
            $existingDivisionConfigs[0] = [
                'delay' => 3600,
                'retrydelay' => 3600,
                'allconsumers' => 0,
                'boundarydate' => strtotime('2026/04/01'),
                'showbalancesummary' => 0,
                'xmladdallvalues' => 0,
            ];
        }

        foreach ($divisionConfigs as $divisionId => $divisionConfig) {
            $delay = isset($existingDivisionConfigs[$divisionId]['delay'])
                ? $existingDivisionConfigs[$divisionId]['delay']
                : $existingDivisionConfigs[0]['delay'];
            $retryDelay = isset($existingDivisionConfigs[$divisionId]['retrydelay'])
                ? $existingDivisionConfigs[$divisionId]['retrydelay']
                : $existingDivisionConfigs[0]['retrydelay'];
            $allConsumers = isset($existingDivisionConfigs[$divisionId]['allconsumers'])
                ? $existingDivisionConfigs[$divisionId]['allconsumers']
                : $existingDivisionConfigs[0]['allconsumers'];
            $boundaryDate = isset($existingDivisionConfigs[$divisionId]['boundarydate'])
                ? $existingDivisionConfigs[$divisionId]['boundarydate']
                : $existingDivisionConfigs[0]['boundarydate'];
            $showBalanceSummary = isset($existingDivisionConfigs[$divisionId]['showbalancesummary'])
                ? $existingDivisionConfigs[$divisionId]['showbalancesummary']
                : $existingDivisionConfigs[0]['showbalancesummary'];
            $xmlAddAllValues = isset($existingDivisionConfigs[$divisionId]['xmladdallvalues'])
                ? $existingDivisionConfigs[$divisionId]['xmladdallvalues']
                : $existingDivisionConfigs[0]['xmladdallvalues'];

            if (empty($divisionConfig['configid'])) {
                $this->db->Execute(
                    'INSERT INTO ksefconfig
                    (divisionid, delay, retrydelay, allconsumers, boundarydate, showbalancesummary, xmladdallvalues)
                    VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [
                        $divisionId,
                        $delay,
                        $retryDelay,
                        $allConsumers,
                        $boundaryDate,
                        $showBalanceSummary,
                        $xmlAddAllValues,
                    ]
                );
                $divisionConfigs[$divisionId] = [
                    'delay' => $delay,
                    'retrydelay' => $retryDelay,
                    'allconsumers' => $allConsumers,
                    'boundarydate' => $boundaryDate,
                    'showbalancesummary' => $showBalanceSummary,
                    'xmladdallvalues' => $xmlAddAllValues,
                ];
            } else {
                $args = [];

                if ($divisionConfig['delay'] != $delay) {
                    $args['delay'] = $delay;
                }
                if ($divisionConfig['retrydelay'] != $retryDelay) {
                    $args['retrydelay'] = $retryDelay;
                }
                if ($divisionConfig['allconsumers'] != $allConsumers) {
                    $args['allconsumers'] = $allConsumers;
                }
                if ($divisionConfig['boundarydate'] != $boundaryDate) {
                    $args['boundarydate'] = $boundaryDate;
                }
                if ($divisionConfig['showbalancesummary'] != $showBalanceSummary) {
                    $args['showbalancesummary'] = $showBalanceSummary;
                }
                if ($divisionConfig['xmladdallvalues'] != $xmlAddAllValues) {
                    $args['xmladdallvalues'] = $xmlAddAllValues;
                }

                if (!empty($args)) {
                    $fields = array_keys($args);
                    $args['configid'] = $divisionConfig['configid'];

                    $this->db->Execute(
                        'UPDATE ksefconfig
                        SET ' . implode(' = ?, ', $fields) . ' = ?
                        WHERE id = ?',
                        $args
                    );

                    $divisionConfigs[$divisionId] = array_merge($divisionConfigs[$divisionId], $args);
                }
            }
        }

        return $divisionConfigs;
    }

    public static function base64Url(string $base64Data): string
    {
        return rtrim(strtr($base64Data, '+/', '-_'), '=');
    }

    public static function getQrCodeUrl(array $params): string
    {
        if (isset($params['environment'])) {
            switch ($params['environment']) {
                case self::ENVIRONMENT_PROD:
                    $url = 'https://qr.ksef.mf.gov.pl/invoice';
                    break;
                case self::ENVIRONMENT_DEMO:
                    $url = 'https://qr-demo.ksef.mf.gov.pl/invoice';
                    break;
                default:
                    $url = 'https://qr-test.ksef.mf.gov.pl/invoice';
                    break;
            }
        } else {
            $url = 'https://qr-test.ksef.mf.gov.pl/invoice';
        }

        $url .= '/' . preg_replace('/[^0-9]/', '', $params['ten'])
            . '/' . date('d-m-Y', $params['date'])
            . '/' . self::base64Url($params['hash']);

        return $url;
    }

    public static function formatInternalId($internalId)
    {
        $internalId = preg_replace('/[^0-9]/', '', $internalId);

        return substr($internalId, 0, 10) . '-' . substr($internalId, 10);
    }

    private function smartFormatNumber($number)
    {
        if (empty($this->smartNumberFormatter)) {
            $this->smartNumberFormatter = new \NumberFormatter('en_US', \NumberFormatter::DECIMAL);
            $this->smartNumberFormatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);
            $this->smartNumberFormatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 8);
            $this->smartNumberFormatter->setAttribute(\NumberFormatter::GROUPING_USED, false);
        }

        return $this->smartNumberFormatter->format($number ?? 0);
    }

    public function getInvoiceXml(array $invoice)
    {
        $numericLocale = setlocale(LC_NUMERIC, '0');
        setlocale(LC_NUMERIC, 'C');

        try {
            return $this->buildInvoiceXml($invoice);
        } finally {
            if ($numericLocale !== false) {
                setlocale(LC_NUMERIC, $numericLocale);
            }
        }
    }

    private function buildInvoiceXml(array $invoice)
    {
        if (!isset($invoice['type']) && isset($invoice['doctype'])) {
            $invoice['type'] = $invoice['doctype'];
        }

        if (!isset($this->divisions[$invoice['divisionid']])) {
            $this->divisions[$invoice['divisionid']] = $this->lms->GetDivision($invoice['divisionid']);
        }
        $division = $this->divisions[$invoice['divisionid']];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL
            . "<Faktura xmlns=\"http://crd.gov.pl/wzor/2025/06/25/13775/\" xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\">" . PHP_EOL
            . "\t<Naglowek>" . PHP_EOL
            . "\t\t<KodFormularza kodSystemowy=\"FA (3)\" wersjaSchemy=\"1-0E\">FA</KodFormularza>" . PHP_EOL
            . "\t\t<WariantFormularza>3</WariantFormularza>" . PHP_EOL
            . "\t\t<DataWytworzeniaFa>" . gmdate('Y-m-d\TH:i:s\Z') . "</DataWytworzeniaFa>" . PHP_EOL
            . "\t\t<SystemInfo>" . \LMS::SOFTWARE_NAME . ' ' . \LMS::SOFTWARE_VERSION . "</SystemInfo>" . PHP_EOL
            . "\t</Naglowek>" . PHP_EOL;

        $xml .= "\t<Podmiot1>" . PHP_EOL;
        $xml .= "\t\t<DaneIdentyfikacyjne>" . PHP_EOL;
        $xml .= "\t\t\t<NIP>" . preg_replace('/[^0-9]/', '', $invoice['division_ten']) . "</NIP>" . PHP_EOL;
        $xml .= "\t\t\t<Nazwa>" . htmlspecialchars($invoice['division_name']) . "</Nazwa>" . PHP_EOL;
        $xml .= "\t\t</DaneIdentyfikacyjne>" . PHP_EOL;
        $xml .= "\t\t<Adres>" . PHP_EOL;
        $xml .= "\t\t\t<KodKraju>PL</KodKraju>" . PHP_EOL;
        $xml .= "\t\t\t<AdresL1>" . htmlspecialchars($invoice['division_address']) . "</AdresL1>" . PHP_EOL;
        $xml .= "\t\t\t<AdresL2>" . htmlspecialchars((empty($invoice['division_zip']) ? '' : $invoice['division_zip'] . ' ') . $invoice['division_city']) . "</AdresL2>" . PHP_EOL;
        $xml .= "\t\t</Adres>" . PHP_EOL;

        if (!empty($division['email']) || !empty($division['phone'])) {
            $xml .= "\t\t<DaneKontaktowe>" . PHP_EOL;
            if (!empty($division['email'])) {
                $xml .= "\t\t\t<Email>" . $division['email'] . "</Email>" . PHP_EOL;
            }
            if (!empty($division['phone'])) {
                $xml .= "\t\t\t<Telefon>" . htmlspecialchars($division['phone']) . "</Telefon>" . PHP_EOL;
            }
            $xml .= "\t\t</DaneKontaktowe>" . PHP_EOL;
        }

        $xml .= "\t</Podmiot1>" . PHP_EOL;

        $ue = $foreign = false;
        $ten = preg_replace('/[\s\-]/', '', $invoice['ten']);
        if (!empty($ten)) {
            if (preg_match('/^(?<country>[A-Z]{2})(?<ten>[A-Z0-9]+)$/', $ten, $m)) {
                if (\Utils::isEuCountryCode($m['country'])) {
                    $ue = true;
                } elseif (strtoupper($m['country']) !== 'PL') {
                    $foreign = true;
                }
            }
/*
             elseif (!empty($invoice['countryid']) && !empty($invoice['division_countryid']) && $invoice['countryid'] != $invoice['division_countryid']) {
                //$foreign = true;
                return [
                    'error' => 'Invalid Tax Exempt No. format: \'' . $invoice['ten'] . '\'',
                ];
            }
*/
        }

        $xml .= "\t<Podmiot2>" . PHP_EOL;

        $xml .= "\t\t<DaneIdentyfikacyjne>" . PHP_EOL;
        if ($ue) {
            $xml .= "\t\t\t<KodUE>" . $m['country'] . "</KodUE>\n";
            $xml .= "\t\t\t<NrVatUE>" . $m['ten'] . "</NrVatUE>\n";
        } elseif ($foreign) {
            $xml .= "\t\t\t<KodKraju>" . $m['country'] . "</KodKraju>\n";
            $xml .= "\t\t\t<NrID>" . $m['ten'] . "</NrID>\n";
        } elseif (empty($invoice['ten'])) {
            $xml .= "\t\t\t<BrakID>1</BrakID>" . PHP_EOL;
        } else {
            $xml .= "\t\t\t<NIP>" . preg_replace('/[^0-9]/', '', $ten) . "</NIP>" . PHP_EOL;
        }
        $buyerName = trim($invoice['name']);
        if (!empty($buyerName)) {
            $xml .= "\t\t\t<Nazwa>" . htmlspecialchars($buyerName) . "</Nazwa>" . PHP_EOL;
        }
        $xml .= "\t\t</DaneIdentyfikacyjne>" . PHP_EOL;

        $xml .= "\t\t<Adres>" . PHP_EOL;

        if (!empty($invoice['countryid']) && isset($this->countries[$invoice['countryid']])) {
            $countryCode = substr($this->countries[$invoice['countryid']]['ccode'], 3);
        } else {
            $countryCode = 'PL';
        }
        $xml .= "\t\t\t<KodKraju>" . $countryCode . "</KodKraju>" . PHP_EOL;

        $xml .= "\t\t\t<AdresL1>"
            . (empty($invoice['address'])
                ? '-'
                : htmlspecialchars($invoice['address'])
            ) . "</AdresL1>" . PHP_EOL;
        $xml .= "\t\t\t<AdresL2>"
            . (empty($invoice['city']) && empty($invoice['zip'])
                ? '-'
                : htmlspecialchars((empty($invoice['zip']) ? '' : $invoice['zip'] . ' ') . $invoice['city'])
            ) . "</AdresL2>" . PHP_EOL;
        $xml .= "\t\t</Adres>" . PHP_EOL;

        if (!empty($invoice['post_countryid']) && isset($this->countries[$invoice['post_countryid']])) {
            $countryCode = substr($this->countries[$invoice['post_countryid']]['ccode'], 3);
        } else {
            $countryCode = 'PL';
        }

        if (!empty($invoice['post_address'])) {
            $xml .= "\t\t<AdresKoresp>" . PHP_EOL;
            $xml .= "\t\t\t<KodKraju>" . $countryCode . "</KodKraju>" . PHP_EOL;
            $xml .= "\t\t\t<AdresL1>"
                . (empty($invoice['post_address'])
                    ? '-'
                    : htmlspecialchars($invoice['post_address'])
                ) . "</AdresL1>" . PHP_EOL;
            $xml .= "\t\t\t<AdresL2>"
                . (empty($invoice['post_zip']) && empty($invoice['post_city'])
                    ? '-'
                    : htmlspecialchars((empty($invoice['post_zip']) ? '' : $invoice['post_zip'] . ' ') . $invoice['post_city'])
                ) . "</AdresL2>" . PHP_EOL;
            $xml .= "\t\t</AdresKoresp>" . PHP_EOL;
        }

        $xml .= "\t\t<NrKlienta>" . $invoice['customerid'] . "</NrKlienta>" . PHP_EOL;

        if ($invoice['type'] == DOC_CNOTE) {
            $buyerUuid = \Ramsey\Uuid\Uuid::uuid4();
            $buyerUuid = $buyerUuid->getHex();
            $xml .= "\t\t<IDNabywcy>" . $buyerUuid . "</IDNabywcy>" . PHP_EOL;
        }

        $jst = $gv = false;

        if (!empty($invoice['recipient_address_id'])) {
            if ($invoice['recipient_type'] == 1) {
                $jst = true;
            } elseif ($invoice['recipient_type'] == 2) {
                $gv = true;
            }
        }
        if (!empty($invoice['recipient_address_id2'])) {
            if ($invoice['recipient_type2'] == 1) {
                $jst = true;
            } elseif ($invoice['recipient_type2'] == 2) {
                $gv = true;
            }
        }
        $xml .= "\t\t<JST>" . ($jst ? '1' : '2') . "</JST>" . PHP_EOL;
        $xml .= "\t\t<GV>" . ($gv ? '1' : '2') . "</GV>" . PHP_EOL;

        $xml .= "\t</Podmiot2>" . PHP_EOL;

        $recipientTen = $recipientName = null;

        if (!empty($invoice['recipient_address_id'])) {
            $recipientUe = $recipientForeign = false;
            $recipientTen = preg_replace('/[\s\-]/', '', $invoice['recipient_ten']);
            if (!empty($recipientTen)) {
                if (preg_match('/^(?<country>[A-Z]{2})(?<ten>[A-Z0-9]+)$/', $recipientTen, $recipientM)) {
                    if (strpos($recipientTen, 'GB') === false) {
                        $recipientUe = true;
                    } else {
                        $recipientForeign = true;
                    }
                } elseif (!empty($invoice['rec_country_id']) && !empty($invoice['division_countryid']) && $invoice['rec_country_id'] != $invoice['division_countryid']) {
                    $recipientForeign = true;
                }
            }

            $xml .= "\t<Podmiot3>" . PHP_EOL;

            if ($invoice['type'] == DOC_CNOTE) {
                $recipientUuid = \Ramsey\Uuid\Uuid::uuid4();
                $recipientUuid = $recipientUuid->getHex();
                $xml .= "\t\t<IDNabywcy>" . $recipientUuid . "</IDNabywcy>" . PHP_EOL;
            }

            $xml .= "\t\t<DaneIdentyfikacyjne>" . PHP_EOL;
            if ($recipientUe) {
                $xml .= "\t\t\t<KodUE>" . $recipientM['country'] . "</KodUE>\n";
                $xml .= "\t\t\t<KodVatUE>" . $recipientM['ten'] . "</KodVatUE>\n";
            } elseif ($recipientForeign) {
                $xml .= "\t\t\t<KodKraju>" . $recipientM['country'] . "</KodKraju>\n";
                $xml .= "\t\t\t<NrID>" . $recipientM['ten'] . "</NrID>\n";
            } elseif (empty($invoice['recipient_ten'])) {
                $xml .= "\t\t\t<BrakID>1</BrakID>" . PHP_EOL;
            } elseif (check_ksef_internal_id($invoice['recipient_ten'])) {
                $xml .= "\t\t\t<IDWew>" . self::formatInternalId($invoice['recipient_ten']) . "</IDWew>" . PHP_EOL;
            } else {
                $xml .= "\t\t\t<NIP>" . preg_replace('/[^0-9]/', '', $recipientTen) . "</NIP>" . PHP_EOL;
            }
            $recipientName = trim($invoice['rec_name']);
            if (!empty($recipientName)) {
                $xml .= "\t\t\t<Nazwa>" . htmlspecialchars($recipientName) . "</Nazwa>" . PHP_EOL;
            }
            $xml .= "\t\t</DaneIdentyfikacyjne>" . PHP_EOL;

            if (!empty($invoice['rec_country_id']) && isset($this->countries[$invoice['rec_country_id']])) {
                $recCountryCode = substr($this->countries[$invoice['rec_country_id']]['ccode'], 3);
            } else {
                $recCountryCode = 'PL';
            }

            $xml .= "\t\t<Adres>" . PHP_EOL;
            $xml .= "\t\t\t<KodKraju>" . $recCountryCode . "</KodKraju>" . PHP_EOL;
            $xml .= "\t\t\t<AdresL1>"
                . (empty($invoice['rec_address'])
                    ? '-'
                    : htmlspecialchars($invoice['rec_address'])
                ) . "</AdresL1>" . PHP_EOL;
            $xml .= "\t\t\t<AdresL2>"
                . (empty($invoice['rec_zip']) && empty($invoice['rec_city'])
                    ? '-'
                    : htmlspecialchars((empty($invoice['rec_zip']) ? '' : $invoice['rec_zip'] . ' ') . $invoice['rec_city'])
                ) . "</AdresL2>" . PHP_EOL;
            $xml .= "\t\t</Adres>" . PHP_EOL;

            switch ($invoice['recipient_type']) {
                case 1:
                    $role = '8';
                    break;
                case 2:
                    $role = '10';
                    break;
                case 3:
                    $role = '11';
                    break;
                default:
                    $role = '2';
                    break;
            }
            $xml .= "\t\t<Rola>" . $role . "</Rola>" . PHP_EOL;

            $xml .= "\t</Podmiot3>" . PHP_EOL;
        }

        $recipientTen2 = $recipientName2 = null;

        if (!empty($invoice['recipient_address_id2'])) {
            $recipientUe2 = $recipientForeign2 = false;
            $recipientTen2 = preg_replace('/[\s\-]/', '', $invoice['recipient_ten2']);
            if (!empty($recipientTen2)) {
                if (preg_match('/^(?<country>[A-Z]{2})(?<ten>[A-Z0-9]+)$/', $recipientTen2, $recipientM2)) {
                    if (strpos($recipientTen2, 'GB') === false) {
                        $recipientUe2 = true;
                    } else {
                        $recipientForeign2 = true;
                    }
                } elseif (!empty($invoice['rec_country_id2']) && !empty($invoice['division_countryid']) && $invoice['rec_country_id2'] != $invoice['division_countryid']) {
                    $recipientForeign2 = true;
                }
            }

            $xml .= "\t<Podmiot3>" . PHP_EOL;

            if ($invoice['type'] == DOC_CNOTE) {
                $recipientUuid2 = \Ramsey\Uuid\Uuid::uuid4();
                $recipientUuid2 = $recipientUuid2->getHex();
                $xml .= "\t\t<IDNabywcy>" . $recipientUuid2 . "</IDNabywcy>" . PHP_EOL;
            }

            $xml .= "\t\t<DaneIdentyfikacyjne>" . PHP_EOL;
            if ($recipientUe2) {
                $xml .= "\t\t\t<KodUE>" . $recipientM2['country'] . "</KodUE>\n";
                $xml .= "\t\t\t<KodVatUE>" . $recipientM2['ten'] . "</KodVatUE>\n";
            } elseif ($recipientForeign2) {
                $xml .= "\t\t\t<KodKraju>" . $recipientM2['country'] . "</KodKraju>\n";
                $xml .= "\t\t\t<NrID>" . $recipientM2['ten'] . "</NrID>\n";
            } elseif (empty($invoice['recipient_ten2'])) {
                $xml .= "\t\t\t<BrakID>1</BrakID>" . PHP_EOL;
            } elseif (check_ksef_internal_id($invoice['recipient_ten2'])) {
                $xml .= "\t\t\t<IDWew>" . self::formatInternalId($invoice['recipient_ten2']) . "</IDWew>" . PHP_EOL;
            } else {
                $xml .= "\t\t\t<NIP>" . preg_replace('/[^0-9]/', '', $recipientTen2) . "</NIP>" . PHP_EOL;
            }
            $recipientName2 = trim($invoice['rec_name2']);
            if (!empty($recipientName2)) {
                $xml .= "\t\t\t<Nazwa>" . htmlspecialchars($recipientName2) . "</Nazwa>" . PHP_EOL;
            }
            $xml .= "\t\t</DaneIdentyfikacyjne>" . PHP_EOL;

            if (!empty($invoice['rec_country_id2']) && isset($this->countries[$invoice['rec_country_id2']])) {
                $recCountryCode2 = substr($this->countries[$invoice['rec_country_id2']]['ccode'], 3);
            } else {
                $recCountryCode2 = 'PL';
            }

            $xml .= "\t\t<Adres>" . PHP_EOL;
            $xml .= "\t\t\t<KodKraju>" . $recCountryCode2 . "</KodKraju>" . PHP_EOL;
            $xml .= "\t\t\t<AdresL1>"
                . (empty($invoice['rec_address2'])
                    ? '-'
                    : htmlspecialchars($invoice['rec_address2'])
                ) . "</AdresL1>" . PHP_EOL;
            $xml .= "\t\t\t<AdresL2>"
                . (empty($invoice['rec_zip2']) && empty($invoice['rec_city2'])
                    ? '-'
                    : htmlspecialchars((empty($invoice['rec_zip2']) ? '' : $invoice['rec_zip2'] . ' ') . $invoice['rec_city2'])
                ) . "</AdresL2>" . PHP_EOL;
            $xml .= "\t\t</Adres>" . PHP_EOL;

            switch ($invoice['recipient_type2']) {
                case 1:
                    $role2 = '8';
                    break;
                case 2:
                    $role2 = '10';
                    break;
                case 3:
                    $role2 = '11';
                    break;
                default:
                    $role2 = '2';
                    break;
            }
            $xml .= "\t\t<Rola>" . $role2 . "</Rola>" . PHP_EOL;

            $xml .= "\t</Podmiot3>" . PHP_EOL;
        }

        $xml .= "\t<Fa>" . PHP_EOL;

        $xml .= "\t\t<KodWaluty>" . $invoice['currency'] . "</KodWaluty>" . PHP_EOL;
        $xml .= "\t\t<P_1>" . date('Y-m-d', $invoice['cdate']) . "</P_1>" . PHP_EOL;
        //$xml .= "\t\t<P_1M></P_1M>" . PHP_EOL;
        $xml .= "\t\t<P_2>" . $invoice['fullnumber'] . "</P_2>" . PHP_EOL;
        if ($invoice['cdate'] != $invoice['sdate']) {
            $xml .= "\t\t<P_6>" . date('Y-m-d', $invoice['sdate']) . "</P_6>" . PHP_EOL;
        }

        $currency = $invoice['currency'];
        $currencyValue = $invoice['currencyvalue'];

        $taxFree = false;
        $diffTotal = 0;

        if ($invoice['type'] == DOC_CNOTE) {
            if (isset($invoice['taxest']['23.00']) || isset($invoice['invoice']['taxest']['23.00'])) {
                $taxRate = '23.00';
            } elseif (isset($invoice['taxest']['22.00']) || isset($invoice['invoice']['taxest']['22.00'])) {
                $taxRate = '22.00';
            } else {
                $taxRate = null;
            }
            if (isset($taxRate)) {
                if (isset($invoice['taxest'][$taxRate])) {
                    $base = round(($invoice['taxest'][$taxRate]['base'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['base'] : 0)), 2);
                    $xml .= "\t\t<P_13_1>" . str_replace(',', '.', sprintf('%.2f', $base)) . "</P_13_1>" . PHP_EOL;
                    $tax = round(($invoice['taxest'][$taxRate]['tax'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['tax'] : 0)), 2);
                    $xml .= "\t\t<P_14_1>" . str_replace(',', '.', sprintf('%.2f', $tax)) . "</P_14_1>" . PHP_EOL;
                    if ($currency != $this->defaultCurrency) {
                        $xml .= "\t\t<P_14_1W>" . sprintf('%.2f', round($tax * $currencyValue, 2)) . "</P_14_1W>" . PHP_EOL;
                    }
                    $diffTotal += $base + $tax;
                } elseif (isset($invoice['invoice']['taxest'][$taxRate])) {
                    $base = round(-$invoice['invoice']['taxest'][$taxRate]['base'], 2);
                    $xml .= "\t\t<P_13_1>" . sprintf('%.2f', $base) . "</P_13_1>" . PHP_EOL;
                    $tax = round(-$invoice['invoice']['taxest'][$taxRate]['tax'], 2);
                    $xml .= "\t\t<P_14_1>" . sprintf('%.2f', $tax) . "</P_14_1>" . PHP_EOL;
                    if ($currency != $this->defaultCurrency) {
                        $xml .= "\t\t<P_14_1W>" . sprintf('%.2f', round($tax * $currencyValue, 2)) . "</P_14_1W>" . PHP_EOL;
                    }
                    $diffTotal += $base + $tax;
                }
            }
        } else {
            if (isset($invoice['taxest']['23.00'])) {
                $taxRate = '23.00';
            } elseif (isset($invoice['taxes']['22.00'])) {
                $taxRate = '22.00';
            } else {
                $taxRate = null;
            }
            if (isset($taxRate) && isset($invoice['taxest'][$taxRate])) {
                $xml .= "\t\t<P_13_1>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_1>" . PHP_EOL;
                $xml .= "\t\t<P_14_1>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['tax']) . "</P_14_1>" . PHP_EOL;
                if ($currency != $this->defaultCurrency) {
                    $xml .= "\t\t<P_14_1W>" . sprintf('%.2f', round($invoice['taxest'][$taxRate]['tax'] * $currencyValue, 2)) . "</P_14_1W>" . PHP_EOL;
                }
            }
        }

        if ($invoice['type'] == DOC_CNOTE) {
            if (isset($invoice['taxest']['8.00']) || isset($invoice['invoice']['taxest']['8.00'])) {
                $taxRate = '8.00';
            } elseif (isset($invoice['taxest']['7.00']) || isset($invoice['invoice']['taxest']['7.00'])) {
                $taxRate = '7.00';
            } else {
                $taxRate = null;
            }
            if (isset($taxRate)) {
                if (isset($invoice['taxest'][$taxRate])) {
                    $base = round(($invoice['taxest'][$taxRate]['base'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['base'] : 0)), 2);
                    $xml .= "\t\t<P_13_2>" . sprintf('%.2f', $base) . "</P_13_2>" . PHP_EOL;
                    $tax = round(($invoice['taxest'][$taxRate]['tax'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['tax'] : 0)), 2);
                    $xml .= "\t\t<P_14_2>" . sprintf('%.2f', $tax) . "</P_14_2>" . PHP_EOL;
                    if ($currency != $this->defaultCurrency) {
                        $xml .= "\t\t<P_14_2W>" . sprintf('%.2f', round($tax * $currencyValue, 2)) . "</P_14_2W>" . PHP_EOL;
                    }
                    $diffTotal += $base + $tax;
                } elseif (isset($invoice['invoice']['taxest'][$taxRate])) {
                    $base = round(-$invoice['invoice']['taxest'][$taxRate]['base'], 2);
                    $xml .= "\t\t<P_13_2>" . sprintf('%.2f', $base) . "</P_13_2>" . PHP_EOL;
                    $tax = round(-$invoice['invoice']['taxest'][$taxRate]['tax'], 2);
                    $xml .= "\t\t<P_14_2>" . sprintf('%.2f', $tax) . "</P_14_2>" . PHP_EOL;
                    if ($currency != $this->defaultCurrency) {
                        $xml .= "\t\t<P_14_2W>" . sprintf('%.2f', round($tax * $currencyValue, 2)) . "</P_14_2W>" . PHP_EOL;
                    }
                    $diffTotal += $base + $tax;
                }
            }
        } else {
            if (isset($invoice['taxest']['8.00'])) {
                $taxRate = '8.00';
            } elseif (isset($invoice['taxes']['7.00'])) {
                $taxRate = '7.00';
            } else {
                $taxRate = null;
            }
            if (isset($taxRate) && isset($invoice['taxest'][$taxRate])) {
                $xml .= "\t\t<P_13_2>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_2>" . PHP_EOL;
                $xml .= "\t\t<P_14_2>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['tax']) . "</P_14_2>" . PHP_EOL;
                if ($currency != $this->defaultCurrency) {
                    $xml .= "\t\t<P_14_2W>" . sprintf('%.2f', round($invoice['taxest'][$taxRate]['tax'] * $currencyValue, 2)) . "</P_14_2W>" . PHP_EOL;
                }
            }
        }

        if ($invoice['type'] == DOC_CNOTE) {
            if (isset($invoice['taxest']['5.00']) || isset($invoice['invoice']['taxest']['5.00'])) {
                $taxRate = '5.00';
            } else {
                $taxRate = null;
            }
            if (isset($taxRate)) {
                if (isset($invoice['taxest'][$taxRate])) {
                    $base = round(($invoice['taxest'][$taxRate]['base'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['base'] : 0)), 2);
                    $xml .= "\t\t<P_13_3>" . sprintf('%.2f', $base) . "</P_13_3>" . PHP_EOL;
                    $tax = round(($invoice['taxest'][$taxRate]['tax'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['tax'] : 0)), 2);
                    $xml .= "\t\t<P_14_3>" . sprintf('%.2f', $tax) . "</P_14_3>" . PHP_EOL;
                    if ($currency != $this->defaultCurrency) {
                        $xml .= "\t\t<P_14_3W>" . sprintf('%.2f', round($tax * $currencyValue, 2)) . "</P_14_3W>" . PHP_EOL;
                    }
                    $diffTotal += $base + $tax;
                } elseif (isset($invoice['invoice']['taxest'][$taxRate])) {
                    $base = round(-$invoice['invoice']['taxest'][$taxRate]['base'], 2);
                    $xml .= "\t\t<P_13_3>" . sprintf('%.2f', $base) . "</P_13_3>" . PHP_EOL;
                    $tax = round(-$invoice['invoice']['taxest'][$taxRate]['tax'], 2);
                    $xml .= "\t\t<P_14_3>" . sprintf('%.2f', $tax) . "</P_14_3>" . PHP_EOL;
                    if ($currency != $this->defaultCurrency) {
                        $xml .= "\t\t<P_14_3W>" . sprintf('%.2f', round($tax * $currencyValue, 2)) . "</P_14_3W>" . PHP_EOL;
                    }
                    $diffTotal += $base + $tax;
                }
            }
        } else {
            if (isset($invoice['taxest']['5.00'])) {
                $taxRate = '5.00';
            } else {
                $taxRate = null;
            }
            if (isset($taxRate) && isset($invoice['taxest'][$taxRate])) {
                $xml .= "\t\t<P_13_3>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_3>" . PHP_EOL;
                $xml .= "\t\t<P_14_3>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['tax']) . "</P_14_3>" . PHP_EOL;
                if ($currency != $this->defaultCurrency) {
                    $xml .= "\t\t<P_14_3W>" . sprintf('%.2f', round($invoice['taxest'][$taxRate]['tax'] * $currencyValue, 2)) . "</P_14_3W>" . PHP_EOL;
                }
            }
        }

        $taxRate = '0.00';
        if ($ue || $foreign) {
            if ($invoice['type'] == DOC_CNOTE) {
                if (isset($invoice['taxest'][$taxRate]) || isset($invoice['invoice']['taxest'][$taxRate])) {
                    if (isset($invoice['taxest'][$taxRate])) {
                        $base = round(($invoice['taxest'][$taxRate]['base'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['base'] : 0)), 2);
                        if ($ue) {
                            $xml .= "\t\t<P_13_6_2>" . sprintf('%.2f', $base) . "</P_13_6_2>" . PHP_EOL;
                        } else {
                            $xml .= "\t\t<P_13_6_3>" . sprintf('%.2f', $base) . "</P_13_6_3>" . PHP_EOL;
                        }
                        $diffTotal += $base;
                    } elseif (isset($invoice['invoice']['taxest'][$taxRate])) {
                        $base = round(-$invoice['invoice']['taxest'][$taxRate]['base'], 2);
                        if ($ue) {
                            $xml .= "\t\t<P_13_6_2>" . sprintf('%.2f', $base) . "</P_13_6_2>" . PHP_EOL;
                        } else {
                            $xml .= "\t\t<P_13_6_3>" . sprintf('%.2f', $base) . "</P_13_6_3>" . PHP_EOL;
                        }
                        $diffTotal += $base;
                    }
                }
            } else {
                if (isset($invoice['taxest'][$taxRate])) {
                    if ($ue) {
                        $xml .= "\t\t<P_13_6_2>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_6_2>" . PHP_EOL;
                    } else {
                        $xml .= "\t\t<P_13_6_3>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_6_3>" . PHP_EOL;
                    }
                }
            }
        } else {
            if ($invoice['type'] == DOC_CNOTE) {
                if (isset($invoice['taxest'][$taxRate]) || isset($invoice['invoice']['taxest'][$taxRate])) {
                    if (isset($invoice['taxest'][$taxRate])) {
                        $base = round(($invoice['taxest'][$taxRate]['base'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['base'] : 0)), 2);
                        $xml .= "\t\t<P_13_6_1>" . sprintf('%.2f', $base) . "</P_13_6_1>" . PHP_EOL;
                        $diffTotal += $base;
                    } elseif (isset($invoice['invoice']['taxest'][$taxRate])) {
                        $base = round(-$invoice['invoice']['taxest'][$taxRate]['base'], 2);
                        $xml .= "\t\t<P_13_6_1>" . sprintf('%.2f', $base) . "</P_13_6_1>" . PHP_EOL;
                        $diffTotal += $base;
                    }
                }
            } else {
                if (isset($invoice['taxest'][$taxRate])) {
                    $xml .= "\t\t<P_13_6_1>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_6_1>" . PHP_EOL;
                }
            }
        }

        $taxRate = '-1';
        if ($invoice['type'] == DOC_CNOTE) {
            if (isset($invoice['taxest'][$taxRate]) || isset($invoice['invoice']['taxest'][$taxRate])) {
                if (isset($invoice['taxest'][$taxRate])) {
                    $base = round(($invoice['taxest'][$taxRate]['base'] - (isset($invoice['invoice']['taxest'][$taxRate]) ? $invoice['invoice']['taxest'][$taxRate]['base'] : 0)), 2);
                } elseif (isset($invoice['invoice']['taxest'][$taxRate])) {
                    $base = round(-$invoice['invoice']['taxest'][$taxRate]['base'], 2);
                } else {
                    $base = null;
                }
                if (isset($base)) {
                    if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                        $xml .= "\t\t<P_13_8>" . sprintf('%.2f', $base) . "</P_13_8>" . PHP_EOL;
                    } elseif ($ue) {
                        $xml .= "\t\t<P_13_9>" . sprintf('%.2f', $base) . "</P_13_9>" . PHP_EOL;
                    } else {
                        $xml .= "\t\t<P_13_7>" . sprintf('%.2f', $base) . "</P_13_7>" . PHP_EOL;
                    }
                    $diffTotal += $base;
                }
            }
        } else {
            if (isset($invoice['taxest'][$taxRate])) {
                if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                    $xml .= "\t\t<P_13_8>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_8>" . PHP_EOL;
                } elseif ($ue) {
                    $xml .= "\t\t<P_13_9>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_9>" . PHP_EOL;
                } else {
                    $xml .= "\t\t<P_13_7>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_7>" . PHP_EOL;
                }
                $taxFree = true;
            }
        }

        $taxRate = '-2';
        if ($invoice['type'] == DOC_CNOTE) {
            if (isset($invoice['taxest'][$taxRate]) || isset($invoice['invoice']['taxest'][$taxRate])) {
                if (isset($invoice['taxest'][$taxRate])) {
                    $base = round(($invoice['taxest'][$taxRate]['base'] - $invoice['invoice']['taxest'][$taxRate]['base']), 2);
                } elseif (isset($invoice['invoice']['taxest'][$taxRate])) {
                    $base = round(-$invoice['invoice']['taxest'][$taxRate]['base'], 2);
                } else {
                    $base = null;
                }
                if (isset($base)) {
                    if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                        $xml .= "\t\t<P_13_8>" . sprintf('%.2f', $base) . "</P_13_8>" . PHP_EOL;
                    } elseif ($ue) {
                        $xml .= "\t\t<P_13_9>" . sprintf('%.2f', $base) . "</P_13_9>" . PHP_EOL;
                    } else {
                        $xml .= "\t\t<P_13_10>" . sprintf('%.2f', $base) . "</P_13_10>" . PHP_EOL;
                    }
                    $diffTotal += $base;
                }
            }
        } else {
            if (isset($invoice['taxest'][$taxRate])) {
                if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                    $xml .= "\t\t<P_13_8>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_8>" . PHP_EOL;
                } elseif ($ue) {
                    $xml .= "\t\t<P_13_9>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_9>" . PHP_EOL;
                } else {
                    $xml .= "\t\t<P_13_10>" . sprintf('%.2f', $invoice['taxest'][$taxRate]['base']) . "</P_13_10>" . PHP_EOL;
                }
            }
        }

        if ($invoice['type'] == DOC_CNOTE) {
            $xml .= "\t\t<P_15>" . sprintf('%.2f', $diffTotal) . "</P_15>" . PHP_EOL;
        } else {
            $xml .= "\t\t<P_15>" . sprintf('%.2f', $invoice['total']) . "</P_15>" . PHP_EOL;
        }

        if ($currency != $this->defaultCurrency) {
            $xml .= "\t\t<KursWalutyZ>" . $this->smartFormatNumber($currencyValue) . "</KursWalutyZ>" . PHP_EOL;
        }

        $xml .= "\t\t<Adnotacje>" . PHP_EOL;
        $xml .= "\t\t\t<P_16>2</P_16>" . PHP_EOL;
        $xml .= "\t\t\t<P_17>2</P_17>" . PHP_EOL;
        $xml .= "\t\t\t<P_18>" . (isset($invoice['taxest']['-2']) ? '1' : '2') . "</P_18>" . PHP_EOL;
        $xml .= "\t\t\t<P_18A>" . (empty($invoice['flags'][DOC_FLAG_SPLIT_PAYMENT]) ? '2' : '1') . "</P_18A>" . PHP_EOL;
        $xml .= "\t\t\t<Zwolnienie>" . PHP_EOL;
        if ($taxFree) {
            $xml .= "\t\t\t\t<P_19>1</P_19>" . PHP_EOL;
            if ($ue) {
                $xml .= "\t\t\t\t<P_19B>sprzedaż wewnątrzwspólnotowa</P_19B>" . PHP_EOL;
            } elseif ($foreign) {
                $xml .= "\t\t\t\t<P_19C>eksport</P_19C>" . PHP_EOL;
            } else {
                $xml .= "\t\t\t\t<P_19A>specustawa</P_19A>" . PHP_EOL;
            }
        } else {
            $xml .= "\t\t\t\t<P_19N>1</P_19N>" . PHP_EOL;
        }
        $xml .= "\t\t\t</Zwolnienie>" . PHP_EOL;
        $xml .= "\t\t\t<NoweSrodkiTransportu>" . PHP_EOL;
        $xml .= "\t\t\t\t<P_22N>1</P_22N>" . PHP_EOL;
        $xml .= "\t\t\t</NoweSrodkiTransportu>" . PHP_EOL;
        $xml .= "\t\t\t<P_23>2</P_23>" . PHP_EOL;
        $xml .= "\t\t\t<PMarzy>" . PHP_EOL;
        $xml .= "\t\t\t\t<P_PMarzyN>1</P_PMarzyN>" . PHP_EOL;
        $xml .= "\t\t\t</PMarzy>" . PHP_EOL;
        $xml .= "\t\t</Adnotacje>" . PHP_EOL;

        if ($invoice['type'] == DOC_CNOTE) {
            $xml .= "\t\t<RodzajFaktury>KOR</RodzajFaktury>" . PHP_EOL;
            if (!empty($invoice['reason'])) {
                $xml .= "\t\t<PrzyczynaKorekty>" . mb_substr(htmlspecialchars(mb_substr($invoice['reason'], 0, 240)), 0, 240) . "</PrzyczynaKorekty>" . PHP_EOL;
            }
            $xml .= "\t\t<TypKorekty>2</TypKorekty>" . PHP_EOL;

            $xml .= "\t\t<DaneFaKorygowanej>" . PHP_EOL;
            $xml .= "\t\t\t<DataWystFaKorygowanej>" . date('Y-m-d', $invoice['invoice']['cdate']) . "</DataWystFaKorygowanej>" . PHP_EOL;
            $xml .= "\t\t\t<NrFaKorygowanej>" . $invoice['invoice']['fullnumber'] . "</NrFaKorygowanej>" . PHP_EOL;
            if (!empty($invoice['invoice']['ksefnumber'])) {
                $xml .= "\t\t\t<NrKSeF>1</NrKSeF>" . PHP_EOL;
                $xml .= "\t\t\t<NrKSeFFaKorygowanej>" . $invoice['invoice']['ksefnumber'] . "</NrKSeFFaKorygowanej>" . PHP_EOL;
            } else {
                $xml .= "\t\t\t<NrKSeFN>1</NrKSeFN>" . PHP_EOL;
            }
            $xml .= "\t\t</DaneFaKorygowanej>" . PHP_EOL;
            //$xml .= "\t\t<OkresFaKorygowanej>" . date('Y-m', $invoice['invoice']['sdate']) . "</OkresFaKorygowanej>" . PHP_EOL;

            $correctedTen = preg_replace('/[\s\-]/', '', $invoice['invoice']['ten']);
            $correctedBuyerName = trim($invoice['invoice']['name']);

            if ($ten != $correctedTen
                || $buyerName != $correctedBuyerName
                || $invoice['address'] != $invoice['invoice']['address']
                || $invoice['zip'] != $invoice['invoice']['zip']
                || $invoice['city'] != $invoice['invoice']['city']
                || $invoice['countryid'] != $invoice['invoice']['countryid']) {
                $correctedUe = $correctedForeign = false;
                if (!empty($correctedTen)) {
                    if (preg_match('/^(?<country>[A-Z]{2})(?<ten>[A-Z0-9]+)$/', $correctedTen, $m)) {
                        if (strpos($ten, 'GB') === false) {
                            $correctedUe = true;
                        } else {
                            $correctedForeign = true;
                        }
                    }
                }

                $xml .= "\t\t<Podmiot2K>" . PHP_EOL;

                $xml .= "\t\t\t<DaneIdentyfikacyjne>" . PHP_EOL;
                if ($correctedUe) {
                    $xml .= "\t\t\t\t<KodUE>" . $m['country'] . "</KodUE>\n";
                    $xml .= "\t\t\t\t<NrVatUE>" . $m['ten'] . "</NrVatUE>\n";
                } elseif ($correctedForeign) {
                    $xml .= "\t\t\t\t<KodKraju>" . $m['country'] . "</KodKraju>\n";
                    $xml .= "\t\t\t\t<NrID>" . $m['ten'] . "</NrID>\n";
                } elseif (empty($invoice['invoice']['ten'])) {
                    $xml .= "\t\t\t\t<BrakID>1</BrakID>" . PHP_EOL;
                } else {
                    $xml .= "\t\t\t\t<NIP>" . preg_replace('/[^0-9]/', '', $correctedTen) . "</NIP>" . PHP_EOL;
                }
                if (!empty($correctedBuyerName)) {
                    $xml .= "\t\t\t\t<Nazwa>" . htmlspecialchars($correctedBuyerName) . "</Nazwa>" . PHP_EOL;
                }
                $xml .= "\t\t\t</DaneIdentyfikacyjne>" . PHP_EOL;

                $xml .= "\t\t\t<Adres>" . PHP_EOL;

                if (!empty($invoice['invoice']['countryid']) && isset($this->countries[$invoice['invoice']['countryid']])) {
                    $countryCode = substr($this->countries[$invoice['invoice']['countryid']]['ccode'], 3);
                } else {
                    $countryCode = 'PL';
                }
                $xml .= "\t\t\t\t<KodKraju>" . $countryCode . "</KodKraju>" . PHP_EOL;

                $xml .= "\t\t\t\t<AdresL1>"
                    . (empty($invoice['invoice']['address'])
                        ? '-'
                        : htmlspecialchars($invoice['invoice']['address'])
                    ) . "</AdresL1>" . PHP_EOL;
                $xml .= "\t\t\t\t<AdresL2>"
                    . (empty($invoice['invoice']['city']) && empty($invoice['invoice']['zip'])
                        ? '-'
                        : htmlspecialchars((empty($invoice['invoice']['zip']) ? '' : $invoice['invoice']['zip'] . ' ') . $invoice['invoice']['city'])
                    ) . "</AdresL2>" . PHP_EOL;

                $xml .= "\t\t\t</Adres>" . PHP_EOL;

                $xml .= "\t\t\t<IDNabywcy>" . $buyerUuid . "</IDNabywcy>" . PHP_EOL;

                $xml .= "\t\t</Podmiot2K>" . PHP_EOL;
            }

            if (!empty($invoice['invoice']['recipient_address_id'])) {
                $correctedRecipientTen = preg_replace('/[\s\-]/', '', $invoice['invoice']['recipient_ten']);
                $correctedRecipientName = trim($invoice['invoice']['rec_name']);

                if (empty($invoice['recipient_address_id'])
                    || $recipientTen != $correctedRecipientTen
                    || $recipientName != $correctedRecipientName
                    || $invoice['rec_address'] != $invoice['invoice']['rec_address']
                    || $invoice['rec_zip'] != $invoice['invoice']['rec_zip']
                    || $invoice['rec_city'] != $invoice['invoice']['rec_city']
                    || $invoice['rec_country_id'] != $invoice['invoice']['rec_country_id']) {
                    if (!isset($recipientUuid)) {
                        $recipientUuid = \Ramsey\Uuid\Uuid::uuid4();
                        $recipientUuid = $recipientUuid->getHex();
                    }

                    $correctedRecipientUe = $correctedRecipientForeign = false;
                    if (!empty($correctedRecipientTen)) {
                        if (preg_match('/^(?<country>[A-Z]{2})(?<ten>[A-Z0-9]+)$/', $correctedRecipientTen, $correctedRecipientM)) {
                            if (strpos($correctedRecipientTen, 'GB') === false) {
                                $correctedRecipientUe = true;
                            } else {
                                $correctedRecipientForeign = true;
                            }
                        } elseif (!empty($invoice['invoice']['rec_country_id']) && !empty($invoice['invoice']['division_countryid']) && $invoice['invoice']['rec_country_id'] != $invoice['invoice']['division_countryid']) {
                            $correctedRecipientForeign = true;
                        }
                    }

                    $xml .= "\t\t<Podmiot2K>" . PHP_EOL;

                    $xml .= "\t\t\t<DaneIdentyfikacyjne>" . PHP_EOL;
                    if ($correctedRecipientUe) {
                        $xml .= "\t\t\t\t<KodUE>" . $correctedRecipientM['country'] . "</KodUE>\n";
                        $xml .= "\t\t\t\t<KodVatUE>" . $correctedRecipientM['ten'] . "</KodVatUE>\n";
                    } elseif ($correctedRecipientForeign) {
                        $xml .= "\t\t\t\t<KodKraju>" . $correctedRecipientM['country'] . "</KodKraju>\n";
                        $xml .= "\t\t\t\t<NrID>" . $correctedRecipientM['ten'] . "</NrID>\n";
                    } elseif (empty($invoice['invoice']['recipient_ten'])) {
                        $xml .= "\t\t\t\t<BrakID>1</BrakID>" . PHP_EOL;
                    } elseif (check_ksef_internal_id($invoice['invoice']['recipient_ten'])) {
                        $correctedRecipientTen = substr(preg_replace('/[^0-9]/', '', $correctedRecipientTen), 0, 10);
                        $xml .= "\t\t\t\t<NIP>" . $correctedRecipientTen . "</NIP>" . PHP_EOL;
                    } else {
                        $correctedRecipientTen = preg_replace('/[^0-9]/', '', $correctedRecipientTen);
                        $xml .= "\t\t\t\t<NIP>" . $correctedRecipientTen . "</NIP>" . PHP_EOL;
                    }
                    if (!empty($correctedRecipientName)) {
                        $xml .= "\t\t\t\t<Nazwa>" . htmlspecialchars($correctedRecipientName) . "</Nazwa>" . PHP_EOL;
                    }
                    $xml .= "\t\t\t</DaneIdentyfikacyjne>" . PHP_EOL;

                    if (!empty($invoice['invoice']['rec_country_id']) && isset($this->countries[$invoice['invoice']['rec_country_id']])) {
                        $correctedRecipientCountryCode = substr($this->countries[$invoice['invoice']['rec_country_id']]['ccode'], 3);
                    } else {
                        $correctedRecipientCountryCode = 'PL';
                    }

                    $xml .= "\t\t\t<Adres>" . PHP_EOL;
                    $xml .= "\t\t\t\t<KodKraju>" . $correctedRecipientCountryCode . "</KodKraju>" . PHP_EOL;
                    $xml .= "\t\t\t\t<AdresL1>"
                        . (empty($invoice['invoice']['rec_address'])
                            ? '-'
                            : htmlspecialchars($invoice['invoice']['rec_address'])
                        ) . "</AdresL1>" . PHP_EOL;
                    $xml .= "\t\t\t\t<AdresL2>"
                        . (empty($invoice['invoice']['rec_zip']) && empty($invoice['invoice']['rec_city'])
                            ? '-'
                            : htmlspecialchars((empty($invoice['invoice']['rec_zip']) ? '' : $invoice['invoice']['rec_zip'] . ' ') . $invoice['invoice']['rec_city'])
                        ) . "</AdresL2>" . PHP_EOL;
                    $xml .= "\t\t\t</Adres>" . PHP_EOL;

                    $xml .= "\t\t\t<IDNabywcy>" . $recipientUuid . "</IDNabywcy>" . PHP_EOL;

                    $xml .= "\t\t</Podmiot2K>" . PHP_EOL;
                }
            }

            if (!empty($invoice['invoice']['recipient_address_id2'])) {
                $correctedRecipientTen2 = preg_replace('/[\s\-]/', '', $invoice['invoice']['recipient_ten2']);
                $correctedRecipientName2 = trim($invoice['invoice']['rec_name2']);

                if (empty($invoice['recipient_address_id2'])
                    || $recipientTen2 != $correctedRecipientTen2
                    || $recipientName2 != $correctedRecipientName2
                    || $invoice['rec_address2'] != $invoice['invoice']['rec_address2']
                    || $invoice['rec_zip2'] != $invoice['invoice']['rec_zip2']
                    || $invoice['rec_city2'] != $invoice['invoice']['rec_city2']
                    || $invoice['rec_country_id2'] != $invoice['invoice']['rec_country_id2']) {
                    if (!isset($recipientUuid2)) {
                        $recipientUuid2 = \Ramsey\Uuid\Uuid::uuid4();
                        $recipientUuid2 = $recipientUuid2->getHex();
                    }

                    $correctedRecipientUe2 = $correctedRecipientForeign2 = false;
                    if (!empty($correctedRecipientTen2)) {
                        if (preg_match('/^(?<country>[A-Z]{2})(?<ten>[A-Z0-9]+)$/', $correctedRecipientTen2, $correctedRecipientM2)) {
                            if (strpos($correctedRecipientTen2, 'GB') === false) {
                                $correctedRecipientUe2 = true;
                            } else {
                                $correctedRecipientForeign2 = true;
                            }
                        } elseif (!empty($invoice['invoice']['rec_country_id2']) && !empty($invoice['invoice']['division_countryid']) && $invoice['invoice']['rec_country_id2'] != $invoice['invoice']['division_countryid']) {
                            $correctedRecipientForeign2 = true;
                        }
                    }

                    $xml .= "\t\t<Podmiot2K>" . PHP_EOL;

                    $xml .= "\t\t\t<DaneIdentyfikacyjne>" . PHP_EOL;
                    if ($correctedRecipientUe2) {
                        $xml .= "\t\t\t\t<KodUE>" . $correctedRecipientM2['country'] . "</KodUE>\n";
                        $xml .= "\t\t\t\t<KodVatUE>" . $correctedRecipientM2['ten'] . "</KodVatUE>\n";
                    } elseif ($correctedRecipientForeign2) {
                        $xml .= "\t\t\t\t<KodKraju>" . $correctedRecipientM2['country'] . "</KodKraju>\n";
                        $xml .= "\t\t\t\t<NrID>" . $correctedRecipientM2['ten'] . "</NrID>\n";
                    } elseif (empty($invoice['invoice']['recipient_ten2'])) {
                        $xml .= "\t\t\t\t<BrakID>1</BrakID>" . PHP_EOL;
                    } elseif (check_ksef_internal_id($invoice['invoice']['recipient_ten2'])) {
                        $correctedRecipientTen2 = substr(preg_replace('/[^0-9]/', '', $correctedRecipientTen2), 0, 10);
                        $xml .= "\t\t\t\t<NIP>" . $correctedRecipientTen2 . "</NIP>" . PHP_EOL;
                    } else {
                        $correctedRecipientTen2 = preg_replace('/[^0-9]/', '', $correctedRecipientTen2);
                        $xml .= "\t\t\t\t<NIP>" . $correctedRecipientTen2 . "</NIP>" . PHP_EOL;
                    }
                    if (!empty($correctedRecipientName2)) {
                        $xml .= "\t\t\t\t<Nazwa>" . htmlspecialchars($correctedRecipientName2) . "</Nazwa>" . PHP_EOL;
                    }
                    $xml .= "\t\t\t</DaneIdentyfikacyjne>" . PHP_EOL;

                    if (!empty($invoice['invoice']['rec_country_id2']) && isset($this->countries[$invoice['invoice']['rec_country_id2']])) {
                        $correctedRecipientCountryCode2 = substr($this->countries[$invoice['invoice']['rec_country_id2']]['ccode'], 3);
                    } else {
                        $correctedRecipientCountryCode2 = 'PL';
                    }

                    $xml .= "\t\t\t<Adres>" . PHP_EOL;
                    $xml .= "\t\t\t\t<KodKraju>" . $correctedRecipientCountryCode2 . "</KodKraju>" . PHP_EOL;
                    $xml .= "\t\t\t\t<AdresL1>"
                        . (empty($invoice['invoice']['rec_address2'])
                            ? '-'
                            : htmlspecialchars($invoice['invoice']['rec_address2'])
                        ) . "</AdresL1>" . PHP_EOL;
                    $xml .= "\t\t\t\t<AdresL2>"
                        . (empty($invoice['invoice']['rec_zip2']) && empty($invoice['invoice']['rec_city2'])
                            ? '-'
                            : htmlspecialchars((empty($invoice['invoice']['rec_zip2']) ? '' : $invoice['invoice']['rec_zip2'] . ' ') . $invoice['invoice']['rec_city2'])
                        ) . "</AdresL2>" . PHP_EOL;
                    $xml .= "\t\t\t</Adres>" . PHP_EOL;

                    $xml .= "\t\t\t<IDNabywcy>" . $recipientUuid2 . "</IDNabywcy>" . PHP_EOL;

                    $xml .= "\t\t</Podmiot2K>" . PHP_EOL;
                }
            }
        } else {
            $xml .= "\t\t<RodzajFaktury>VAT</RodzajFaktury>" . PHP_EOL;
        }

        if (!empty($invoice['flags'][DOC_FLAG_RECEIPT])) {
            $xml .= "\t\t<FP>1</FP>" . PHP_EOL;
        }
        if (!empty($invoice['flags'][DOC_FLAG_RELATED_ENTITY])) {
            $xml .= "\t\t<TP>1</TP>" . PHP_EOL;
        }

        if (!empty($invoice['comment'])) {
            $comment = htmlspecialchars(\Utils::removeHtml($invoice['comment']));
            $commentLines = \Utils::wordWrapToArray($comment, 256);
            foreach ($commentLines as $commentLine) {
                $commentLineChunks = preg_split('/\n\r?/', $commentLine, -1, PREG_SPLIT_NO_EMPTY);
                foreach ($commentLineChunks as $commentLineChunk) {
                    if (empty($commentLineChunk)) {
                        continue;
                    }

                    $xml .= "\t\t<DodatkowyOpis>" . PHP_EOL
                        . "\t\t\t<Klucz>Komentarz</Klucz>" . PHP_EOL
                        . "\t\t\t<Wartosc>" . $commentLineChunk . "</Wartosc>" . PHP_EOL
                        . "\t\t</DodatkowyOpis>" . PHP_EOL;
                }
            }
        }

        if ($this->showMemo && !empty($invoice['memo'])) {
            $memo = htmlspecialchars(\Utils::removeHtml($invoice['memo']));
            $memoLines = \Utils::wordWrapToArray($memo, 256);
            foreach ($memoLines as $memoLine) {
                $memoLineChunks = preg_split('/\n\r?/', $memoLine, -1, PREG_SPLIT_NO_EMPTY);
                foreach ($memoLineChunks as $memoLineChunk) {
                    if (empty($memoLineChunk)) {
                        continue;
                    }

                    $xml .= "\t\t<DodatkowyOpis>" . PHP_EOL
                        . "\t\t\t<Klucz>Memo</Klucz>" . PHP_EOL
                        . "\t\t\t<Wartosc>" . $memoLineChunk . "</Wartosc>" . PHP_EOL
                        . "\t\t</DodatkowyOpis>" . PHP_EOL;
                }
            }
        }

        $refInvoiceContent = empty($invoice['invoice']) ? null : $invoice['invoice']['content'];

        foreach ($invoice['content'] as $position) {
            $itemId = $position['itemid'];

            if ($invoice['type'] == DOC_CNOTE && !empty($refInvoiceContent[$itemId])) {
                $description = htmlspecialchars($refInvoiceContent[$itemId]['description']);
                if (mb_strlen($description) > 512) {
                    $description = mb_substr($description, 0, 512 - strlen(' [...]')) . ' [...]';
                }

                $xml .= "\t\t<FaWiersz>" . PHP_EOL;
                $xml .= "\t\t\t<NrWierszaFa>" . $itemId . "</NrWierszaFa>" . PHP_EOL;
                $xml .= "\t\t\t<P_7>" . $description . "</P_7>" . PHP_EOL;
/*
                if (!empty($refInvoiceContent[$itemId]['tariffid'])) {
                    $xml .= "\t\t\t<Indeks>" . $refInvoiceContent[$itemId]['tariffid'] . "</Indeks>" . PHP_EOL;
                }
*/
                if (!empty($refInvoiceContent[$itemId]['prodid'])) {
                    $xml .= "\t\t\t<PKWiU>" . $refInvoiceContent[$itemId]['prodid'] . "</PKWiU>" . PHP_EOL;
                }
                if (!empty($position['content'])) {
                    $xml .= "\t\t\t<P_8A>" . $refInvoiceContent[$itemId]['content'] . "</P_8A>" . PHP_EOL;
                }

                $xml .= "\t\t\t<P_8B>" . $this->smartFormatNumber($refInvoiceContent[$itemId]['count']) . "</P_8B>" . PHP_EOL;
                if (empty($invoice['netflag'])) {
                    $xml .= "\t\t\t<P_9B>" . $this->smartFormatNumber($refInvoiceContent[$itemId]['grossprice']) . "</P_9B>" . PHP_EOL;
                } else {
                    $xml .= "\t\t\t<P_9A>" . $this->smartFormatNumber($refInvoiceContent[$itemId]['netprice']) . "</P_9A>" . PHP_EOL;
                }
                if (empty($invoice['netflag'])) {
                    if (!empty($invoice['ksefxmladdallvalues'])) {
                        $xml .= "\t\t\t<P_11>" . sprintf('%.2f', $refInvoiceContent[$itemId]['totalbase']) . "</P_11>" . PHP_EOL;
                    }
                    $xml .= "\t\t\t<P_11A>" . sprintf('%.2f', $refInvoiceContent[$itemId]['total']) . "</P_11A>" . PHP_EOL;
                } else {
                    $xml .= "\t\t\t<P_11>" . sprintf('%.2f', $refInvoiceContent[$itemId]['totalbase']) . "</P_11>" . PHP_EOL;
                    if (!empty($invoice['ksefxmladdallvalues'])) {
                        $xml .= "\t\t\t<P_11A>" . sprintf('%.2f', $refInvoiceContent[$itemId]['total']) . "</P_11A>" . PHP_EOL;
                    }
                }
                $xml .= "\t\t\t<P_11Vat>" . sprintf('%.2f', $refInvoiceContent[$itemId]['totaltax']) . "</P_11Vat>" . PHP_EOL;

                $refInvoiceTax = $this->taxes[$refInvoiceContent[$itemId]['taxid']];
                if (empty($refInvoiceTax['reversecharge'])) {
                    if ($refInvoiceTax['value'] > 0) {
                        $refInvoiceTaxRate = round($refInvoiceTax['value']);
                    } elseif (empty($refInvoiceTax['taxed'])) {
                        if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                            $refInvoiceTaxRate = 'np I';
                        } elseif ($ue) {
                            $refInvoiceTaxRate = 'np II';
                        } else {
                            $refInvoiceTaxRate = 'zw';
                        }
                    } else {
                        if ($ue) {
                            $refInvoiceTaxRate = '0 WDT';
                        } elseif ($foreign) {
                            $refInvoiceTaxRate = '0 EX';
                        } else {
                            $refInvoiceTaxRate = '0 KR';
                        }
                    }
                } else {
                    if (empty($refInvoiceTax['taxed'])) {
                        if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                            $refInvoiceTaxRate = 'np I';
                        } elseif ($ue) {
                            $refInvoiceTaxRate = 'np II';
                        } else {
                            $refInvoiceTaxRate = 'oo';
                        }
                    } else {
                        if ($ue) {
                            $refInvoiceTaxRate = '0 WDT';
                        } elseif ($foreign) {
                            $refInvoiceTaxRate = '0 EX';
                        } else {
                            $refInvoiceTaxRate = 'oo';
                        }
                    }
                }
                $xml .= "\t\t\t<P_12>" . $refInvoiceTaxRate . "</P_12>" . PHP_EOL;

                if (!empty($refInvoiceContent[$itemId]['taxcategory'])) {
                    $xml .= "\t\t\t<GTU>GTU_" . sprintf('%02d', $refInvoiceContent[$itemId]['taxcategory']) . "</GTU>" . PHP_EOL;
                }

                if ($currency != $this->defaultCurrency) {
                    $xml .= "\t\t\t<KursWaluty>" . $this->smartFormatNumber($currencyValue) . "</KursWaluty>" . PHP_EOL;
                }

                $xml .= "\t\t\t<StanPrzed>1</StanPrzed>" . PHP_EOL;
                $xml .= "\t\t</FaWiersz>" . PHP_EOL;
            }

            $description = htmlspecialchars($position['description']);
            if (mb_strlen($description) > 512) {
                $description = mb_substr($description, 0, 512 - strlen(' [...]')) . ' [...]';
            }

            $xml .= "\t\t<FaWiersz>" . PHP_EOL;
            $xml .= "\t\t\t<NrWierszaFa>" . $position['itemid'] . "</NrWierszaFa>" . PHP_EOL;
            $xml .= "\t\t\t<P_7>" . $description . "</P_7>" . PHP_EOL;
/*
            if (!empty($position['tariffid'])) {
                $xml .= "\t\t\t<Indeks>" . $position['tariffid'] . "</Indeks>" . PHP_EOL;
            }
*/
            if (!empty($position['prodid'])) {
                $xml .= "\t\t\t<PKWiU>" . $position['prodid'] . "</PKWiU>" . PHP_EOL;
            }
            if (!empty($position['content'])) {
                $xml .= "\t\t\t<P_8A>" . $position['content'] . "</P_8A>" . PHP_EOL;
            }

            $xml .= "\t\t\t<P_8B>" . $this->smartFormatNumber($position['count']) . "</P_8B>" . PHP_EOL;
            if (empty($invoice['netflag'])) {
                $xml .= "\t\t\t<P_9B>" . $this->smartFormatNumber($position['grossprice']) . "</P_9B>" . PHP_EOL;
            } else {
                $xml .= "\t\t\t<P_9A>" . $this->smartFormatNumber($position['netprice']) . "</P_9A>" . PHP_EOL;
            }
            if (empty($invoice['netflag'])) {
                if (!empty($invoice['ksefxmladdallvalues'])) {
                    $xml .= "\t\t\t<P_11>" . sprintf('%.2f', $position['totalbase']) . "</P_11>" . PHP_EOL;
                }
                $xml .= "\t\t\t<P_11A>" . sprintf('%.2f', $position['total']) . "</P_11A>" . PHP_EOL;
            } else {
                $xml .= "\t\t\t<P_11>" . sprintf('%.2f', $position['totalbase']) . "</P_11>" . PHP_EOL;
                if (!empty($invoice['ksefxmladdallvalues'])) {
                    $xml .= "\t\t\t<P_11A>" . sprintf('%.2f', $position['total']) . "</P_11A>" . PHP_EOL;
                }
            }
            $xml .= "\t\t\t<P_11Vat>" . sprintf('%.2f', $position['totaltax']) . "</P_11Vat>" . PHP_EOL;

            $tax = $this->taxes[$position['taxid']];
            if (empty($tax['reversecharge'])) {
                if ($tax['value'] > 0) {
                    $taxRate = round($tax['value']);
                } elseif (empty($tax['taxed'])) {
                    if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                        $taxRate = 'np I';
                    } elseif ($ue) {
                        $taxRate = 'np II';
                    } else {
                        $taxRate = 'zw';
                    }
                } else {
                    if ($ue) {
                        $taxRate = '0 WDT';
                    } elseif ($foreign) {
                        $taxRate = '0 EX';
                    } else {
                        $taxRate = '0 KR';
                    }
                }
            } else {
                if (empty($tax['taxed'])) {
                    if ($foreign || $ue && $invoice['customertype'] == CTYPES_PRIVATE) {
                        $taxRate = 'np I';
                    } elseif ($ue) {
                        $taxRate = 'np II';
                    } else {
                        $taxRate = 'oo';
                    }
                } else {
                    if ($ue) {
                        $taxRate = '0 WDT';
                    } elseif ($foreign) {
                        $taxRate = '0 EX';
                    } else {
                        $taxRate = 'oo';
                    }
                }
            }
            $xml .= "\t\t\t<P_12>" . $taxRate . "</P_12>" . PHP_EOL;

            if (!empty($position['taxcategory'])) {
                $xml .= "\t\t\t<GTU>GTU_" . sprintf('%02d', $position['taxcategory']) . "</GTU>" . PHP_EOL;
            }

            if ($currency != $this->defaultCurrency) {
                $xml .= "\t\t\t<KursWaluty>" . $this->smartFormatNumber($currencyValue) . "</KursWaluty>" . PHP_EOL;
            }
            $xml .= "\t\t</FaWiersz>" . PHP_EOL;
        }

        if (!empty($invoice['ksefshowbalancesummary'])) {
            if ($invoice['type'] == DOC_CNOTE) {
                $total = $diffTotal;
            } else {
                $total = $invoice['total'];
            }

            //$balance = $invoice['customerbalance'];
            $balance = $this->lms->getCustomerBalance(
                $invoice['customerid'],
                [
                    'totime' => $invoice['cdate'] + 1,
                    'docid' => $invoice['id'],
                ]
            );
            $beforeBalance = $balance + $total;

            $xml .= "\t\t<Rozliczenie>" . PHP_EOL;
            if (!empty($balance)) {
                if ($beforeBalance < 0) {
                    $xml .= "\t\t\t<Obciazenia>" . PHP_EOL;
                    $xml .= "\t\t\t\t<Kwota>" . sprintf('%.2f', abs($beforeBalance)) . "</Kwota>" . PHP_EOL;
                    $xml .= "\t\t\t\t<Powod>dotychczasowa niedopłata</Powod>" . PHP_EOL;
                    $xml .= "\t\t\t</Obciazenia>" . PHP_EOL;
                    $xml .= "\t\t\t<SumaObciazen>" . sprintf('%.2f', abs($beforeBalance)) . "</SumaObciazen>" . PHP_EOL;
                } else {
                    $xml .= "\t\t\t<Odliczenia>" . PHP_EOL;
                    $xml .= "\t\t\t\t<Kwota>" . sprintf('%.2f', $beforeBalance) . "</Kwota>" . PHP_EOL;
                    $xml .= "\t\t\t\t<Powod>dotychczasowa nadpłata</Powod>" . PHP_EOL;
                    $xml .= "\t\t\t</Odliczenia>" . PHP_EOL;
                    $xml .= "\t\t\t<SumaOdliczen>" . sprintf('%.2f', abs($beforeBalance)) . "</SumaOdliczen>" . PHP_EOL;
                }
                if ($balance >= 0) {
                    $xml .= "\t\t\t<DoRozliczenia>" . sprintf('%.2f', $balance) . "</DoRozliczenia>" . PHP_EOL;
                } else {
                    $xml .= "\t\t\t<DoZaplaty>" . sprintf('%.2f', abs($balance)) . "</DoZaplaty>" . PHP_EOL;
                }
            }
            $xml .= "\t\t</Rozliczenie>" . PHP_EOL;
        }

        $xml .= "\t\t<Platnosc>" . PHP_EOL;
        $xml .= "\t\t\t<TerminPlatnosci>" . PHP_EOL;
        $xml .= "\t\t\t\t<Termin>" . date('Y-m-d', $invoice['pdate']) . "</Termin>" . PHP_EOL;
/*
        if ($currency != $this->defaultCurrency) {
            $total = $invoice['type'] == DOC_CNOTE ? $diffTotal : $invoice['total'];
            if ($total >= 0) {
                $xml .= "\t\t\t\t<TerminOpis>Do zapłaty " . moneyf($total * $currencyValue) . ';'
                    . ' cena umowna ' . moneyf($total, $currency)
                    . ' po kursie ' . $this->smartFormatNumber($currencyValue)
                    . "</TerminOpis>" . PHP_EOL;
            } else {
                $xml .= "\t\t\t\t<TerminOpis>Do zwrotu " . moneyf(abs($total) * $currencyValue) . ';'
                    . ' cena umowna ' . moneyf(abs($total), $currency)
                    . ' po kursie ' . $this->smartFormatNumber($currencyValue)
                    . "</TerminOpis>" . PHP_EOL;
            }
        }
*/
        $xml .= "\t\t\t</TerminPlatnosci>" . PHP_EOL;
        if (!isset($this->payTypes[$invoice['paytype']]) || !is_int($this->payTypes[$invoice['paytype']])) {
            $xml .= "\t\t\t<PlatnoscInna>1</PlatnoscInna>" . PHP_EOL;
            $xml .= "\t\t\t<OpisPlatnosci>" . ($this->payTypes[$invoice['paytype']] ?? 'inna') . "</OpisPlatnosci>" . PHP_EOL;
        } else {
            $xml .= "\t\t\t<FormaPlatnosci>" . $this->payTypes[$invoice['paytype']] . "</FormaPlatnosci>" . PHP_EOL;
        }

        $bank = null;
        if ((!$this->showOnlyAlternativeAccounts || empty($invoice['bankaccounts'])) && !empty($invoice['account'])) {
            $accounts = array(bankaccount($invoice['customerid'], $invoice['account'], $invoice['export']));
            if (!empty($invoice['division_bank'])) {
                $bank = $invoice['division_bank'];
            }
        } else {
            $accounts = array();
        }
        if ($this->showAllAccounts || $this->showOnlyAlternativeAccounts) {
            $accounts = array_merge($accounts, $invoice['bankaccounts']);
            if (!empty($invoice['bankaccounts'])) {
                $bank = null;
            }
        }
        foreach ($accounts as $account) {
            $xml .= "\t\t\t<RachunekBankowy>" . PHP_EOL;
            //$xml .= "\t\t\t\t<NrRB>". format_bankaccount($account, $invoice['export']) . "</NrRB>" . PHP_EOL;
            $xml .= "\t\t\t\t<NrRB>". $account . "</NrRB>" . PHP_EOL;
            if (isset($bank)) {
                $xml .= "\t\t\t\t<NazwaBanku>" . htmlspecialchars($bank) . "</NazwaBanku>" . PHP_EOL;
            }
            $xml .= "\t\t\t</RachunekBankowy>" . PHP_EOL;
        }
        unset($account);

        $xml .= "\t\t</Platnosc>" . PHP_EOL;

        $xml .= "\t</Fa>" . PHP_EOL;

        $footerXml = '';

        if (!empty($invoice['division_footer'])) {
            $tmp = $invoice['division_footer'];

            $tmp = str_replace(
                array(
                    '%bankaccount',
                    '%bankname',
                    '%extid',
                ),
                array(
                    implode("\n", $accounts),
                    $invoice['div_bank'] ?? '',
                    $invoice['extid'] ?? '-',
                ),
                $tmp
            );

            $tmp = trim(htmlspecialchars(\Utils::removeHtml($tmp)));
            if (strlen($tmp)) {
                $footerXml .= "\t\t<Informacje>" . PHP_EOL;
                $footerXml .= "\t\t\t<StopkaFaktury>" . $tmp . "</StopkaFaktury>" . PHP_EOL;
                $footerXml .= "\t\t</Informacje>" . PHP_EOL;
            }
        }

        $registryXml = '';
        if (!empty($division['rbe']) && preg_match('/^\d{10}$/', $division['rbe'])) {
            $registryXml .= "\t\t\t<KRS>" . $division['rbe'] . "</KRS>" . PHP_EOL;
        }
        if (!empty($division['regon'])) {
            $registryXml .= "\t\t\t<REGON>" . $division['regon'] . "</REGON>" . PHP_EOL;
        }

        if (!empty($registryXml)) {
            $footerXml .= "\t\t<Rejestry>" . PHP_EOL;
            $footerXml .= $registryXml;
            $footerXml .= "\t\t</Rejestry>" . PHP_EOL;
        }

        if (!empty($footerXml)) {
            $xml .= "\t<Stopka>" . PHP_EOL;
            $xml .= $footerXml;
            $xml .= "\t</Stopka>" . PHP_EOL;
        }

        $xml .= "</Faktura>" . PHP_EOL;

        return $xml;
    }

    private function zipEntryOverheadBytes(string $filename): int
    {
        // Przybliżony narzut ZIP per entry (local header + central dir + name).
        return 160 + strlen($filename);
    }

    /**
     * Buduje ZIP z listy plików XML. Zwraca [zipBinary, zipBytes].
     */
    public function makeZipBinaryFromFiles(string $ten, array $files, int $idx, ?string $debugZipDir = null): array
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Brak klasy ZipArchive (ext-zip). Zainstaluj/aktywuj ext-zip.');
        }

        $tmpBase = tempnam(sys_get_temp_dir(), 'ksef_zip_');
        if ($tmpBase === false) {
            throw new \RuntimeException('Nie udało się utworzyć pliku tymczasowego dla ZIP.');
        }

        $zipPath = $tmpBase . '.zip';
        @unlink($tmpBase);

        $za = new \ZipArchive();
        if ($za->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Nie udało się otworzyć ZIP do zapisu: {$zipPath}");
        }

        foreach ($files as $p) {
            $za->addFromString($p['name'], $p['xml']);
        }

        $za->close();

        $bytes = filesize($zipPath);
        if ($bytes === false) {
            @unlink($zipPath);
            throw new \RuntimeException("Nie udało się ustalić rozmiaru ZIP: {$zipPath}");
        }

        $bin = file_get_contents($zipPath);
        if ($bin === false || $bin === '') {
            @unlink($zipPath);
            throw new \RuntimeException("Nie udało się wczytać wygenerowanego ZIP: {$zipPath}");
        }

        if ($debugZipDir) {
            @mkdir($debugZipDir, 0775, true);
            $dst = rtrim($debugZipDir, '/') . "/batch-{$ten}-{$idx}.zip";
            file_put_contents($dst, $bin);
        }

        @unlink($zipPath);

        return [$bin, (int)$bytes];
    }

    /**
     * Inteligentne budowanie paczek ZIP <= $maxZipBytes.
     *
     * Etap A: szybkie grupowanie po sumie rozmiarów XML (bez budowania ZIP).
     * Etap B: budowanie ZIP tylko raz na paczkę.
     * Etap C: jeśli ZIP przekroczy limit -> przycięcie paczki przez wyszukiwanie binarne.
     *
     * Zwraca:
     * [
     *   ['zip' => (string), 'files' => [paths...], 'zip_bytes' => int, 'index' => int],
     *   ...
     * ]
     */
    public function buildZipPackagesFromXmlDocuments(string $ten, array $xmlDocuments, int $maxZipBytes, ?string $debugZipDir = null): array
    {
        if ($maxZipBytes < 1024 * 1024) {
            throw new \RuntimeException('maxZipBytes jest podejrzanie mały (ustaw co najmniej kilka MB).');
        }

        // Bufor bezpieczeństwa na metadane ZIP / gorszą kompresję.
        $zipSafetyMargin = (int) min(8 * 1024 * 1024, max(512 * 1024, $maxZipBytes * 0.05)); // 5% lub max 8MB, min 512KB

        // --- Etap A: wstępne grupowanie O(n) bez ZIP
        $preGroups = [];
        $cur = [];
        $curEstimate = 0;

        foreach ($xmlDocuments as $index => $xmlDocument) {
            $xmlName = 'document-' . ($index + 1) . '.xml';
            $xmlSize = strlen($xmlDocument);

            $est = strlen($xmlDocument) + $this->zipEntryOverheadBytes($xmlName);

            if (empty($cur)) {
                $cur[] = [
                    'xml' => $xmlDocument,
                    'size' => $xmlSize,
                    'name' => $xmlName,
                ];
                $curEstimate = $est;
                continue;
            }

            if (($curEstimate + $est) <= ($maxZipBytes - $zipSafetyMargin)) {
                $cur[] = [
                    'xml' => $xmlDocument,
                    'size' => $xmlSize,
                    'name' => $xmlName,
                ];
                $curEstimate += $est;
            } else {
                $preGroups[] = $cur;
                $cur = [
                    [
                        'xml' => $xmlDocument,
                        'size' => $xmlSize,
                        'name' => $xmlName,
                    ]
                ];
                $curEstimate = $est;
            }
        }
        if (!empty($cur)) {
            $preGroups[] = $cur;
        }

        // --- Etap B/C: buduj ZIP per grupa + binsearch jeśli przekracza limit
        $packages = [];
        $idx = 1;

        for ($g = 0; $g < count($preGroups); $g++) {
            $group = $preGroups[$g];

            [$zipBin, $zipBytes] = $this->makeZipBinaryFromFiles($ten, $group, $idx, $debugZipDir);

            if ($zipBytes <= $maxZipBytes) {
                $packages[] = [
                    'zip'       => $zipBin,
                    'documents' => $group,
                    'zip_bytes' => $zipBytes,
                    'index'     => $idx,
                ];
                $idx++;
                continue;
            }

            // sanity: pojedynczy plik przekracza limit
            if (count($group) === 1) {
                throw new \RuntimeException(
                    "Pojedynczy XML po spakowaniu przekracza limit paczki: {$group[0]} (zipBytes={$zipBytes}, limit={$maxZipBytes})"
                );
            }

            // Binsearch: największy prefix, który mieści się w limicie
            $lo = 1;
            $hi = count($group);

            $bestBin = null;
            $bestBytes = null;
            $bestCount = 0;

            while ($lo <= $hi) {
                $mid = intdiv($lo + $hi, 2);
                [$tryBin, $tryBytes] = $this->makeZipBinaryFromFiles($ten, array_slice($group, 0, $mid), $idx, $debugZipDir);

                if ($tryBytes <= $maxZipBytes) {
                    $bestBin = $tryBin;
                    $bestBytes = $tryBytes;
                    $bestCount = $mid;
                    $lo = $mid + 1;
                } else {
                    $hi = $mid - 1;
                }
            }

            if ($bestCount <= 0) {
                throw new \RuntimeException('Nie udało się dopasować paczki ZIP do limitu (nieoczekiwane).');
            }

            $bestDocuments = array_slice($group, 0, $bestCount);
            $packages[] = [
                'zip'       => $bestBin,
                'documents'     => $bestDocuments,
                'zip_bytes' => (int)$bestBytes,
                'index'     => $idx,
            ];
            $idx++;

            // Resztę dorzuć jako kolejne grupy (z szybkim cięciem jak w Etapie A)
            $remaining = array_slice($group, $bestCount);
            if ($remaining) {
                $remDocuments = [];
                foreach ($remaining as $rd) {
                    $remDocuments[] = $rd;
                }

                $cur2 = [];
                $curEstimate2 = 0;
                foreach ($remDocuments as $rd) {
                    $est2 = $rd['size'] + $this->zipEntryOverheadBytes($rd['name']);
                    if (empty($cur2)) {
                        $cur2 = [$rd];
                        $curEstimate2 = $est2;
                        continue;
                    }
                    if (($curEstimate2 + $est2) <= ($maxZipBytes - $zipSafetyMargin)) {
                        $cur2[] = $rd;
                        $curEstimate2 += $est2;
                    } else {
                        $preGroups[] = $cur2;
                        $cur2 = [$rd];
                        $curEstimate2 = $est2;
                    }
                }
                if ($cur2) {
                    $preGroups[] = $cur2;
                }
            }
        }

        return $packages;
    }

    public static function detectCertificateFormat($certPath, $certPass)
    {
        $content = file_get_contents($certPath);

        if (preg_match(
            '/-----BEGIN (CERTIFICATE|PRIVATE KEY|RSA PRIVATE KEY|EC PRIVATE KEY)-----/',
            $content
        ) && @openssl_x509_read($content) !== false) {
            return self::CERTIFICATE_FORMAT_PEM;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($certPath);

        if (!in_array($mime, [
            'application/x-pkcs12',
            'application/pkcs12',
            'application/octet-stream',
        ], true)) {
            return self::CERTIFICATE_FORMAT_UNKNOWN;
        }

        if (empty($certPass)) {
            return self::CERTIFICATE_FORMAT_UNKNOWN;
        }

        $certs = null;
        if (!openssl_pkcs12_read(file_get_contents($certPath), $certs, $certPass)) {
            return self::CERTIFICATE_FORMAT_UNKNOWN;
        }

        return self::CERTIFICATE_FORMAT_PKCS12;
    }

    /** ECDSA sign (SHA-256) -> DER signature bytes (ASN.1 DER SEQUENCE of r,s) */
    private static function ecdsaSignDerSha256(string $rawDataToSign, \OpenSSLAsymmetricKey $privateKey): string
    {
        $der = '';
        if (!openssl_sign($rawDataToSign, $der, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException("openssl_sign() failed: " . (openssl_error_string() ?: 'unknown error'));
        }
        return $der;
    }

    /**
     * Parse DER ECDSA signature (SEQUENCE { INTEGER r; INTEGER s })
     * Returns [rBytes, sBytes] as unsigned big-endian (variable length, no leading sign byte).
     */
    private static function derEcdsaToRS(string $derSig): array
    {
        $i = 0;

        $readByte = function () use (&$derSig, &$i): int {
            if ($i >= strlen($derSig)) {
                throw new \RuntimeException("DER parse: unexpected EOF");
            }
            return ord($derSig[$i++]);
        };

        $readLen = function () use ($readByte): int {
            $len = $readByte();
            if (($len & 0x80) === 0) {
                return $len;
            }
            $num = $len & 0x7F;
            if ($num === 0 || $num > 4) {
                throw new \RuntimeException("DER parse: invalid length");
            }
            $val = 0;
            for ($k = 0; $k < $num; $k++) {
                $val = ($val << 8) | $readByte();
            }
            return $val;
        };

        $expectTag = function (int $tag) use ($readByte): void {
            $t = $readByte();
            if ($t !== $tag) {
                throw new \RuntimeException(sprintf("DER parse: expected tag 0x%02X, got 0x%02X", $tag, $t));
            }
        };

        // SEQUENCE
        $expectTag(0x30);
        $seqLen = $readLen();
        if ($seqLen > (strlen($derSig) - $i)) {
            throw new \RuntimeException("DER parse: sequence length out of range");
        }

        // INTEGER r
        $expectTag(0x02);
        $rLen = $readLen();
        $r = substr($derSig, $i, $rLen);
        $i += $rLen;

        // INTEGER s
        $expectTag(0x02);
        $sLen = $readLen();
        $s = substr($derSig, $i, $sLen);
        $i += $sLen;

        // Drop possible leading 0x00 that forces a positive INTEGER
        $r = ltrim($r, "\x00");
        $s = ltrim($s, "\x00");

        if ($r === '' || $s === '') {
            throw new \RuntimeException("DER parse: empty r or s");
        }

        return [$r, $s];
    }

    /** DER -> IEEE P1363 fixed field concat (R||S). For P-256 => 32+32 bytes. */
    private static function derEcdsaToP1363(string $derSig, int $fieldBytes = 32): string
    {
        [$r, $s] = self::derEcdsaToRS($derSig);

        if (strlen($r) > $fieldBytes || strlen($s) > $fieldBytes) {
            throw new \RuntimeException("r or s longer than {$fieldBytes} bytes; wrong curve?");
        }

        $rFixed = str_pad($r, $fieldBytes, "\x00", STR_PAD_LEFT);
        $sFixed = str_pad($s, $fieldBytes, "\x00", STR_PAD_LEFT);

        return $rFixed . $sFixed; // 64 bytes for P-256
    }

    public static function getCertificateQrCodeUrl(array $params): string
    {
        static $certs = [];

        $divisionId = $params['divisionid'];

        if (!isset($certs[$divisionId])) {
            $certFile = self::getCertificatePath(self::CERTIFICATE_TYPE_OFFLINE);
            if (empty($certFile)) {
                $certFile = self::getCertificatePath();
                $certFile = preg_replace('/\.[^.]+$/', '', $certFile);
                $certFile .= '-offline.pem';
            }

            $certPassword = self::getCertificatePassword(self::CERTIFICATE_TYPE_OFFLINE);

            if (!is_readable($certFile)) {
                return '';
            }

            $cert = file_get_contents($certFile);

            $privKey = openssl_pkey_get_private($cert, empty($certPassword) ? null : $certPassword);
            if ($privKey === false) {
                throw new \RuntimeException("openssl_pkey_get_private() failed: " . (openssl_error_string() ?: 'unknown error'));
            }

            $privKeyDetails = openssl_pkey_get_details($privKey);
            if (!$privKeyDetails || ($privKeyDetails['type'] ?? null) !== OPENSSL_KEYTYPE_EC) {
                throw new \RuntimeException("Private key is not EC (ECDSA).");
            }

            $pubKey = openssl_x509_read($cert);
            if ($pubKey === false) {
                throw new \RuntimeException("openssl_x509_read() failed: " . (openssl_error_string() ?: 'unknown error'));
            }

            $pubKeyDetails = openssl_x509_parse($pubKey);
            if (!$pubKeyDetails) {
                throw new \RuntimeException("openssl_x509_parse() failed: " . (openssl_error_string() ?: 'unknown error'));
            }

            $certs[$divisionId] = [
                'serialNumber' => $pubKeyDetails['serialNumberHex'],
                'privKey' => $privKey,
            ];
        }

        extract($certs[$divisionId]);

        $ten = preg_replace('/[^0-9]/', '', $params['ten']);

        if (isset($params['environment'])) {
            switch ($params['environment']) {
                case self::ENVIRONMENT_PROD:
                    $url = 'qr.ksef.mf.gov.pl/certificate/Nip';
                    break;
                case self::ENVIRONMENT_DEMO:
                    $url = 'qr-demo.ksef.mf.gov.pl/certificate/Nip';
                    break;
                default:
                    $url = 'qr-test.ksef.mf.gov.pl/certificate/Nip';
                    break;
            }
        } else {
            $url = 'qr-test.ksef.mf.gov.pl/certificate/Nip';
        }

        $url .= '/' . $ten . '/' . $ten
            . '/' . $serialNumber
            . '/' . self::base64Url($params['hash']);

        $signature = self::ecdsaSignDerSha256($url, $privKey);

        // IEEE P1363 (R||S) formatted signature
        $p1363 = self::derEcdsaToP1363($signature, 32);

        return 'https://' . $url . '/' . self::base64Url(base64_encode($p1363));
    }

    public static function downloadUpoFile($invoiceStatus)
    {
        if (!self::ensureUpoStorageDirectory()) {
            return false;
        }

        $upoDownloadUrl = $invoiceStatus->upoDownloadUrl ?? null;
        if (!is_string($upoDownloadUrl) || $upoDownloadUrl === '') {
            return 'No UPO download URL for KSeF invoice \'' . $invoiceStatus->ksefNumber . '\'!';
        }

        $upoContent = @file_get_contents($upoDownloadUrl);
        if ($upoContent === false || $upoContent === '') {
            return 'Couldn\'t download UPO file for KSeF invoice  \'' . $invoiceStatus->ksefNumber . '\'!';
        }

        return self::saveUpoContent($invoiceStatus->ksefNumber, $upoContent);
    }

    public static function saveUpoContent($ksefNumber, $upoContent)
    {
        try {
            KsefNumber::from($ksefNumber);
        } catch (\Throwable $e) {
            return 'Invalid KSeF invoice number.';
        }

        if (!is_string($upoContent) || $upoContent === '') {
            return 'Empty UPO file content for KSeF invoice \'' . $ksefNumber . '\'!';
        }

        if (!self::ensureUpoStorageDirectory()) {
            return false;
        }

        [$ten, $date] = explode('-', $ksefNumber);

        $upoDirectory = self::KSEF_UPO_DIR;
        foreach ([$ten, $date] as $directoryName) {
            $upoDirectory .= DIRECTORY_SEPARATOR . $directoryName;
            if (!is_dir($upoDirectory)) {
                mkdir($upoDirectory);
                @chmod($upoDirectory, fileperms(self::KSEF_UPO_DIR) & 0xfff);
                @chown($upoDirectory, fileowner(self::KSEF_UPO_DIR));
                @chgrp($upoDirectory, filegroup(self::KSEF_UPO_DIR));
            }
        }

        $upoFile = $upoDirectory . DIRECTORY_SEPARATOR . $ksefNumber . '.xml';
        if (file_put_contents($upoFile, $upoContent) !== false) {
            @chmod(
                $upoFile,
                fileperms(self::KSEF_UPO_DIR) & ~02111
            );
            @chown($upoFile, fileowner(self::KSEF_UPO_DIR));
            @chgrp($upoFile, filegroup(self::KSEF_UPO_DIR));
        } else {
            return 'Couldn\'t write UPO file for KSeF invoice \'' . $ksefNumber . '\'!';
        }

        return true;
    }

    private static function ensureUpoStorageDirectory()
    {
        if (!is_dir(self::KSEF_UPO_DIR)) {
            $permissions = is_dir(STORAGE_DIR) ? fileperms(STORAGE_DIR) & 0xfff : 0775;
            @mkdir(self::KSEF_UPO_DIR, $permissions, true);

            if (is_dir(STORAGE_DIR)) {
                $ksefDir = dirname(self::KSEF_UPO_DIR);
                @chmod($ksefDir, $permissions);
                @chmod(self::KSEF_UPO_DIR, $permissions);
                @chown($ksefDir, fileowner(STORAGE_DIR));
                @chown(self::KSEF_UPO_DIR, fileowner(STORAGE_DIR));
                @chgrp($ksefDir, filegroup(STORAGE_DIR));
                @chgrp(self::KSEF_UPO_DIR, filegroup(STORAGE_DIR));
            }
        }

        self::$upoStorage = is_dir(self::KSEF_UPO_DIR)
            && is_readable(self::KSEF_UPO_DIR)
            && is_writable(self::KSEF_UPO_DIR);

        return self::$upoStorage;
    }

    private static function getUpoFilePath($ksefNumber)
    {
        if (!isset(self::$upoStorage)) {
            self::$upoStorage = is_dir(self::KSEF_UPO_DIR) && is_readable(self::KSEF_UPO_DIR);
        }

        if (!self::$upoStorage) {
            return false;
        }

        [$ten, $date] = explode('-', $ksefNumber);

        return self::KSEF_UPO_DIR . DIRECTORY_SEPARATOR . $ten
            . DIRECTORY_SEPARATOR . $date
            . DIRECTORY_SEPARATOR . $ksefNumber . '.xml';
    }

    public static function upoFileExists($ksefNumber)
    {
        $upoFile = self::getUpoFilePath($ksefNumber);

        if (empty($upoFile)) {
            return false;
        }

        return is_file($upoFile) && is_readable($upoFile);
    }

    public static function getUpoFile($ksefNumber)
    {
        $upoFile = self::getUpoFilePath($ksefNumber);

        if (empty($upoFile)) {
            return false;
        }

        return file_get_contents($upoFile);
    }

    private static function getInvoiceFilePath($ten, $ksefNumber)
    {
        if (!isset(self::$invoiceStorage)) {
            self::$invoiceStorage = is_dir(self::KSEF_INVOICE_DIR) && is_readable(self::KSEF_INVOICE_DIR);
        }

        if (!self::$invoiceStorage) {
            return false;
        }

        [, $date] = explode('-', $ksefNumber);

        return self::KSEF_INVOICE_DIR . DIRECTORY_SEPARATOR . $ten
            . DIRECTORY_SEPARATOR . $date
            . DIRECTORY_SEPARATOR . $ksefNumber . '.xml';
    }

    public static function invoiceFileExists($ten, $ksefNumber)
    {
        $invoiceFile = self::getInvoiceFilePath($ten, $ksefNumber);

        if (empty($invoiceFile)) {
            return false;
        }

        return is_file($invoiceFile) && is_readable($invoiceFile);
    }

    public static function getInvoiceFile($ten, $ksefNumber)
    {
        $invoiceFile = self::getInvoiceFilePath($ten, $ksefNumber);

        if (empty($invoiceFile)) {
            return false;
        }

        return file_get_contents($invoiceFile);
    }

    public static function loadInvoiceFile($ten, $ksefNumber)
    {
        $invoiceContent = self::getInvoiceFile($ten, $ksefNumber);

        if (empty($invoiceContent)) {
            return false;
        }

        $xml = simplexml_load_string($invoiceContent);
        if ($xml === false) {
            return false;
        } else {
            if (empty($xml) || empty($xml->Faktura)) {
                $nameSpaces = $xml->getNamespaces(true);
                if (!empty($nameSpaces)) {
                    $nameSpace = reset($nameSpaces);
                    $xml = $xml->children($nameSpace);
                }
            }
        }

        return $xml;
    }

    public static function saveInvoice($ten, $fileName, $content)
    {
        if (!isset(self::$invoiceStorage)) {
            self::$invoiceStorage = is_dir(self::KSEF_INVOICE_DIR) && is_readable(self::KSEF_INVOICE_DIR);
        }

        if (!self::$invoiceStorage) {
            return false;
        }

        [, $date] = explode('-', $fileName);

        $ksefInvoiceTenDir = self::KSEF_INVOICE_DIR . DIRECTORY_SEPARATOR . $ten;
        if (!is_dir($ksefInvoiceTenDir)) {
            mkdir($ksefInvoiceTenDir);
            @chmod(
                $ksefInvoiceTenDir,
                fileperms(self::KSEF_INVOICE_DIR) & 0xfff
            );
            @chown($ksefInvoiceTenDir, fileowner(self::KSEF_INVOICE_DIR));
            @chgrp($ksefInvoiceTenDir, filegroup(self::KSEF_INVOICE_DIR));
        }

        $ksefInvoiceTenDateDir = $ksefInvoiceTenDir . DIRECTORY_SEPARATOR . $date;
        if (!is_dir($ksefInvoiceTenDateDir)) {
            mkdir($ksefInvoiceTenDateDir);
            @chmod(
                $ksefInvoiceTenDateDir,
                fileperms(self::KSEF_INVOICE_DIR) & 0xfff
            );
            @chown($ksefInvoiceTenDateDir, fileowner(self::KSEF_INVOICE_DIR));
            @chgrp($ksefInvoiceTenDateDir, filegroup(self::KSEF_INVOICE_DIR));
        }

        $filePath = $ksefInvoiceTenDateDir . DIRECTORY_SEPARATOR . $fileName;
        $res = file_put_contents($filePath, $content);
        if ($res === false) {
            return false;
        }
        self::$savedInvoices[] = $filePath;

        $xml = simplexml_load_string($content);
        if ($xml === false) {
            return false;
        }

        if (empty($xml) || empty($xml->Faktura)) {
            $nameSpaces = $xml->getNamespaces(true);
            if (empty($nameSpaces)) {
                return false;
            }
            $nameSpace = reset($nameSpaces);
            $xml = $xml->children($nameSpace);
        }

        return $xml;
    }

    public static function rollbackInvoiceSaves()
    {
        if (empty(self::$savedInvoices)) {
            return;
        }

        foreach (self::$savedInvoices as $filePath) {
            @unlink($filePath);
        }

        self::$savedInvoices = [];
    }

    public static function identifierType($identifierType)
    {
        return self::$identifierTypes[$identifierType] ?? null;
    }

    public static function invoicingMode($invoicingMode)
    {
        return self::$invoicingModes[$invoicingMode] ?? null;
    }

    public static function invoiceType($invoiceType)
    {
        return self::$invoiceTypes[$invoiceType] ?? null;
    }

    public static function payTypeName($payType)
    {
        if (empty(self::$ksefPayTypes)) {
            self::$ksefPayTypes = [
                0 => 'Inna',
                1 => 'Gotówka',
                2 => 'Karta',
                3 => 'Bon',
                4 => 'Czek',
                5 => 'Kredyt',
                6 => 'Przelew',
                7 => 'Mobilna',
            ];
        }

        return self::$ksefPayTypes[$payType] ?? null;
    }

    public static function ksefTaxProperties(string $ksefTaxRateName): ?array
    {
        if (empty(self::$ksefTaxProperties)) {
            self::$ksefTaxProperties = [
                '23' => [
                    'rate' => 23,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '22' => [
                    'rate' => 22,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '8' => [
                    'rate' => 8,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '7' => [
                    'rate' => 7,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '5' => [
                    'rate' => 5,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '4' => [
                    'rate' => 4,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '3' => [
                    'rate' => 3,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '0 KR' => [
                    'rate' => 0,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                '0 WDT' => [
                    'rate' => 0,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => true,
                    'export' => false,
                ],
                '0 EX' => [
                    'rate' => 0,
                    'taxed' => true,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => true,
                ],
                'zw' => [
                    'rate' => 0,
                    'taxed' => false,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => false,
                ],
                'oo' => [
                    'rate' => 0,
                    'taxed' => true,
                    'reverse_charge' => true,
                    'eu' => false,
                    'export' => false,
                ],
                'np I' => [
                    'rate' => 0,
                    'taxed' => false,
                    'reverse_charge' => false,
                    'eu' => false,
                    'export' => true,
                ],
                'np II' => [
                    'rate' => 0,
                    'taxed' => false,
                    'reverse_charge' => false,
                    'eu' => true,
                    'export' => false,
                ],
            ];
        }

        return self::$ksefTaxProperties[$ksefTaxRateName] ?? null;
    }

    public static function ksefTaxLabel(array $item): string
    {
        if (empty(self::$taxProperties)) {
            self::$taxProperties = [
                '23.00' => '23%',
                '22.00' => '22%',
                '8.00' => '8%',
                '7.00' => '7%',
                '5.00' => '5%',
                '4.00' => '4%',
                '3.00' => '3%',
                '0.00' => [
                    '1' => [
                        '0' => [
                            '0' => [
                                '0' => '0 KR',
                                '1' => '0 EX',
                            ],
                            '1' => [
                                '0' => '0 WDT',
                            ],
                        ],
                        '1' => [
                            '0' => [
                                '0' => 'oo',
                            ],
                        ],
                    ],
                    '0' => [
                        '0' => [
                            '0' => [
                                '0' => 'zw',
                                '1' => 'np I',
                            ],
                            '1' => [
                                '0' => 'np II',
                            ],
                        ],
                    ],
                ],
            ];
        }

        if (is_array(self::$taxProperties[$item['tax_rate']])) {
            return self::$taxProperties[$item['tax_rate']][$item['taxed']][$item['reverse_charge']][$item['eu']][$item['export']] ?? '';
        } else {
            return self::$taxProperties[$item['tax_rate']] ?? '';
        }
    }

    public static function docTypeName(int $docType): ?string
    {
        if (!isset(self::$docTypes)) {
            self::$docTypes = [
                self::DOC_ZAL => trans('<!ksef>advance invoice'),
                self::DOC_ROZ => trans('<!ksef>final invoice'),
                self::DOC_UPR => trans('<!ksef>simplified invoice'),
                self::DOC_KOR_ZAL => trans('<!ksef>corrective advance invoice'),
                self::DOC_KOR_ROZ => trans('<!ksef>corrective final invoice'),
                self::DOC_VAT_PEF => trans('<!ksef>standard PEF invoice'),
                self::DOC_VAT_PEF_SP => trans('<!ksef>customer structured PEF invoice'),
                self::DOC_KOR_PEF => trans('<!ksef>corrective PEF invoice'),
                self::DOC_VAT_RR => trans('<!ksef>RR invoice'),
                self::DOC_KOR_VAT_RR => trans('<!ksef>corrective RR invoice'),
            ];
        }

        return self::$docTypes[$docType] ?? null;
    }

    public static function deadlineUnit(?string $deadlineUnit): ?string
    {
        return self::$deadlineUnits[$deadlineUnit] ?? 'days';
    }

    public static function isApiToken(string $certificateOrToken): bool
    {
        return preg_match('/^[0-9]{8}-[0-9A-F]{2}-[0-9A-F]{10}-[0-9A-F]{2}\|(nip-[0-9]{10}|internalid-[0-9]{11}-[0-9]{5})|[a-z0-9]{64}$/', $certificateOrToken);
    }

    public static function getCertificatePath(int $type = self::CERTIFICATE_TYPE_ONLINE): ?string
    {
        $certificatePath = $type == self::CERTIFICATE_TYPE_OFFLINE
            ? \ConfigHelper::getConfig('ksef.offline_certificate')
            : \ConfigHelper::getConfig('ksef.certificate');

        if (empty($certificatePath)) {
            return $certificatePath;
        }

        $certificatePath = trim($certificatePath);

        if (self::isApiToken($certificatePath)) {
            return $certificatePath;
        }

        if (strpos($certificatePath, DIRECTORY_SEPARATOR) === 0) {
            return $certificatePath;
        } else {
            return SYS_DIR . DIRECTORY_SEPARATOR . $certificatePath;
        }
    }

    public static function getCertificatePassword(int $type = self::CERTIFICATE_TYPE_ONLINE): ?string
    {
        return $type == self::CERTIFICATE_TYPE_OFFLINE
            ? \ConfigHelper::getConfig('ksef.offline_password')
            : \ConfigHelper::getConfig('ksef.password');
    }

    public function getDeploymentDates(): array
    {
        $ksefDeploymentDates = [];

        $ksefEarliestDocuments = $this->db->GetAll(
            'SELECT
                d.divisionid,
                d.div_ten,
                MIN(d.cdate) AS mincdate
            FROM ksefdocuments kd
            JOIN ksefbatchsessions kbs ON kbs.id = kd.batchsessionid
            JOIN documents d ON d.id = kd.docid
            JOIN ksefconfig kc ON kc.divisionid = d.divisionid
            WHERE d.cdate >= kc.boundarydate
                AND kbs.environment = ?
                AND kd.status = ?
            GROUP BY d.divisionid, d.div_ten',
            [
                KSeF::ENVIRONMENT_PROD,
                200,
            ]
        );

        if (!empty($ksefEarliestDocuments)) {
            foreach ($ksefEarliestDocuments as $ksefEarliestDocument) {
                $divisionTen = preg_replace('/[^0-9]/', '', $ksefEarliestDocument['div_ten']);
                if (isset($ksefDeploymentDates[$divisionTen])) {
                    $ksefDeploymentDates[$divisionTen] = min($ksefDeploymentDates[$divisionTen], $ksefEarliestDocument['mincdate']);
                } else {
                    $ksefDeploymentDates[$divisionTen] = $ksefEarliestDocument['mincdate'];
                }
            }
            foreach ($ksefDeploymentDates as &$ksefDeploymentDate) {
                $ksefDeploymentDate = strtotime(date('Y/m/01', $ksefDeploymentDate));
            }
            unset($ksefDeploymentDate);
        }

        return $ksefDeploymentDates;
    }

    public function getPurchaseDocuments(array $filter): array
    {
        $from = $filter['from'] ?? strtotime('today');
        $to = $filter['to'] ?? strtotime('tomorrow') - 1;
        $posting = $filter['posting'] ?? 1;

        $purchaseDocuments = $this->db->GetAllByKey(
            'SELECT
                i.*
            FROM ksefinvoices i
            WHERE i.issue_date BETWEEN ? AND ?
                AND i.posting = ?
                ' . (empty($filter['divisions']) ? '' : ' AND i.division_id IN (' . implode(',', $filter['divisions']) . ')')
            . ' ORDER BY i.issue_date, i.permanent_storage_date',
            'id',
            [
                $from,
                $to,
                $posting,
            ]
        );

        if (empty($purchaseDocuments)) {
            return [];
        } else {
            $purchaseDocumentItems = $this->db->GetAll(
                'SELECT
                    ii.*
                FROM ksefinvoiceitems ii
                JOIN ksefinvoices i ON i.id = ii.ksef_invoice_id
                WHERE i.issue_date BETWEEN ? AND ?
                    AND i.posting = ?
                    ' . (empty($filter['divisions']) ? '' : ' AND i.division_id IN (' . implode(',', $filter['divisions']) . ')')
                . ' ORDER BY i.issue_date, i.permanent_storage_date, ii.before_state DESC, ii.item_id',
                [
                    $from,
                    $to,
                    $posting,
                ]
            );

            if (empty($purchaseDocumentItems)) {
                $purchaseDocumentItems = [];
            }

            foreach ($purchaseDocumentItems as $purchaseDocumentItem) {
                $ksefInvoiceId = $purchaseDocumentItem['ksef_invoice_id'];
                $itemId = $purchaseDocumentItem['item_id'];

                $purchaseDocumentItem['tax_rate_label'] = self::ksefTaxLabel([
                    'tax_rate' => $purchaseDocumentItem['tax_rate'],
                    'taxed' => $purchaseDocumentItem['taxed'],
                    'reverse_charge' => $purchaseDocumentItem['reverse_charge'],
                    'eu' => $purchaseDocumentItem['eu'],
                    'export' => $purchaseDocumentItem['export'],
                ]);

                if (!isset($purchaseDocuments[$ksefInvoiceId]['items'])) {
                    $purchaseDocuments[$ksefInvoiceId]['before-items'] = [];
                    $purchaseDocuments[$ksefInvoiceId]['items'] = [];
                }
                if (empty($purchaseDocumentItem['before_state'])) {
                    $purchaseDocuments[$ksefInvoiceId]['items'][$itemId] = $purchaseDocumentItem;
                } else {
                    $purchaseDocuments[$ksefInvoiceId]['before-items'][$itemId] = $purchaseDocumentItem;
                }
            }

            $purchaseDocumentSummaries = $this->db->GetAll(
                'SELECT
                    kis.*
                FROM ksefinvoicesummaries kis
                JOIN ksefinvoices i ON i.id = kis.ksef_invoice_id
                WHERE i.issue_date BETWEEN ? AND ?
                    AND i.posting = ?
                    ' . (empty($filter['divisions']) ? '' : ' AND i.division_id IN (' . implode(',', $filter['divisions']) . ')'),
                [
                    $from,
                    $to,
                    $posting,
                ]
            );

            if (empty($purchaseDocumentSummaries)) {
                $purchaseDocumentSummaries = [];
            }

            foreach ($purchaseDocumentSummaries as $purchaseDocumentSummary) {
                $ksefInvoiceId = $purchaseDocumentSummary['ksef_invoice_id'];

                $taxRateLabel = self::ksefTaxLabel([
                    'tax_rate' => $purchaseDocumentSummary['tax_rate'],
                    'taxed' => $purchaseDocumentSummary['taxed'],
                    'reverse_charge' => $purchaseDocumentSummary['reverse_charge'],
                    'eu' => $purchaseDocumentSummary['eu'],
                    'export' => $purchaseDocumentSummary['export'],
                ]);

                if (!isset($purchaseDocuments[$ksefInvoiceId]['summaries'])) {
                    $purchaseDocuments[$ksefInvoiceId]['summaries'] = [];
                }

                $purchaseDocuments[$ksefInvoiceId]['summaries'][$taxRateLabel] = $purchaseDocumentSummary;
            }

            foreach ($purchaseDocuments as &$purchaseDocument) {
                if ((int)$purchaseDocument['invoice_type'] !== self::DOC_ROZ || empty($purchaseDocument['items'])) {
                    continue;
                }

                $orderIds = \Utils::array_column($purchaseDocument['items'], 'order_id');

                if (!empty($orderIds)) {
                    $orderIds = array_unique($orderIds);

                    $advancePurchaseDocuments = $this->db->GetAllByKey(
                        'SELECT
                            i.*
                        FROM ksefinvoices i
                        WHERE i.invoice_type IN ?
                            AND EXISTS (
                                SELECT 1
                                FROM ksefinvoiceitems ii
                                WHERE ii.ksef_invoice_id = i.id
                                    AND ii.order_id IN ?
                            )',
                        'id',
                        [
                            [
                                self::DOC_ZAL,
                                self::DOC_KOR_ZAL,
                            ],
                            $orderIds,
                        ]
                    );

                    if (!empty($advancePurchaseDocuments)) {
                        $advancePurchaseDocumentSummaries = $this->db->GetAll(
                            'SELECT
                                kis.*
                            FROM ksefinvoicesummaries kis
                            JOIN ksefinvoices i ON i.id = kis.ksef_invoice_id
                            WHERE i.invoice_type IN ?
                                AND EXISTS (
                                    SELECT 1
                                    FROM ksefinvoiceitems ii
                                    WHERE ii.ksef_invoice_id = i.id
                                        AND ii.order_id IN ?
                                )
                            ORDER BY kis.ksef_invoice_id',
                            [
                                [
                                    self::DOC_ZAL,
                                    self::DOC_KOR_ZAL,
                                ],
                                $orderIds,
                            ]
                        );

                        foreach ($advancePurchaseDocumentSummaries as $advancePurchaseDocumentSummary) {
                            $ksefInvoiceId = $advancePurchaseDocumentSummary['ksef_invoice_id'];

                            if (!isset($advancePurchaseDocuments[$ksefInvoiceId]['summaries'])) {
                                $advancePurchaseDocuments[$ksefInvoiceId]['summaries'] = [];
                            }

                            $taxRateLabel = self::ksefTaxLabel([
                                'tax_rate' => $advancePurchaseDocumentSummary['tax_rate'],
                                'taxed' => $advancePurchaseDocumentSummary['taxed'],
                                'reverse_charge' => $advancePurchaseDocumentSummary['reverse_charge'],
                                'eu' => $advancePurchaseDocumentSummary['eu'],
                                'export' => $advancePurchaseDocumentSummary['export'],
                            ]);

                            $advancePurchaseDocuments[$ksefInvoiceId]['summaries'][$taxRateLabel] = $advancePurchaseDocumentSummary;
                        }
                    }

                    $purchaseDocument['advance-invoices'] = $advancePurchaseDocuments;
                } else {
                    $purchaseDocument['advance-invoices'] = [];
                }
            }

            $purchaseDocumentTags = $this->db->GetAllByKey(
                'SELECT
                    kit.id,
                    kit.name
                FROM ksefinvoicetags kit',
                'id'
            );

            $purchaseDocumentTagAssignments = $this->db->GetAllByKey(
                'SELECT
                    i.id,
                    ' . $this->db->GroupConcat('kita.ksef_invoice_tag_id') . ' AS tags
                FROM ksefinvoices i
                JOIN ksefinvoicetagassignments kita ON kita.ksef_invoice_id = i.id
                WHERE i.issue_date BETWEEN ? AND ?
                    AND i.posting = ?
                    ' . (empty($filter['divisions']) ? '' : ' AND i.division_id IN (' . implode(',', $filter['divisions']) . ')')
                . ' GROUP BY i.id',
                'id',
                [
                    $from,
                    $to,
                    $posting,
                ]
            );

            if (!empty($purchaseDocumentTagAssignments)) {
                foreach ($purchaseDocumentTagAssignments as $purchaseDocumentId => $purchaseDocumentTagAssignment) {
                    $purchaseDocuments[$purchaseDocumentId]['tags'] = array_map(
                        function ($tagId) use ($purchaseDocumentTags) {
                            return $purchaseDocumentTags[$tagId]['name'];
                        },
                        explode(',', $purchaseDocumentTagAssignment['tags'])
                    );
                }
            }

            return $purchaseDocuments;
        }
    }
}
