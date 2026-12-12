<?php

/**
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2021 LMS Developers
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

use GusApi\GusApi;
use GusApi\RegonConstantsInterface;
use GusApi\Exception\InvalidUserKeyException;
use GusApi\ReportTypes;
use GusApi\ReportTypeMapper;
use proj4php\Proj4php;
use proj4php\Proj;
use proj4php\Point;
use Ramsey\Uuid\Uuid;

class Utils
{
    public const GUS_REGON_API_RESULT_BAD_KEY = 1;
    public const GUS_REGON_API_RESULT_NO_DATA = 2;
    public const GUS_REGON_API_RESULT_AMBIGUOUS = 3;
    public const GUS_REGON_API_RESULT_UNKNOWN_ERROR = 4;

    public const GUS_REGON_API_SEARCH_TYPE_TEN = 1;
    public const GUS_REGON_API_SEARCH_TYPE_REGON = 2;
    public const GUS_REGON_API_SEARCH_TYPE_RBE = 3;

    public const PESEL_STATUS_RESERVED = 'ZASTRZEZONY';
    public const PESEL_STATUS_NOT_RESERVED = 'NIEZASTRZEZONY';

    public static function filterIntegers(?array $params)
    {
        if ($params === null) {
            return [];
        }
        return array_filter($params, function ($value) {
            if (!isset($value)) {
                return false;
            }
            $string = strval($value);
            if (strlen($string) && $string[0] == '-') {
                $string = ltrim($string, '-');
            }
            return ctype_digit($string);
        });
    }

    public static function filterArrayByKeys(array $array, array $keys, $reverse = false)
    {
        $result = array();
        $keys = array_flip($keys);
        array_walk($array, function ($item, $key) use ($reverse, $keys, &$result) {
            if ($reverse) {
                if (!isset($keys[$key])) {
                    $result[$key] = $item;
                }
            } elseif (isset($keys[$key])) {
                $result[$key] = $item;
            }
        });
        return $result;
    }

    public static function array_column(array $array, $column_key, $index_key = null)
    {
        if (!is_array($array)) {
            return $array;
        }
        $result = array();
        foreach ($array as $idx => $item) {
            if (isset($index_key)) {
                $result[$item[$index_key]] = empty($column_key) ? $item : $item[$column_key];
            } else {
                $result[$idx] = empty($column_key) ? $item : $item[$column_key];
            }
        }
        return $result;
    }

    public static function array_keys_add_prefix(array $array)
    {
        if (!is_array($array)) {
            return $array;
        }
        $result = array();

        function addkeyprefix($k)
        {
            return 'old_'.$k;
        }

        $result = array_combine(array_map('addkeyprefix', array_keys($array)), $array);
        return $result;
    }

    // taken from RoundCube
    /**
     * Generate a random string
     *
     * @param int  $length String length
     * @param bool $raw    Return RAW data instead of ascii
     *
     * @return string The generated random string
     */
    public static function randomBytes($length, $raw = false)
    {
        $hextab  = "0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ";
        $tabsize = strlen($hextab);

        // Use PHP7 true random generator
        if ($raw && function_exists('random_bytes')) {
            return random_bytes($length);
        }

        if (!$raw && function_exists('random_int')) {
            $result = '';
            while ($length-- > 0) {
                $result .= $hextab[random_int(0, $tabsize - 1)];
            }

            return $result;
        }

        $random = openssl_random_pseudo_bytes($length);

        if ($random === false && $length > 0) {
            throw new Exception("Failed to get random bytes");
        }

        if (!$raw) {
            for ($x = 0; $x < $length; $x++) {
                $random[$x] = $hextab[ord($random[$x]) % $tabsize];
            }
        }

        return $random;
    }

    public static function isAllowedIP(string $ip, ?string $allowedList, bool $default = true, bool $allowUnrestricted = true): bool
    {
        if (empty($allowedList)) {
            return $default;
        }

        $ip = self::normalizedIpBytes($ip);
        if ($ip === null) {
            return false;
        }

        foreach (preg_split('/[\s,]+/', $allowedList, -1, PREG_SPLIT_NO_EMPTY) as $value) {
            $parts = explode('/', $value, 2);
            $net = self::ipBytes($parts[0]);
            if ($net === null) {
                continue;
            }

            $mask = self::networkMask($parts[1] ?? null, strlen($net));
            if ($mask === null) {
                continue;
            }

            if (self::isIpv4Mapped($net)) {
                if (!str_starts_with($mask, str_repeat("\xff", 12))) {
                    continue;
                }
                $net = substr($net, 12);
                $mask = substr($mask, 12);
            }

            if (strlen($ip) !== strlen($net)) {
                continue;
            }
            if (!$allowUnrestricted && (!self::isContiguousMask($mask) || $mask === str_repeat("\0", strlen($mask)))) {
                continue;
            }
            if (($ip & $mask) === ($net & $mask)) {
                return true;
            }
        }

        return false;
    }

    private static function networkMask(?string $value, int $length): ?string
    {
        if ($value === null) {
            return str_repeat("\xff", $length);
        }
        if (!ctype_digit($value)) {
            $mask = self::ipBytes($value);
            return $mask !== null && strlen($mask) === $length ? $mask : null;
        }

        $prefix = (int) $value;
        if ($prefix > $length * 8) {
            return null;
        }

        $mask = str_repeat("\xff", intdiv($prefix, 8));
        if ($prefix % 8) {
            $mask .= chr((0xff << (8 - $prefix % 8)) & 0xff);
        }
        return str_pad($mask, $length, "\0");
    }

    private static function isContiguousMask(string $mask): bool
    {
        $tail = ltrim($mask, "\xff");
        return $tail === '' || (in_array(ord($tail[0]), [0, 128, 192, 224, 240, 248, 252, 254], true)
            && trim(substr($tail, 1), "\0") === '');
    }

    public static function getPeerIp(): string
    {
        static $cachedInput = null;
        static $cachedIp = '';

        $input = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($input !== $cachedInput) {
            $cachedIp = self::normalizeClientIp($input);
            $cachedInput = $input;
        }

        return $cachedIp;
    }

    public static function getClientIp(): string
    {
        static $cachedInput = null;
        static $cachedIp = '';

        $peer = self::getPeerIp();
        if ($peer === '') {
            return '';
        }

        $proxies = ConfigHelper::getConfig('phpui.trusted_proxies', '');
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';

        $input = [$peer, $proxies, $forwarded];
        if ($input !== $cachedInput) {
            $cachedIp = self::resolveClientIp($peer, $proxies, $forwarded);
            $cachedInput = $input;
        }

        return $cachedIp;
    }

    private static function resolveClientIp(string $peer, ?string $proxies, $forwarded): string
    {
        if (!self::isAllowedIP($peer, $proxies, false, false)) {
            return $peer;
        }

        if (!is_string($forwarded) || $forwarded === '') {
            return '';
        }

        foreach (array_reverse(explode(',', $forwarded)) as $forwardedIp) {
            $ip = self::normalizeForwardedIp(trim($forwardedIp));
            if ($ip === '') {
                return '';
            }
            if (!self::isAllowedIP($ip, $proxies, false, false)) {
                return $ip;
            }
        }

        return '';
    }

    private static function normalizeForwardedIp(string $value): string
    {
        $ip = self::normalizeClientIp($value);
        if ($ip !== '') {
            return $ip;
        }

        if (preg_match('/^([0-9.]+):([0-9]{1,5})$/D', $value, $parts)) {
            if (!filter_var($parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                return '';
            }
        } elseif (preg_match('/^\[([^\]]+)\]:([0-9]{1,5})$/D', $value, $parts)) {
            if (!filter_var($parts[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                return '';
            }
        } else {
            return '';
        }

        $port = (int) $parts[2];
        return $port > 0 && $port <= 65535 ? self::normalizeClientIp($parts[1]) : '';
    }

    private static function normalizeClientIp($ip): string
    {
        $bytes = self::normalizedIpBytes($ip);
        return $bytes === null ? '' : inet_ntop($bytes);
    }

    private static function ipBytes($ip): ?string
    {
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : null;
    }

    private static function isIpv4Mapped(string $ip): bool
    {
        return strlen($ip) === 16 && str_starts_with($ip, str_repeat("\0", 10) . "\xff\xff");
    }

    private static function normalizedIpBytes($ip): ?string
    {
        $bytes = self::ipBytes($ip);
        return $bytes !== null && self::isIpv4Mapped($bytes) ? substr($bytes, 12) : $bytes;
    }

    public static function getSessionVData(?string $clientIp = null): array
    {
        $data = ['REMOTE_ADDR' => $clientIp ?? self::getClientIp()];
        foreach (['HTTP_USER_AGENT', 'SERVER_NAME', 'SERVER_PORT'] as $key) {
            if (isset($_SERVER[$key])) {
                $data[$key] = $_SERVER[$key];
            }
        }
        return $data;
    }

    public static function docEntityCount($entities)
    {
        return substr_count(sprintf("%b", $entities), '1');
    }

    public static function triggerError($error_msg, $error_type = E_USER_NOTICE, $context = 1)
    {
        $stack = debug_backtrace();
        for ($i = 0; $i < $context; $i++) {
            if (false === ($frame = next($stack))) {
                break;
            }
            $error_msg .= ", from " . $frame['function'] . ':' . $frame['file'] . ' line ' . $frame['line'];
        }
        return trigger_error($error_msg, $error_type);
    }

    public static function getDebugBacktrace($context = 1)
    {
        $stack = debug_backtrace();
        $backtrace = array();

        for ($i = 0; $i < $context; $i++) {
            if (false === ($frame = next($stack))) {
                break;
            }
            $backtrace[] = $frame['function'] . ' (' . $frame['file'] . ' line ' . $frame['line'] . ')';
        }

        return $backtrace;
    }

    public static function LoadMarkdownDocumentation($variable_name = null)
    {
        $markdown_documentation_file = ConfigHelper::getConfig(
            'phpui.markdown_documentation_file',
            SYS_DIR . DIRECTORY_SEPARATOR . 'doc' . DIRECTORY_SEPARATOR . 'Zmienne-konfiguracyjne-LMS-Plus.md'
        );
        if (!file_exists($markdown_documentation_file)) {
            return null;
        }

        if (isset($variable_name)) {
            $content = file_get_contents($markdown_documentation_file);
            if (($startpos = strpos($content, '## ' . $variable_name)) === false) {
                return null;
            }
            $endpos = strpos($content, '## ', $startpos + 1);
            if ($endpos === false) {
                $chunk = substr($content, $startpos);
            } else {
                $chunk = substr($content, $startpos, $endpos - $startpos);
            }
            if (($endpos = strpos($chunk, '***')) !== false) {
                $chunk = substr($chunk, 0, $endpos);
            }
            $lines = explode("\n", $chunk);
            array_shift($lines);
            foreach ($lines as &$line) {
                $line = trim($line);
            }
            unset($line);
            return preg_replace_callback(
                '#\[([^]]+)\]\(([^)]*)\)#',
                function ($matches) {
                    if (preg_match('#https?://#', $matches[2])) {
                        return $matches[0];
                    } elseif (preg_match('#\[([^]]+)\]\(([^/][^\)]*)\)#', $matches[0])) {
                        return '[' . $matches[1] . '](https://wiki.lms.plus/' . $matches[2] . ')';
                    } elseif (preg_match('#\[([^]]+)\]\((/[^\)]*)\)#', $matches[0])) {
                        return '[' . $matches[1] . '](https://github.com' . $matches[2] . ')';
                    }
                },
                implode("\n", $lines)
            );
        }

        $result = array();

        if (empty($markdown_documentation_file) || !file_exists($markdown_documentation_file)) {
            return $result;
        }

        $content = file_get_contents($markdown_documentation_file);
        if (empty($content)) {
            return $result;
        }

        $content = explode(
            "\n",
            preg_replace_callback(
                '#\[([^]]+)\]\(([^)]*)\)#',
                function ($matches) {
                    if (preg_match('#https?://#', $matches[2])) {
                        return $matches[0];
                    } elseif (preg_match('#\[([^]]+)\]\(([^/][^\)]*)\)#', $matches[0])) {
                        return '[' . $matches[1] . '](https://wiki.lms.plus/' . $matches[2] . ')';
                    } elseif (preg_match('#\[([^]]+)\]\((/[^\)]*)\)#', $matches[0])) {
                        return '[' . $matches[1] . '](https://github.com' . $matches[2] . ')';
                    }
                },
                $content
            )
        );

        $variable = null;
        $buffer = '';
        foreach ($content as $line) {
            if (preg_match('/^##\s+(?<variable>.+)\r?/', $line, $m)) {
                if ($variable && $buffer) {
                    [$section, $var] = explode('.', $variable);
                    if (!isset($result[$section])) {
                        $result[$section] = array();
                    }
                    $result[$section][$var] = $buffer;
                }
                $variable = $m['variable'];
                $buffer = '';
            } elseif (preg_match('/^\*\*\*/', $line)) {
                if ($variable && $buffer) {
                    [$section, $var] = explode('.', $variable);
                    if (!isset($result[$section])) {
                        $result[$section] = array();
                    }
                    $result[$section][$var] = $buffer;
                }
                $variable = null;
                $buffer = '';
            } elseif ($variable) {
                $buffer .= ($buffer != '' ? "\n" : '') . $line;
            }
        }
        if ($variable && $buffer) {
            [$section, $var] = explode('.', $variable);
            if (!isset($result[$section])) {
                $result[$section] = array();
            }
            $result[$section][$var] = $buffer;
        }

        return $result;
    }

    public static function MarkdownToHtml($markdown)
    {
        static $markdown_parser = null;
        if (!isset($markdown_parser)) {
            $markdown_parser = new Parsedown();
        }
        return $markdown_parser->Text($markdown);
    }

    public static function getDefaultCustomerConsents()
    {
        global $CCONSENTS;

        $result = array();

        $value = ConfigHelper::getConfig(
            'customers.default_consents',
            ConfigHelper::getConfig('phpui.default_customer_consents', 'data_processing,transfer_form,balance_on_documents', true),
            true
        );
        if (!empty($value)) {
            $values = array_flip(preg_split('/[\s\.,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY));
            foreach ($CCONSENTS as $consent_id => $consent) {
                if (is_array($consent)) {
                    if ($consent['type'] == 'selection') {
                        foreach ($consent['values'] as $sub_consent_id => $subconsent) {
                            if (isset($subconsent['name']) && isset($values[$subconsent['name']])) {
                                $result[$consent_id] = $sub_consent_id;
                            }
                        }
                    } else {
                        if (isset($values[$consent['name']])) {
                            $result[$consent_id] = $consent_id;
                        }
                    }
                }
            }
        }

        return $result;
    }

    public static function parseCssProperties($text)
    {
        $result = array();
        $text = preg_replace('/\s/', '', $text);
        $properties = explode(';', $text);
        if (!empty($properties)) {
            foreach ($properties as $property) {
                [$name, $value] = explode(':', $property);
                $result[$name] = $value;
            }
        }
        return $result;
    }

    public static function findNextBusinessDay($date = null)
    {
        $holidaysByYear = array();

        [$year, $month, $day, $weekday] = explode('/', date('Y/m/j/N', $date ?: time()));
        $date = mktime(0, 0, 0, $month, $day, $year);

        while (true) {
            if (!isset($holidaysByYear[$year])) {
                $holidaysByYear[$year] = getHolidays($year);
            }
            if ($weekday < 6 && !isset($holidaysByYear[$year][$date])) {
                return $date;
            }
            $date = strtotime('+1 day', $date);
            [$year, $weekday] = explode('/', date('Y/N', $date));
        }
    }

    public static function validateVat($trader_country, $trader_id, $requester_country, $requester_id)
    {
        static $vies = null;

        $trader_id = strpos($trader_id, $trader_country) == 0
            ? preg_replace('/^' . $trader_country . '/', '', $trader_id) : $trader_id;
        $requester_id = strpos($requester_id, $requester_country) == 0
            ? preg_replace('/^' . $requester_country . '/', '', $requester_id) : $requester_id;

        if (!isset($vies)) {
            $vies = new \DragonBe\Vies\Vies();
            if (!$vies->getHeartBeat()->isAlive()) {
                throw new Exception('VIES service is not available at the moment, please try again later.');
            }
        }

        $vatResult = $vies->validateVat(
            $trader_country,    // Trader country code
            $trader_id,         // Trader VAT ID
            $requester_country, // Requester country code
            $requester_id       // Requester VAT ID
        );

        return $vatResult->isValid();
    }

    public static function validatePlVat($trader_country, $trader_id)
    {
        static $curl = null;

        if (!isset($curl)) {
            if (!function_exists('curl_init')) {
                throw new Exception(trans('Curl extension not loaded!'));
            }
            $curl = curl_init();
        }

        $trader_id = strpos($trader_id, $trader_country) == 0
            ? preg_replace('/^' . $trader_country . '/', '', $trader_id) : $trader_id;

        curl_setopt($curl, CURLOPT_URL, 'https://wl-api.mf.gov.pl/api/search/nip/' . $trader_id . '?date=' . date('Y-m-d'));
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        curl_setopt($curl, CURLOPT_HTTPHEADER, array('Accept: application/json'));

        $result = curl_exec($curl);
        if (curl_error($curl)) {
            throw new Exception('Communication error: ' . curl_error($curl));
        }

/*
        $info = curl_getinfo($curl);
        if ($info['http_code'] != '200') {
            throw new Exception('Communication error. Http code: ' . $info['http_code']);
        }
*/

        if (empty($result)) {
            return false;
        }

        $result = json_decode($result, true);
        if (empty($result) || !isset($result['result']['subject']['statusVat'])) {
            return false;
        }

        return $result['result']['subject']['statusVat'] == 'Czynny';
    }

    public static function determineAllowedCustomerStatus($value, $default = null)
    {
        global $CSTATUSES;

        if (!empty($value)) {
            $value = preg_replace('/\s+/', ',', $value);
            $value = preg_split('/\s*[,;]\s*/', $value, -1, PREG_SPLIT_NO_EMPTY);
        }
        if (empty($value)) {
            if (empty($default) || !is_array($default)) {
                if ($default === -1) {
                    return null;
                } else {
                    return array(
                        CSTATUS_CONNECTED,
                        CSTATUS_DEBT_COLLECTION,
                    );
                }
            } else {
                return $default;
            }
        } else {
            $all_statuses = self::array_column($CSTATUSES, 'alias');

            $normal = array();
            $negated = array();
            foreach ($value as $status) {
                if (strpos($status, '!') === 0) {
                    $negated[] = substr($status, 1);
                } else {
                    $normal[] = $status;
                }
            }

            if (empty($normal)) {
                $statuses = array_diff($all_statuses, $negated);
            } else {
                $statuses = array_diff(array_intersect($all_statuses, $normal), $negated);
            }
            if (empty($statuses)) {
                return array(
                    CSTATUS_CONNECTED,
                    CSTATUS_DEBT_COLLECTION,
                );
            }

            return array_keys($statuses);
        }
    }

    public static function removeInsecureHtml($html)
    {
        static $hm_purifier;
        if (!isset($hm_purifier)) {
            $hm_config = HTMLPurifier_Config::createDefault();
            $hm_config->set('URI.AllowedSchemes', array(
                'http' => true,
                'https' => true,
                'mailto' => true,
                'ftp' => true,
                'nntp' => true,
                'news' => true,
                'tel' => true,
                'data' => true,
            ));
            $hm_config->set('Attr.ForbiddenClasses', array(
                'lms-ui-datatable' => true,
            ));
            $hm_config->set('CSS.MaxImgLength', null);
            $hm_config->set('HTML.MaxImgLength', null);
            if (defined('CACHE_DIR')) {
                $hm_config->set('Cache.SerializerPath', CACHE_DIR . DIRECTORY_SEPARATOR . 'htmlpurifier');
            }
            $hm_purifier = new HTMLPurifier($hm_config);
        }

        return $hm_purifier->purify($html);
    }

    public static function removeHtml($html)
    {
        static $hm_purifier;
        if (!isset($hm_purifier)) {
            $hm_config = HTMLPurifier_Config::createDefault();

            $hm_config->set('HTML.Allowed', '');
            $hm_config->set('CSS.AllowedProperties', []);

            $hm_config->set('AutoFormat.AutoParagraph', false);

            $hm_purifier = new HTMLPurifier($hm_config);
        }

        return $hm_purifier->purify($html);
    }

    public static function getGusRegonData($type, $id)
    {
        global $LMS;

        static $gus = null;

        if (!isset($gus)) {
            $apikey = ConfigHelper::getConfig('phpui.gusapi_key', 'abcde12345abcde12345');
            if ($apikey == 'abcde12345abcde12345') {
                $env = 'dev';
            } else {
                $env = 'prod';
            }

            $gus = new GusApi(
                $apikey, // your user key / twój klucz użytkownika
                $env
            );

            try {
                if (!$gus->login()) {
                    throw new Exception(trans('Bad REGON API user key'));
                }
            } catch (InvalidUserKeyException $e) {
                return self::GUS_REGON_API_RESULT_BAD_KEY;
            } catch (\GusApi\Exception\NotFoundException $e) {
                return self::GUS_REGON_API_RESULT_NO_DATA;
            } catch (Exception $e) {
                return self::GUS_REGON_API_RESULT_UNKNOWN_ERROR;
            }
        }

        try {
            switch ($type) {
                case self::GUS_REGON_API_SEARCH_TYPE_TEN:
                    $gusReports = $gus->getByNip(preg_replace('/[^a-z0-9]/i', '', $id));
                    break;
                case self::GUS_REGON_API_SEARCH_TYPE_RBE:
                case self::GUS_REGON_API_SEARCH_TYPE_REGON:
                    $gusReports = $gus->getByRegon($id);
                    break;
                default:
                    throw new Exception(trans('Unsupported resource type'));
            }

            $results = array();

            foreach ($gusReports as $gusReport) {
                $personType = $gusReport->getType();

                if ($personType == \GusApi\SearchReport::TYPE_JURIDICAL_PERSON) {
                    $fullReport = $gus->getFullReport(
                        $gusReport,
                        ReportTypes::REPORT_ORGANIZATION
                    );

                    $report = reset($fullReport);

                    $details = array(
                        'lastname' => $report['praw_nazwa'],
                        'name' => '',
                        'rbename' => $report['praw_organRejestrowy_Nazwa'],
                        'rbe' => $report['praw_numerWRejestrzeEwidencji'],
                        'regon' => array_key_exists('praw_regon9', $report)
                            ? $report['praw_regon9']
                            : $report['praw_regon14'],
                        'ten' => $report['praw_nip'],
                        'addresses' => array(),
                    );

                    $addresses = array();

                    $terc = $report['praw_adSiedzWojewodztwo_Symbol']
                        . $report['praw_adSiedzPowiat_Symbol']
                        . $report['praw_adSiedzGmina_Symbol'];
                    $simc = $report['praw_adSiedzMiejscowosc_Symbol'];
                    $ulic = $report['praw_adSiedzUlica_Symbol'];
                    $location = $LMS->TerytToLocation($terc, $simc, $ulic);

                    $addresses[] = array(
                        'location_state_name' => mb_strtolower($report['praw_adSiedzWojewodztwo_Nazwa']),
                        'location_city_name' => $report['praw_adSiedzMiejscowosc_Nazwa'],
                        'location_street_name' => $report['praw_adSiedzUlica_Nazwa'],
                        'location_house' => $report['praw_adSiedzNumerNieruchomosci'],
                        'location_flat' => $report['praw_adSiedzNumerLokalu'],
                        'location_zip' => preg_replace(
                            '/^([0-9]{2})([0-9]{3})$/',
                            '$1-$2',
                            $report['praw_adSiedzKodPocztowy']
                        ),
                        'location_postoffice' => $report['praw_adSiedzMiejscowoscPoczty_Nazwa']
                        == $report['praw_adSiedzMiejscowosc_Nazwa'] ? ''
                            : $report['praw_adSiedzMiejscowoscPoczty_Nazwa'],
                        'location_state' => empty($location) ? 0 : $location['location_state'],
                        'location_city' => empty($location) ? 0 : $location['location_city'],
                        'location_street' => empty($location) ? 0 : $location['location_street'],
                    );

                    $details['addresses'] = $addresses;

                    $results[] = $details;

                    $locals = $gus->getFullReport(
                        $gusReport,
                        ReportTypes::REPORT_ORGANIZATION_LOCALS
                    );
                    if (count($locals) >= 1 && !isset($locals[0]['ErrorCode'])) {
                        foreach ($locals as $local) {
                            if (!empty($local['lokpraw_dataZakonczeniaDzialalnosci']) && strtotime($local['lokpraw_dataZakonczeniaDzialalnosci']) < time()
                                || !empty($local['lokpraw_dataSkresleniaZRegon']) && strtotime($local['lokpraw_dataSkresleniaZRegon']) < time()) {
                                continue;
                            }

                            $details['lastname'] = empty($local['lokpraw_nazwa']) ? $report['praw_nazwa'] : $local['lokpraw_nazwa'];
                            $details['regon'] = empty($local['lokpraw_regon14'])
                                ? (array_key_exists('praw_regon9', $report) ? $report['praw_regon9'] : $report['praw_regon14'])
                                : $local['lokpraw_regon14'];

                            $details['addresses'] = array();
                            $addresses = array();

                            $terc = $local['lokpraw_adSiedzWojewodztwo_Symbol']
                                . $local['lokpraw_adSiedzPowiat_Symbol']
                                . $local['lokpraw_adSiedzGmina_Symbol'];
                            $simc = $local['lokpraw_adSiedzMiejscowosc_Symbol'];
                            $ulic = $local['lokpraw_adSiedzUlica_Symbol'];
                            $location = strlen($terc) ? $LMS->TerytToLocation($terc, $simc, $ulic) : null;

                            $addresses[] = array(
                                'location_state_name' => mb_strtolower($local['lokpraw_adSiedzWojewodztwo_Nazwa']),
                                'location_city_name' => $local['lokpraw_adSiedzMiejscowosc_Nazwa'],
                                'location_street_name' => $local['lokpraw_adSiedzUlica_Nazwa'],
                                'location_house' => $local['lokpraw_adSiedzNumerNieruchomosci'],
                                'location_flat' => $local['lokpraw_adSiedzNumerLokalu'],
                                'location_zip' => preg_replace(
                                    '/^([0-9]{2})([0-9]{3})$/',
                                    '$1-$2',
                                    $local['lokpraw_adSiedzKodPocztowy']
                                ),
                                'location_postoffice' => $local['lokpraw_adSiedzMiejscowoscPoczty_Nazwa']
                                    == $report['praw_adSiedzMiejscowosc_Nazwa'] ? ''
                                        : $local['lokpraw_adSiedzMiejscowoscPoczty_Nazwa'],
                                'location_state' => empty($location) ? 0 : $location['location_state'],
                                'location_city' => empty($location) ? 0 : $location['location_city'],
                                'location_street' => empty($location) ? 0 : $location['location_street'],
                            );

                            $details['addresses'] = $addresses;

                            $results[] = $details;
                        }
                    }
                } elseif ($personType == \GusApi\SearchReport::TYPE_NATURAL_PERSON) {
                    $silo = $gusReport->getSilo();

                    $siloMapper = array(
                        1 => ReportTypes::REPORT_PERSON_CEIDG,
                        2 => ReportTypes::REPORT_PERSON_AGRO,
                        3 => ReportTypes::REPORT_PERSON_OTHER,
                        4 => ReportTypes::REPORT_PERSON_DELETED_BEFORE_20141108,
                    );

                    if (!isset($siloMapper[$silo])) {
                        die;
                    }

                    $fullReport = $gus->getFullReport(
                        $gusReport,
                        $siloMapper[$silo]
                    );

                    $report = reset($fullReport);

                    $details = array(
                        'lastname' => $report['fiz_nazwa'],
                        'name' => '',
                        'rbename' => $report['fizC_RodzajRejestru_Nazwa'] ?? '',
                        'rbe' => $report['fizC_numerWRejestrzeEwidencji'] ?? '',
                        'regon' => array_key_exists('fiz_regon9', $report)
                            ? $report['fiz_regon9']
                            : $report['fiz_regon14'],
                        'addresses' => array(),
                    );

                    $personReports = $gus->getFullReport(
                        $gusReport,
                        \GusApi\ReportTypes::REPORT_PERSON
                    );

                    $personReport = reset($personReports);
                    $details['ten'] = $personReport['fiz_nip'];

                    $addresses = array();

                    $terc = $report['fiz_adSiedzWojewodztwo_Symbol']
                        . $report['fiz_adSiedzPowiat_Symbol']
                        . $report['fiz_adSiedzGmina_Symbol'];
                    $simc = $report['fiz_adSiedzMiejscowosc_Symbol'];
                    $ulic = $report['fiz_adSiedzUlica_Symbol'];
                    $location = strlen($terc) ? $LMS->TerytToLocation($terc, $simc, $ulic) : null;

                    $addresses[] = array(
                        'location_state_name' => mb_strtolower($report['fiz_adSiedzWojewodztwo_Nazwa']),
                        'location_city_name' => $report['fiz_adSiedzMiejscowosc_Nazwa'],
                        'location_street_name' => $report['fiz_adSiedzUlica_Nazwa'],
                        'location_house' => $report['fiz_adSiedzNumerNieruchomosci'],
                        'location_flat' => $report['fiz_adSiedzNumerLokalu'],
                        'location_zip' => preg_replace(
                            '/^([0-9]{2})([0-9]{3})$/',
                            '$1-$2',
                            $report['fiz_adSiedzKodPocztowy']
                        ),
                        'location_postoffice' => $report['fiz_adSiedzMiejscowoscPoczty_Nazwa']
                            == $report['fiz_adSiedzMiejscowosc_Nazwa'] ? ''
                                : $report['fiz_adSiedzMiejscowoscPoczty_Nazwa'],
                        'location_state' => empty($location) ? 0 : $location['location_state'],
                        'location_city' => empty($location) ? 0 : $location['location_city'],
                        'location_street' => empty($location) || empty($location['location_street']) ? 0 : $location['location_street'],
                    );

                    $details['addresses'] = $addresses;

                    $results[] = $details;

                    if ($silo < 4) {
                        $locals = $gus->getFullReport(
                            $gusReport,
                            ReportTypes::REPORT_PERSON_LOCALS
                        );
                        if (count($locals) >= 1 && !isset($locals[0]['ErrorCode'])) {
                            foreach ($locals as $local) {
                                if (!empty($local['lokfiz_dataZakonczeniaDzialalnosci']) && strtotime($local['lokfiz_dataZakonczeniaDzialalnosci']) < time()
                                    || !empty($local['lokfiz_dataSkresleniaZRegon']) && strtotime($local['lokfiz_dataSkresleniaZRegon']) < time()) {
                                    continue;
                                }

                                $details['lastname'] = empty($local['lokfiz_nazwa']) ? $report['fiz_nazwa'] : $local['lokfiz_nazwa'];
                                $details['regon'] = empty($local['lokfiz_regon14'])
                                    ? (array_key_exists('fiz_regon9', $report) ? $report['fiz_regon9'] : $report['fiz_regon14'])
                                    : $local['lokfiz_regon14'];

                                $details['addresses'] = array();
                                $addresses = array();

                                $terc = $local['lokfiz_adSiedzWojewodztwo_Symbol']
                                    . $local['lokfiz_adSiedzPowiat_Symbol']
                                    . $local['lokfiz_adSiedzGmina_Symbol'];
                                $simc = $local['lokfiz_adSiedzMiejscowosc_Symbol'];
                                $ulic = $local['lokfiz_adSiedzUlica_Symbol'];
                                $location = strlen($terc) ? $LMS->TerytToLocation($terc, $simc, $ulic) : null;

                                $addresses[] = array(
                                    'location_state_name' => mb_strtolower($local['lokfiz_adSiedzWojewodztwo_Nazwa']),
                                    'location_city_name' => $local['lokfiz_adSiedzMiejscowosc_Nazwa'],
                                    'location_street_name' => $local['lokfiz_adSiedzUlica_Nazwa'],
                                    'location_house' => $local['lokfiz_adSiedzNumerNieruchomosci'],
                                    'location_flat' => $local['lokfiz_adSiedzNumerLokalu'],
                                    'location_zip' => preg_replace(
                                        '/^([0-9]{2})([0-9]{3})$/',
                                        '$1-$2',
                                        $local['lokfiz_adSiedzKodPocztowy']
                                    ),
                                    'location_postoffice' => $local['lokfiz_adSiedzMiejscowoscPoczty_Nazwa']
                                        == $local['lokfiz_adSiedzMiejscowosc_Nazwa'] ? ''
                                            : $local['lokfiz_adSiedzMiejscowoscPoczty_Nazwa'],
                                    'location_state' => empty($location) ? 0 : $location['location_state'],
                                    'location_city' => empty($location) ? 0 : $location['location_city'],
                                    'location_street' => empty($location) || empty($location['location_street']) ? 0 : $location['location_street'],
                                );

                                $details['addresses'] = $addresses;

                                $results[] = $details;
                            }
                        }
                    }
                }
            }

            return $results;
        } catch (InvalidUserKeyException $e) {
            return self::GUS_REGON_API_RESULT_BAD_KEY;
        } catch (\GusApi\Exception\NotFoundException $e) {
            return self::GUS_REGON_API_RESULT_NO_DATA;
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }

    public static function createCallPhoneUrl($phone)
    {
        static $call_phone_url = null;

        if (!isset($call_phone_url)) {
            $call_phone_url = ConfigHelper::getConfig(
                'customers.call_phone_url',
                ConfigHelper::getConfig(
                    'phpui.call_phone_url',
                    '',
                    true
                ),
                true
            );
        }

        if (empty($call_phone_url)) {
            return null;
        }

        $url = str_replace('%phone', $phone, $call_phone_url);
        return '<a href="' . $url . '"><i class="lms-ui-icon-phone"></i></a>';
    }

    public static function strftime($format, $date)
    {
        static $intlDayFullNameFormatter, $intlDayNameFormatter;

        if (empty($intlDayFullNameFormatter)) {
            $intlDayFullNameFormatter = IntlDateFormatter::create(
                Localisation::getCurrentUiLanguage(),
                IntlDateFormatter::FULL,
                IntlDateFormatter::NONE,
                null,
                null,
                'EEEE'
            );
            $intlDayNameFormatter = IntlDateFormatter::create(
                Localisation::getCurrentUiLanguage(),
                IntlDateFormatter::FULL,
                IntlDateFormatter::NONE,
                null,
                null,
                'EEE'
            );
        }

        return str_replace(
            array(
                '%Y',
                '%m',
                '%d',
                '%e',
                '%u',
                '%w',
                '%a',
                '%A',
                '%b',
                '%B',
                '%y',
                '%H',
                '%I',
                '%M',
                '%S',
                '%T',
                '%F',
                '%D',
                '%s',
                '%Z',
                '%z',
                '%k',
                '%k',
                '%R',
                '%V',
                '%j',
            ),
            explode(
                '|',
                date('Y|m|d|j|N|w|', $date)
                . $intlDayNameFormatter->format($date)
                . '|' . $intlDayFullNameFormatter->format($date)
                . '|' . trans('<!month-name-short>' . date('M', $date))
                . '|'
                . trans('<!month-name-full>' . date('F', $date))
                . date('|y|H|h|i|s|H:i:s|Y-m-d|m/d/y|U|T|O|G|G|H:i|W|', $date)
                . sprintf('%03d', date('z', $date) + 1)
            ),
            $format
        );
    }

    public static function isPrivateAddress($ip)
    {
        return preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.|100\.64\.|100\.68\.)/', $ip) > 0;
    }

    public static function normalizeMac($mac)
    {
        return strtoupper(
            preg_replace(
                '/^([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i',
                '$1:$2:$3:$4:$5:$6',
                preg_replace(
                    '/[^0-9a-f]/i',
                    '',
                    $mac
                )
            )
        );
    }

    public static function smartFormatMoney($value, $currency = null)
    {
        if (is_string($value)) {
            $value = floatval($value);
        }
        if (empty($currency)) {
            $currency = Localisation::getCurrentCurrency();
        }
        return sprintf('%s %s', Localisation::smartFormatNumber($value), $currency);
    }

    public static function convertToGeoportalCoordinates($latitude, $longitude)
    {
        static $proj4 = null;

        if (!isset($proj4)) {
            $proj4 = new Proj4php();
            $projWGS84 = new Proj('EPSG:4326', $proj4); //EPSG:4326 WGS 84
            $projL93 = new Proj('EPSG:2180', $proj4); //EPSG:2154 RGF93 v1 / Lambert-93
        }

        // Create a point.
        $pointWGS84 = new Point($longitude, $latitude, $projWGS84);

        // Transform the point between datums.
        $pointL93 = $proj4->transform($projL93, $pointWGS84);

        return $pointL93->toArray();
    }

    public static function convertToSidusisCoordinates($latitude, $longitude)
    {
        $proj4 = new Proj4php();
        $projWGS84  = new Proj('EPSG:4326', $proj4); //EPSG:4326 WGS 84
        $proj3857    = new Proj('EPSG:3857', $proj4); //EPSG:3857

        // Create a point.
        $pointWGS84 = new Point($longitude, $latitude, $projWGS84);

        // Transform the point between datums.
        $point3857 = $proj4->transform($proj3857, $pointWGS84);

        return $point3857->toArray();
    }

    public static function formatMoney($value, $currency = null)
    {
        if (is_string($value)) {
            $value = floatval($value);
        }
        if (empty($currency)) {
            $currency = Localisation::getCurrentCurrency();
        }
        return sprintf('%s %s', Localisation::formatNumber(round($value, 2)), $currency);
    }

    public static function checkPeselReservationStatus($pesel)
    {
        static $api_url = null;
        static $api_key = null;
        static $api_request_reason = null;
        static $curl = null;

        if (empty($api_url)) {
            $api_url = ConfigHelper::getConfig('pesel.api_url', 'https://rejestr-zastrzezen.obywatel.gov.pl:20443/api/v1/');
            $api_key = ConfigHelper::getConfig('pesel.api_key', '', true);
            $api_request_reason = ConfigHelper::getConfig('pesel.api_request_reason', trans('telecommunication service contract'));

            if (!strlen($api_key)) {
                throw new Exception(trans('Empty PESEL Reservation Registry API secret key!'));
            }
        }

        if (preg_match('/^[0-9]{13}$/', $pesel)) {
            throw new Exception(trans('Incorrect PESEL format!'));
        }

        if (!isset($curl)) {
            if (!function_exists('curl_init')) {
                throw new Exception(trans('Curl extension not loaded!'));
            }
            $curl = curl_init();
        }

        $uuid = Uuid::uuid4();
        $stringified_uuid = $uuid->toString();
        //$stringified_uuid = '7a48c9f2-2b64-4374-ab4c-c3a68c295130';

        $data = array(
            'powodWeryfikacji' => $api_request_reason,
            'PESEL' => $pesel,
            //'PESEL' => '80103193344', // not reserved
            //'PESEL' => '70030158839', // reserved
        );

        curl_setopt($curl, CURLOPT_URL, $api_url . (substr($api_url, -1) == '/' ? '' : '/') . 'status-zastrzezenia/aktualny');
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data, JSON_FORCE_OBJECT));
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);
        curl_setopt(
            $curl,
            CURLOPT_HTTPHEADER,
            array(
                'Accept: application/json',
                'Content-Type: application/json; charset=UTF-8',
                'X-REQUEST-ID: ' . $stringified_uuid,
                'X-API-KEY: ' . $api_key,
            )
        );

        $reply = curl_exec($curl);
        if (curl_error($curl)) {
            throw new Exception('Communication error: ' . curl_error($curl));
        }

        if (empty($reply)) {
            throw new Exception(trans('Unexpected empty reply from PESEL Reservation Registry API server!'));
        }

        $reply = json_decode($reply, true);
        if (empty($reply)) {
            throw new Exception(trans('Malformed reply from PESEL Reservation Registry API server!'));
        }

        $info = curl_getinfo($curl);

        $result = array(
            'uuid' => $stringified_uuid,
            'http_code' => $info['http_code'],
            'errors' => array(),
            'reserved' => null,
        );

        switch ($result['http_code']) {
            case 200:
                switch ($reply['aktualnyStatus']['status']) {
                    case self::PESEL_STATUS_NOT_RESERVED:
                        $result['reserved'] = false;
                        break;
                    case self::PESEL_STATUS_RESERVED:
                        $result['reserved'] = true;
                        break;
                }
                if (isset($reply['aktualnyStatus']['dataICzasPoczatkuWaznosciStatusu'])) {
                    $last_change = strtotime($reply['aktualnyStatus']['dataICzasPoczatkuWaznosciStatusu']);
                } else {
                    $last_change = null;
                }
                $result['last_change'] = $last_change;
                break;
            case 400:
                $result['errors'][] = $reply['komunikat'];
                $result['errors'] = array_merge($result['errors'], self::array_column($reply['bledy'], 'komunikat'));
                break;
            case 401:
            case 403:
            case 429:
            case 500:
            case 503:
                $result['errors'][] = $reply['komunikat'];
                break;
        }

        return $result;
    }

    public static function formatStreetName(array $args)
    {
        static $teryt_street_address_format = null;

        if (!isset($teryt_street_address_format)) {
            $teryt_street_address_format = ConfigHelper::getConfig('phpui.teryt_street_address_format', '%type% %street2% %street1%');
        }

        if (preg_match('/^rynek$/i', $args['type']) &&
            (preg_match('/^rynek/i', $args['name']) || preg_match('/^rynek/i', $args['name2']))) {
            $args['type'] = '';
        } else if ((!isset($args['name2']) || !strlen($args['name2'])) && preg_match('/^[0-9]+(\.|-go)?$/', $args['name'])) {
            $args['type'] = '';
        }
        return trim(preg_replace(
            '/[ ]{2,}/',
            ' ',
            str_replace(
                array(
                    '%type%',
                    '%street1%',
                    '%street2%',
                ),
                array(
                    $args['type'],
                    $args['name'],
                    $args['name2'],
                ),
                $teryt_street_address_format
            )
        ));
    }

    public static function html2pdf(array $params)
    {
        global $layout;

        extract($params);

        if (!isset($title)) {
            $title = '';
        }

        if (!isset($orientation)) {
            $orientation = 'P';
        }

        if (!isset($margins)) {
            $margins = array(5, 10, 5, 10);
        }

        if (!isset($dest)) {
            $dest = 'I';
        }

        if (!isset($copy)) {
            $copy = false;
        }

        if (!isset($md5sum)) {
            $md5sum = '';
        }

        if (!isset($html2pdf_command)) {
            $html2pdf_command = ConfigHelper::getConfig('documents.html2pdf_command', '', true);
        }

        $DB = LMSDB::getInstance();

        if ($dest === true) {
            $dest = 'D';
        } elseif ($dest === false) {
            $dest = 'I';
        }

        if (!strlen($html2pdf_command)) {
            if (isset($margins)) {
                if (!is_array($margins)) {
                    $margins = array(5, 10, 5, 10); /* default */
                }
            }
            $html2pdf = new LMSHTML2PDF($orientation, 'A4', 'en', true, 'UTF-8', $margins);
            /* disable font subsetting to improve performance */
            $html2pdf->pdf->setFontSubsetting(false);

            if (!empty($id)) {
                $info = $DB->GetRow('SELECT di.name, di.description, d.ssn FROM divisions di
				LEFT JOIN documents d ON (d.divisionid = di.id)
				WHERE d.id = ?', array($id));
            }

            $html2pdf->pdf->SetAuthor('LMS Developers');
            $html2pdf->pdf->SetCreator('LMS ' . $layout['lmsv']);
            if (!empty($info)) {
                $html2pdf->pdf->SetAuthor($info['name']);
            }
            if ($subject) {
                $html2pdf->pdf->SetSubject($subject);
            }
            if ($title) {
                $html2pdf->pdf->SetTitle($title);
            }

            $html2pdf->pdf->SetDisplayMode('fullpage', 'SinglePage', 'UseNone');

            /* if tidy extension is loaded we repair html content */
            if (extension_loaded('tidy')) {
                $config = array(
                    'indent' => true,
                    'output-html' => true,
                    'indent-spaces' => 4,
                    'join-styles' => true,
                    'join-classes' => true,
                    'fix-bad-comments' => true,
                    'fix-backslash' => true,
                    'repeated-attributes' => 'keep-last',
                    'drop-proprietary-attribute' => true,
                    'sort-attributes' => 'alpha',
                    'hide-comments' => true,
                    'new-blocklevel-tags' => 'page, page_header, page_footer, barcode',
                    'wrap' => 200
                );

                $tidy = new tidy;
                $content = $tidy->repairString($content, $config, 'utf8');
            }

            $html2pdf->WriteHTML($content);

            if (!empty($copy)) {
                /* add watermark only for contract & annex */
                if (!empty($type) && ($type == DOC_CONTRACT || $type == DOC_ANNEX)) {
                    $html2pdf->AddFont('courier', '', 'courier.php');
                    $html2pdf->AddFont('courier', 'B', 'courierb.php');
                    $html2pdf->pdf->SetTextColor(255, 0, 0);

                    $PageWidth = $html2pdf->pdf->getPageWidth();
                    $PageHeight = $html2pdf->pdf->getPageHeight();
                    $PageCount = $html2pdf->pdf->getNumPages();
                    $txt = trim(preg_replace("/(.)/i", "\${1} ", trans('COPY')));
                    $w = $html2pdf->pdf->getStringWidth($txt, 'courier', 'B', 120);
                    $x = ($PageWidth / 2) - (($w / 2) * sin(45));
                    $y = ($PageHeight / 2) + 50;

                    for ($i = 1; $i <= $PageCount; $i++) {
                        $html2pdf->pdf->setPage($i);
                        $html2pdf->pdf->SetAlpha(0.2);
                        $html2pdf->pdf->SetFont('courier', 'B', 120);
                        $html2pdf->pdf->StartTransform();
                        $html2pdf->pdf->Rotate(45, $x, $y);
                        $html2pdf->pdf->Text($x, $y, $txt);
                        $html2pdf->pdf->StopTransform();
                    }
                    $html2pdf->pdf->SetAlpha(1);
                }
            }

            if (!empty($type) && ($type == DOC_CONTRACT || $type == DOC_ANNEX)) {
                /* set signature additional information */
                $info = array(
                    'Name' => $info['name'],
                    'Location' => $subject,
                    'Reason' => $title,
                    'ContactInfo' => $info['description'],
                );

                /* setup your cert & key file */
                $cert = 'file://' . LIB_DIR . DIRECTORY_SEPARATOR . 'tcpdf' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'lms.cert';
                $key = 'file://' . LIB_DIR . DIRECTORY_SEPARATOR . 'tcpdf' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'lms.key';

                /* set document digital signature & protection */
                if (file_exists($cert) && file_exists($key)) {
                    $html2pdf->pdf->setSignature($cert, $key, 'lms-documents', '', 1, $info);
                }
            }

            // cache pdf file
            if ($md5sum) {
                $html2pdf->Output(DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2) . DIRECTORY_SEPARATOR . $md5sum . '.pdf', 'F');
            }

            switch ($dest) {
                case 'D':
                    if (function_exists('mb_convert_encoding')) {
                        $filename = mb_convert_encoding($title, "ISO-8859-2", "UTF-8");
                    } else {
                        $filename = iconv("UTF-8", "ISO-8859-2//TRANSLIT", $title);
                    }
                    $html2pdf->Output($filename . '.pdf', 'D');
                    break;
                case 'S':
                    return $html2pdf->Output('', 'S');
                    break;
                default:
                    $html2pdf->Output();
                    break;
            }
        } else {
            $pipes = null;
            $process = proc_open(
                $html2pdf_command,
                array(
                    0 => array('pipe', 'r'),
                    1 => array('pipe', 'w'),
                    2 => array('pipe', 'w'),
                ),
                $pipes
            );
            if (is_resource($process)) {
                fwrite($pipes[0], $content);
                fclose($pipes[0]);

                $content = stream_get_contents($pipes[1]);
                fclose($pipes[1]);

                $error = stream_get_contents($pipes[2]);
                fclose($pipes[2]);

                $result = proc_close($process);

                if (!$result) {
                    // cache pdf file
                    if ($md5sum) {
                        file_put_contents(
                            DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2) . DIRECTORY_SEPARATOR . $md5sum . '.pdf',
                            $content
                        );
                    }

                    if (function_exists('mb_convert_encoding')) {
                        $filename = mb_convert_encoding($title, "ISO-8859-2", "UTF-8");
                    } else {
                        $filename = iconv("UTF-8", "ISO-8859-2//TRANSLIT", $title);
                    }

                    switch ($dest) {
                        case 'D':
                            header('Cache-Control: private, must-revalidate, post-check=0, pre-check=0, max-age=1');
                            //header('Cache-Control: public, must-revalidate, max-age=0'); // HTTP/1.1
                            header('Pragma: public');
                            header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // Date in the past
                            header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
                            // force download dialog
                            header('Content-Type: application/pdf');
                            // use the Content-Disposition header to supply a recommended filename
                            header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
                            header('Content-Transfer-Encoding: binary');

                            echo $content;

                            break;

                        case 'S':
                            return $content;

                        default:
                            header('Content-Type: application/pdf');
                            header('Cache-Control: private, must-revalidate, post-check=0, pre-check=0, max-age=1');
                            //header('Cache-Control: public, must-revalidate, max-age=0'); // HTTP/1.1
                            header('Pragma: public');
                            header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // Date in the past
                            header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
                            header('Content-Disposition: inline; filename="' . basename($filename) . '"');

                            echo $content;

                            break;
                    }
                }
            }
        }
    }

    public static function docTypeByFileName($fileName)
    {
        if (preg_match('/^.+\.(?<type>[[:alnum:]+]+)$/i', $fileName, $m)) {
            return strtolower($m['type']);
        } else {
            return false;
        }
    }

    public static function docTypeByMimeType($mimeType)
    {
        if (preg_match('#html$#i', $mimeType)) {
            return 'htm';
        } elseif (preg_match('#^application/rtf$#i', $mimeType)) {
            return 'rtf';
        } elseif (preg_match('#^application/msword$#i', $mimeType)) {
            return 'doc';
        } elseif (preg_match('#^application/vnd.openxmlformats-officedocument.wordprocessingml.document$#i', $mimeType)) {
            return 'docx';
        } elseif (preg_match('#^application/ms-excel$#i', $mimeType)) {
            return 'xls';
        } elseif (preg_match('#^application/vnd.openxmlformats-officedocument.spreadsheetml.sheet$#i', $mimeType)) {
            return 'xlsx';
        } elseif (preg_match('#^application/vnd.oasis.opendocument.text.*$#i', $mimeType)) {
            return 'odt';
        } elseif (preg_match('#^application/vnd.oasis.opendocument.spreadsheet.*$#i', $mimeType)) {
            return 'ods';
        } else {
            return false;
        }
    }

    public static function office2pdf(array $params)
    {
        extract($params);

        if (!isset($title)) {
            $title = '';
        }

        if (!isset($doctype)) {
            if (stripos($content, 'PK') !== 0) {
                $doctype = 'rtf';
            } else {
                $doctype = 'docx';
            }
        }

        if (!isset($md5sum)) {
            $md5sum = '';
        }

        if (!isset($office2pdf_command)) {
            $office2pdf_command = ConfigHelper::getConfig('documents.office2pdf_command', '', true);
        }
        if (empty($office2pdf_command)) {
            throw new Exception('Office to PDF file conversion mechanism is not enabled!');
        }

        if ($dest === true) {
            $dest = 'D';
        } elseif ($dest === false) {
            $dest = 'I';
        }

        $pipes = null;
        $process = proc_open(
            str_replace(
                array(
                    '%doctype%',
                ),
                array(
                    $doctype,
                ),
                $office2pdf_command
            ),
            array(
                0 => array('pipe', 'r'),
                1 => array('pipe', 'w'),
                2 => array('pipe', 'w'),
            ),
            $pipes
        );

        if (is_resource($process)) {
            fwrite($pipes[0], $content);
            fclose($pipes[0]);

            $content = stream_get_contents($pipes[1]);
            fclose($pipes[1]);

            $error = stream_get_contents($pipes[2]);
            fclose($pipes[2]);

            $result = proc_close($process);

            if (!$result) {
                // cache pdf file
                if ($md5sum) {
                    file_put_contents(
                        DOC_DIR . DIRECTORY_SEPARATOR . substr($md5sum, 0, 2) . DIRECTORY_SEPARATOR . $md5sum . '.pdf',
                        $content
                    );
                }

                if (function_exists('mb_convert_encoding')) {
                    $filename = mb_convert_encoding($title, "ISO-8859-2", "UTF-8");
                } else {
                    $filename = iconv("UTF-8", "ISO-8859-2//TRANSLIT", $title);
                }
                $filename = preg_replace('/[^[:alnum:]_\-\.]/i', '_', $filename);

                switch ($dest) {
                    case 'D':
                        header('Cache-Control: private, must-revalidate, post-check=0, pre-check=0, max-age=1');
                        //header('Cache-Control: public, must-revalidate, max-age=0'); // HTTP/1.1
                        header('Pragma: public');
                        header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // Date in the past
                        header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
                        // force download dialog
                        header('Content-Type: application/pdf');
                        // use the Content-Disposition header to supply a recommended filename
                        header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
                        header('Content-Transfer-Encoding: binary');

                        echo $content;

                        break;

                    case 'S':
                        return $content;

                    default:
                        header('Content-Type: application/pdf');
                        header('Cache-Control: private, must-revalidate, post-check=0, pre-check=0, max-age=1');
                        //header('Cache-Control: public, must-revalidate, max-age=0'); // HTTP/1.1
                        header('Pragma: public');
                        header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // Date in the past
                        header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
                        header('Content-Disposition: inline; filename="' . basename($filename) . '"');

                        echo $content;

                        break;
                }
            }
        } else {
            throw new Exception('Cannot create Office to PDF conversion process!');
        }

        return true;
    }

    public static function mazovia_to_utf8($text)
    {
        static $mazovia_code_to_utf8_letter_map = array(
            0x86 => 'ą',
            0x92 => 'ł',
            0x9e => 'ś',
            0x8d => 'ć',
            0xa4 => 'ń',
            0xa6 => 'ź',
            0x91 => 'ę',
            0xa2 => 'ó',
            0xa7 => 'ż',
            0x8f => 'Ą',
            0x9c => 'Ł',
            0x98 => 'Ś',
            0x95 => 'Ć',
            0xa5 => 'Ń',
            0xa0 => 'Ź',
            0x90 => 'Ę',
            0xa3 => 'Ó',
            0xa1 => 'Ż',
        );
        static $character_map = array();
        if (empty($character_map)) {
            foreach ($mazovia_code_to_utf8_letter_map as $mazovia_code => $utf8_letter) {
                $character_map[chr($mazovia_code)] = $utf8_letter;
            }
        }

        $decoded_text = '';

        if (strlen($text) != mb_strlen($text)) {
            return false;
        }

        for ($i = 0; $i < strlen($text); $i++) {
            $character = $text[$i];
            if (isset($character_map[$character])) {
                $decoded_text .= $character_map[$character];
            } else {
                $decoded_text .= $character;
            }
        }

        return $decoded_text;
    }

    private static function check_string_national_unicode_characters($text)
    {
        static $utf8_letters = array(
            'ą', 'ł', 'ś', 'ć', 'ń', 'ź', 'ę', 'ó', 'ż',
            'Ą', 'Ł', 'Ś', 'Ć', 'Ń', 'Ź', 'Ę', 'Ó', 'Ż',
        );
        static $utf8_letter_codes = array();
        if (empty($utf8_letter_codes)) {
            foreach ($utf8_letters as $utf8_letter) {
                $utf8_letter_codes[bin2hex($utf8_letter)] = $utf8_letter;
            }
        }
        for ($i = 0; $i < mb_strlen($text); $i++) {
            $decoded_character = bin2hex(mb_substr($text, $i, 1));
            if (strlen($decoded_character) > 2 && !isset($utf8_letter_codes[$decoded_character])) {
                return false;
            }
        }

        return true;
    }

    public static function str_utf8($text)
    {
        foreach (array('WINDOWS-1250', 'ISO-8859-2',) as $encoding) {
            $decoded_text = @iconv($encoding, 'UTF-8', $text);
            if ($decoded_text !== false && self::check_string_national_unicode_characters($decoded_text)) {
                return $decoded_text;
            }
        }

        $decoded_text = self::mazovia_to_utf8($text);
        if ($decoded_text !== false && self::check_string_national_unicode_characters($decoded_text)) {
            return $decoded_text;
        } else {
            return $text;
        }
    }

    public static function findCustomerConsentGroupByCustomerConsent($customerConsentId, $customerConsentGroups)
    {
        static $customerConsentByCustomerConsentGroups;

        if (empty($customerConsentByCustomerConsentGroups)) {
            foreach ($customerConsentGroups as $customerConsentGroupId => $customerConsentGroup) {
                if (in_array($customerConsentId, $customerConsentGroup['consents'])) {
                    $customerConsentGroupsByCustomerConsents[$customerConsentId] = $customerConsentGroupId;
                }
            }
        }

        return isset($customerConsentGroupsByCustomerConsents[$customerConsentId]) ? $customerConsentGroupsByCustomerConsents[$customerConsentId] : null;
    }

    public static function maskPhoneNumber($phoneNumber)
    {
        $normalizedPhoneNumber = preg_replace('/[^0-9]/', '', $phoneNumber);
        $digitCount = strlen($normalizedPhoneNumber);
        $i = 0;
        while ($digitCount > 3) {
            if (ctype_digit($phoneNumber[$i])) {
                $phoneNumber[$i] = '*';
                $digitCount--;
            }
            $i++;
        }

        return $phoneNumber;
    }

    public static function trimUrl($url)
    {
        return trim(
            str_replace(
                array(
                    'https://',
                    'http://',
                ),
                array(
                    '',
                    '',
                ),
                $url
            ),
            '/'
        );
    }

    public static function haversineDistanceMeters($lat1, $lon1, $lat2, $lon2, $earthRadius = 6371008.8)
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dphi = deg2rad($lat2 - $lat1);
        $dlambda = deg2rad($lon2 - $lon1);

        $sinDphi2 = sin($dphi / 2.0);
        $sinDlam2 = sin($dlambda / 2.0);

        $a = $sinDphi2 * $sinDphi2 + cos($phi1) * cos($phi2) * $sinDlam2 * $sinDlam2;
        $c = 2.0 * atan2(sqrt($a), sqrt(1.0 - $a));

        return $earthRadius * $c;
    }

    public static function getForeignEntities()
    {
        $DB = LMSDB::getInstance();

        $entities = $DB->GetCol(
            '(
                SELECT DISTINCT coowner
                FROM netnodes
                WHERE coowner IS NOT NULL
                    AND coowner <> ?
            ) UNION (
                SELECT DISTINCT foreignentity
                FROM netlinks
                WHERE foreignentity IS NOT NULL
            )',
            array(
                '',
            )
        );

        if (empty($entities)) {
            $entities = array();
        } else {
            $entities = array_map(
                function ($entity) {
                    return array(
                        'name' => $entity,
                        'type' => 0,
                        'id' => $entity,
                    );
                },
                array_combine(
                    $entities,
                    $entities
                )
            );
        }

        if (preg_match_all('/(?<id>[[:alnum:]]+)(?:\((?<name>[^\)]+)\))?(?:\s|[\s]*[,;][\s]*|$)/', ConfigHelper::getConfig('uke.pit_foreign_entities', '', true), $m)) {
            foreach ($m['id'] as $idx => $id) {
                $entities[$id] = array(
                    'name' => empty($m['name'][$idx]) || !strlen($m['name'][$idx]) ? null : $m['name'][$idx],
                    'type' => 1,
                    'id' => $id,
                );
            }
        }

        uasort(
            $entities,
            function ($a, $b) {
                return strcasecmp($a['name'], $b['name']);
            }
        );

        return $entities;
    }

    /**
     * Zamienia HTML na czytelny tekst do użycia np. jako AltBody w PHPMailer.
     *
     * - usuwa <script>, <style>, <head>, <noscript>
     * - zamienia <br> na nowe linie
     * - zamienia akapity/bloki na podwójne nowe linie
     * - formatuje listy jako wypunktowania
     * - zamienia <a href="">tekst</a> na "tekst (URL)" lub samo "URL"
     * - usuwa pozostałe tagi, dekoduje encje HTML, porządkuje białe znaki
     *
     * @param string $html
     * @return string
     */
    public static function generateTextFromHtml($html)
    {
        // Normalizacja końców linii
        $text = str_replace(["\r\n", "\r"], "\n", (string) $html);

        // Usuwamy sekcje, których w tekście nie chcemy
        $text = preg_replace(
            '~<(head|style|script|noscript)[^>]*>.*?</\1>~is',
            '',
            $text
        );

        // Linki: <a href="url">tekst</a> -> "tekst (url)" lub samo "url"
        $text = preg_replace_callback(
            '~<\s*a\b[^>]*href=("|\')(.*?)\1[^>]*>(.*?)</a>~is',
            function (array $m) {
                $url   = trim($m[2]);
                $label = trim(strip_tags($m[3]));

                if ($label === '' || $label === $url) {
                    return $url;
                }

                return $label . ' (' . $url . ')';
            },
            $text
        );

        // <br> -> nowa linia
        $text = preg_replace('~<\s*br\s*/?\s*>~i', "\n", $text);

        // Blokowe tagi -> podwójna nowa linia
        $text = preg_replace(
            '~<\s*/?(p|div|section|article|header|footer|aside|tr|table|h[1-6])\b[^>]*>~i',
            "\n\n",
            $text
        );

        // Listy: <li> -> punkt wypunktowania
        $text = preg_replace('~<\s*li\b[^>]*>~i', "\n * ", $text);
        $text = preg_replace('~<\s*/li\s*>~i', '', $text);
        // Usuwamy same <ul>/<ol>, ale zamieniamy je na pustą linię dla czytelności
        $text = preg_replace('~<\s*/?(ul|ol)\b[^>]*>~i', "\n\n", $text);

        // <hr> jako "-----"
        $text = preg_replace('~<\s*hr\s*/?\s*>~i', "\n------------------------------\n", $text);

        // Usuwamy pozostałe tagi HTML
        $text = strip_tags($text);

        // Dekodujemy encje HTML
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Rozbijamy na linie, czyścimy spacje
        $lines = explode("\n", $text);
        foreach ($lines as &$line) {
            // Trim z lewej i prawej
            $line = trim($line);
            // Redukcja wielokrotnych spacji/tabów do jednej spacji
            $line = preg_replace('~[ \t]{2,}~', ' ', $line);
        }
        unset($line);

        $text = implode("\n", $lines);

        // Redukcja wielu pustych linii do maks. dwóch
        $text = preg_replace("~\n{3,}~", "\n\n", $text);

        // Ostateczny trim
        $text = trim($text);

        // Opcjonalnie: zawijanie linii do 78 znaków (dobry zwyczaj w mailach tekstowych)
        $text = wordwrap($text, 78, "\n");

        return $text;
    }

    public static function wordWrapToArray(string $text, int $maxLen = 256): array
    {
        if ($maxLen < 1) {
            throw new InvalidArgumentException('Maximum row length must have value greater than 0!');
        }

        // Normalizacja końców linii
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // Zachowujemy istniejące akapity / linie wejściowe
        $paragraphs = explode("\n", $text);

        $result = [];

        foreach ($paragraphs as $paragraph) {
            // Zachowaj pusty wiersz
            if ($paragraph === '') {
                $result[] = '';
                continue;
            }

            // Podział na "słowa", z uwzględnieniem UTF-8
            $words = preg_split('/\s+/u', trim($paragraph), -1, PREG_SPLIT_NO_EMPTY);

            if (!$words) {
                $result[] = '';
                continue;
            }

            $currentLine = '';

            foreach ($words as $word) {
                if ($currentLine === '') {
                    // Jeśli pojedynczy wyraz jest dłuższy niż limit,
                    // zostawiamy go w całości w osobnym wierszu
                    $currentLine = $word;
                    continue;
                }

                $candidate = $currentLine . ' ' . $word;

                if (mb_strlen($candidate, 'UTF-8') <= $maxLen) {
                    $currentLine = $candidate;
                } else {
                    $result[] = $currentLine;
                    $currentLine = $word;
                }
            }

            if ($currentLine !== '') {
                $result[] = $currentLine;
            }
        }

        return $result;
    }

    public static function isEuCountryCode(string $countryCode): bool
    {
        static $euCountryCodes = [
            // Austria
            'AT' => 'AT',
            // Belgia
            'BE' => 'BE',
            // Bułgaria
            'BG' => 'BG',
            // Cypr
            'CY' => 'CY',
            // Czechy
            'CZ' => 'CZ',
            // Dania
            'DK' => 'DK',
            // Estonia
            'EE' => 'EE',
            // Finlandia
            'FI' => 'FI',
            // Francja
            'FR' => 'FR',
            // Niemcy
            'DE' => 'DE',
            // Grecja
            'EL' => 'EL',
            // Chorwacja
            'HR' => 'HR',
            // Węgry
            'HU' => 'HU',
            // Irlandia
            'IE' => 'IE',
            // Włochy
            'IT' => 'IT',
            // Łotwa
            'LV' => 'LV',
            // Litwa
            'LT' => 'LT',
            // Luksemburg
            'LU' => 'LU',
            // Malta
            'MT' => 'MT',
            // Holandia
            'NL' => 'NL',
            // Polska
            //'PL' => 'PL',
            // Portugalia
            'PT' => 'PT',
            // Rumunia
            'RO' => 'RO',
            // Słowacja
            'SK' => 'SK',
            // Słowenia
            'SI' => 'SI',
            // Hiszpania
            'ES' => 'ES',
            // Szwecja
            'SE' => 'SE',
            // Irlandia Północna
            'XI' => 'XI',
        ];

        return isset($euCountryCodes[$countryCode]);
    }

    public static function substituteShellPlaceholders($command, array $placeholders)
    {
        $names = array_keys($placeholders);
        usort($names, function ($left, $right) {
            return strlen($right) - strlen($left);
        });

        $result = '';
        $length = strlen($command);
        $index = 0;
        $quote = '';

        while ($index < $length) {
            $character = $command[$index];

            if ($quote === '"' && $character === '\\' && $index + 1 < $length) {
                $result .= $character . $command[$index + 1];
                $index += 2;
                continue;
            }

            if ($quote !== '' && $character === $quote) {
                $quote = '';
                $result .= $character;
                $index++;
                continue;
            }

            if ($quote === '' && ($character === "'" || $character === '"')) {
                $quote = $character;
                $result .= $character;
                $index++;
                continue;
            }

            $matched = false;
            if ($character === '%') {
                foreach ($names as $name) {
                    $nameLength = strlen($name);
                    if (substr($command, $index, $nameLength) === $name) {
                        $result .= self::escapeShellPlaceholderValue((string) $placeholders[$name], $quote);
                        $index += $nameLength;
                        $matched = true;
                        break;
                    }
                }
            }

            if (!$matched) {
                $result .= $character;
                $index++;
            }
        }

        return $result;
    }

    private static function escapeShellPlaceholderValue($value, $quote)
    {
        if ($quote === "'") {
            return str_replace("'", "'\\''", $value);
        }

        if ($quote === '"') {
            return str_replace(
                array('\\', '"', '$', '`'),
                array('\\\\', '\\"', '\\$', '\\`'),
                $value
            );
        }

        return escapeshellarg($value);
    }
}
