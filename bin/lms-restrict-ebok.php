#!/usr/bin/env php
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

$script_parameters = [
    'init' => null,
    'update' => null,
    'disable' => null,
    'status' => null,
    'fetch' => null,
    'divisionid:' => null,
    'whitelist:' => null,
    'blacklist:' => null,
];

$script_help = <<<EOF
    --init                      download RIPE list, create nftables sets and rules
                                for the dedicated userpanel address (userpanel.restrict_ip);
    --update                    refresh nftables sets and rules from RIPE list and config;
                                if the update fails previous data and rules are kept
                                (restored after a reboot) and the script exits with error;
    --disable                   remove the nftables table and the enabled marker;
    --status                    show current state;
    --fetch                     only refresh country networks and ASN prefixes
                                (data for userpanel.restrict_login_check, nft not needed);
    --divisionid=<id1,id2,...>  limit userpanel hosts to specified divisions; used only
                                when neither userpanel.restrict_ip nor userpanel.restrict_asn
                                is set and the userpanel address is taken from divisions;
    --whitelist=<ip/cidr,...>   extra allowed addresses or networks
                                (overrides userpanel.restrict_whitelist);
    --blacklist=<ip/cidr,...>   denied addresses, networks or AS numbers, e.g. AS1234
                                (overrides userpanel.restrict_blacklist);

    Configuration (uiconfig, section userpanel):
      restrict_ip               dedicated userpanel IPv4/IPv6 addresses the rules apply to
                                (required by --init and --update); for an address shared
                                with other sites filter in the reverse proxy or in the
                                application instead;
      restrict_countries        comma-separated ISO country codes (default: PL);
      restrict_ports            TCP destination ports (default: 80,443);
      restrict_udp_ports        UDP destination ports (default: 443);
      restrict_whitelist        extra allowed addresses or networks;
      restrict_blacklist        denied addresses, networks or AS numbers;
      restrict_asn              operator AS numbers (default: auto-detect from
                                public restrict_ip addresses);
      restrict_log              log dropped packets to the kernel log,
                                rate-limited to 5/min (default: false);
      restrict_login_check      check customer address also at userpanel login,
                                using data refreshed by --fetch or --update
                                (default: false); use it for a shared address;
                                behind a reverse proxy set phpui.trusted_proxies;
                                login is denied when the data is missing or invalid;

    State and data directory: directories.userpanel_dir/restrict-ebok
                                (default: SYS_DIR/userpanel/restrict-ebok);
                                must not be group or world writable;
                                .htaccess denying web access is created there;

    Example cron:
      0 5 * * * /usr/bin/php /path/to/lms/bin/lms-restrict-ebok.php --update
      @reboot   /usr/bin/php /path/to/lms/bin/lms-restrict-ebok.php --update

    Example cron for userpanel.restrict_login_check without nftables:
      0 5 * * * /usr/bin/php /path/to/lms/bin/lms-restrict-ebok.php --fetch
EOF;

$requestedActions = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--(init|update|disable|status|fetch)$/', $arg, $match)) {
        $requestedActions[$match[1]] = true;
    }
}

if (count($requestedActions) != 1
    && !in_array('-h', $argv, true) && !in_array('--help', $argv, true)
    && !in_array('-v', $argv, true) && !in_array('--version', $argv, true)
) {
    echo basename($argv[0]) . PHP_EOL
        . '(c) 2001-2026 LMS Developers' . PHP_EOL
        . PHP_EOL
        . '-C, --config-file=/etc/lms/lms.ini      alternate config file (default: /etc/lms/lms.ini);' . PHP_EOL
        . '-h, --help                      print this help and exit;' . PHP_EOL
        . '-v, --version                   print version info and exit;' . PHP_EOL
        . '-q, --quiet                     suppress any output, except errors;' . PHP_EOL
        . $script_help . PHP_EOL;
    exit(0);
}

require_once('script-options.php');

$SYSLOG = SYSLOG::getInstance();
$AUTH = null;
$LMS = new LMS($DB, $AUTH, $SYSLOG);

$actions = array_values(array_intersect(['init', 'update', 'disable', 'status', 'fetch'], array_keys($options)));
if (count($actions) != 1) {
    echo $script_name . PHP_EOL
        . SCRIPT_COPYRIGHT_INFO . PHP_EOL
        . PHP_EOL
        . '-C, --config-file=/etc/lms/lms.ini      alternate config file (default: /etc/lms/lms.ini);' . PHP_EOL
        . '-h, --help                      print this help and exit;' . PHP_EOL
        . '-v, --version                   print version info and exit;' . PHP_EOL
        . '-q, --quiet                     suppress any output, except errors;' . PHP_EOL
        . $script_help . PHP_EOL;
    exit(0);
}
$action = $actions[0];

$ripeUrl = 'https://ftp.ripe.net/pub/stats/ripencc/delegated-ripencc-latest';
$privateNets = [
    4 => [
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
    ],
    6 => [
        '::1/128',
        'fc00::/7',
        'fe80::/10',
    ],
];
$nftTable = 'lms_userpanel';

openlog('lms-restrict-ebok', LOG_PID, LOG_DAEMON);

putenv('PATH=' . (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin') . ':/usr/local/sbin:/usr/sbin:/sbin');
umask(022);
if ($action == 'init' || $action == 'update') {
    requireNftables();
}

function fail($message)
{
    syslog(LOG_ERR, $message);
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function updateFailed($message)
{
    global $stagedFiles, $stateDir, $action;

    foreach ($stagedFiles as $file) {
        @unlink($file . '.new');
    }
    $stagedFiles = [];
    $message = 'update failed, keeping previous data and rules: ' . $message;
    syslog(LOG_ERR, $message);
    fwrite(STDERR, $message . PHP_EOL);
    if ($action == 'update' && !nftTableExists() && is_readable(rulesetFile($stateDir))) {
        exec('nft -f ' . escapeshellarg(rulesetFile($stateDir)) . ' 2>&1', $output, $code);
        if ($code) {
            syslog(LOG_ERR, 'cannot restore last applied rules: ' . implode(' ', array_slice($output, 0, 5)));
        } else {
            syslog(LOG_NOTICE, 'restored last applied rules from ' . rulesetFile($stateDir));
        }
    }
    exit(1);
}

function stageFile($file, $data)
{
    global $stagedFiles;

    if (file_put_contents($file . '.new', $data) === false) {
        updateFailed('cannot write ' . $file . '.new');
    }
    $stagedFiles[] = $file;
}

function commitStagedFiles()
{
    global $stagedFiles;

    foreach ($stagedFiles as $file) {
        if (!rename($file . '.new', $file)) {
            fail('cannot replace ' . $file);
        }
    }
    $stagedFiles = [];
}

function runCommand($command, $mayFail = false)
{
    exec($command . ' 2>&1', $output, $code);
    if ($code && !$mayFail) {
        fail('command failed: ' . $command . ': ' . implode(' ', $output));
    }
    return $code ? false : $output;
}

function parseDivisionIds($value)
{
    $raw = preg_split('/\s*,\s*/', $value, -1, PREG_SPLIT_NO_EMPTY);
    $filtered = Utils::filterIntegers($raw);
    if (empty($raw) || count($filtered) != count($raw)) {
        fail('invalid --divisionid value');
    }
    $divisionIds = [];
    foreach ($filtered as $divisionId) {
        $divisionId = intval($divisionId);
        if ($divisionId <= 0) {
            fail('invalid --divisionid value');
        }
        $divisionIds[$divisionId] = $divisionId;
    }
    return array_values($divisionIds);
}

function parseIpList($value, $label, $allowAsn = false)
{
    $items = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
    $nets = [4 => [], 6 => []];
    $asns = [];
    foreach ($items as $item) {
        if ($allowAsn && preg_match('/^AS([0-9]+)$/i', $item, $match) && intval($match[1]) > 0) {
            $asns[intval($match[1])] = intval($match[1]);
        } elseif (strpos($item, '/') !== false) {
            if (!check_cidr($item)) {
                fail('invalid ' . $label . ' entry: ' . $item);
            }
            $ip = explode('/', $item)[0];
            $family = check_ip($ip) ? 4 : 6;
            $nets[$family][] = $item;
        } elseif (check_ip($item)) {
            $nets[4][] = $item;
        } elseif (check_ipv6($item)) {
            $nets[6][] = $item;
        } else {
            fail('invalid ' . $label . ' entry: ' . $item);
        }
    }
    return [
        4 => array_values(array_unique($nets[4])),
        6 => array_values(array_unique($nets[6])),
        'asns' => array_values($asns),
    ];
}

function parseDestIps($value)
{
    $ips = [4 => [], 6 => []];
    foreach (preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) as $item) {
        if (check_ip($item)) {
            $ips[4][$item] = $item;
        } elseif (check_ipv6($item)) {
            $ips[6][$item] = $item;
        } else {
            fail('invalid userpanel.restrict_ip entry: ' . $item);
        }
    }
    return [
        4 => array_values($ips[4]),
        6 => array_values($ips[6]),
    ];
}

function parseCountries($value)
{
    $items = preg_split('/[\s,]+/', strtoupper($value), -1, PREG_SPLIT_NO_EMPTY);
    $countries = [];
    foreach ($items as $item) {
        if (!preg_match('/^[A-Z]{2}$/', $item)) {
            fail('invalid userpanel.restrict_countries entry: ' . $item);
        }
        $countries[$item] = $item;
    }
    if (empty($countries)) {
        fail('userpanel.restrict_countries is empty');
    }
    return array_values($countries);
}

function parsePorts($value, $label, $allowEmpty = false)
{
    $raw = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
    if (empty($raw)) {
        if ($allowEmpty) {
            return [];
        }
        fail('invalid ' . $label . ' value');
    }
    $filtered = Utils::filterIntegers($raw);
    $ports = [];
    foreach ($filtered as $port) {
        $port = intval($port);
        if ($port < 1 || $port > 65535) {
            fail('invalid ' . $label . ' value');
        }
        $ports[$port] = $port;
    }
    if (count($ports) != count($raw)) {
        fail('invalid ' . $label . ' value');
    }
    return array_values($ports);
}

function parseCidrBits($item, $version)
{
    if (strpos($item, '/') === false) {
        return [$item, $version == 4 ? 32 : 128];
    }
    [$net, $bits] = explode('/', $item, 2);
    return [$net, intval($bits)];
}

function inetInCidr($ip, $cidr, $version)
{
    [$net, $bits] = parseCidrBits($cidr, $version);
    $ipBin = inet_pton($ip);
    $netBin = inet_pton($net);
    if ($ipBin === false || $netBin === false) {
        return false;
    }
    $fullBytes = intdiv($bits, 8);
    $remain = $bits % 8;
    if ($fullBytes && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
        return false;
    }
    if ($remain) {
        $mask = (0xFF << (8 - $remain)) & 0xFF;
        return (ord($ipBin[$fullBytes]) & $mask) === (ord($netBin[$fullBytes]) & $mask);
    }
    return true;
}

function cidrIsSubset($inner, $outer, $version)
{
    [$innerNet, $innerBits] = parseCidrBits($inner, $version);
    [$outerNet, $outerBits] = parseCidrBits($outer, $version);
    if ($innerBits < $outerBits) {
        return false;
    }
    return inetInCidr($innerNet, $outerNet . '/' . $outerBits, $version);
}

function netIsPrivate($item, $version, $privateNets)
{
    foreach ($privateNets as $privateNet) {
        if (cidrIsSubset($item, $privateNet, $version)) {
            return true;
        }
    }
    return false;
}

function filterPrivateEntries($nets, $version, $privateNets, $label)
{
    $filtered = [];
    foreach ($nets as $net) {
        if (netIsPrivate($net, $version, $privateNets)) {
            syslog(LOG_WARNING, 'ignoring private ' . $label . ' entry: ' . $net);
            continue;
        }
        $filtered[] = $net;
    }
    return $filtered;
}

function requireNftables()
{
    if (runCommand('command -v ' . escapeshellarg('nft'), true) === false
        || runCommand('nft list tables', true) === false) {
        fail('nftables is required but nft is missing or nf_tables is not usable');
    }
}

function nftTableExists()
{
    global $nftTable;
    return runCommand('nft list table inet ' . escapeshellarg($nftTable), true) !== false;
}

function removeNftables()
{
    global $nftTable;
    if (nftTableExists()) {
        runCommand('nft delete table inet ' . escapeshellarg($nftTable));
    }
}

function nftSetCount($setName)
{
    global $nftTable;
    $output = runCommand('nft -j list set inet ' . escapeshellarg($nftTable) . ' ' . escapeshellarg($setName), true);
    if (!$output) {
        return 0;
    }
    $json = json_decode(implode('', $output), true);
    foreach (isset($json['nftables']) ? $json['nftables'] : [] as $item) {
        if (isset($item['set'])) {
            return isset($item['set']['elem']) ? count($item['set']['elem']) : 0;
        }
    }
    return 0;
}

function nftNormalizeNet($net, $version)
{
    [$addr, $bits] = parseCidrBits($net, $version);
    $bin = inet_pton($addr);
    if ($bin === false) {
        return $net;
    }
    $mask = '';
    for ($i = 0; $i < strlen($bin); $i++) {
        $remain = max(0, min(8, $bits - $i * 8));
        $mask .= chr((0xFF << (8 - $remain)) & 0xFF);
    }
    return inet_ntop($bin & $mask) . '/' . $bits;
}

function nftNormalizeNets($nets, $version)
{
    $normalized = [];
    foreach ($nets as $net) {
        $normalized[nftNormalizeNet($net, $version)] = true;
    }
    return array_map('strval', array_keys($normalized));
}

function buildNftRuleset($families, $intervalSets, $destIps, $tcpPorts, $udpPorts, $logDropped)
{
    global $nftTable;
    $table = 'inet ' . $nftTable;
    $addrTypes = [4 => 'ipv4_addr', 6 => 'ipv6_addr'];
    $lines = [
        'add table ' . $table,
        'delete table ' . $table,
        'table ' . $table . ' {',
    ];
    $elements = [];

    foreach ($intervalSets as $setName => $set) {
        $lines[] = '    set ' . $setName . ' {';
        $lines[] = '        type ' . $addrTypes[$set['version']] . ';';
        $lines[] = '        flags interval;';
        $lines[] = '        auto-merge;';
        $lines[] = '    }';
        $elements[$setName] = $set['nets'];
    }
    foreach ($families as $version => $family) {
        $lines[] = '    set ' . $family['dstSet'] . ' {';
        $lines[] = '        type ' . $addrTypes[$version] . ';';
        $lines[] = '    }';
        $elements[$family['dstSet']] = $destIps[$version];
    }
    $portSets = ['tcp' => $tcpPorts, 'udp' => $udpPorts];
    foreach ($portSets as $protocol => $ports) {
        $lines[] = '    set ' . $nftTable . '_' . $protocol . ' {';
        $lines[] = '        type inet_service;';
        $lines[] = '    }';
        $elements[$nftTable . '_' . $protocol] = $ports;
    }

    $lines[] = '    chain panel {';
    $stages = [
        ['privSet', 'return'],
        ['denySet', 'drop'],
        ['allowSet', 'return'],
        ['asnSet', 'return'],
        ['set', 'return'],
    ];
    foreach ($stages as [$key, $verdict]) {
        foreach ($families as $version => $family) {
            $lines[] = '        ' . ($version == 4 ? 'ip' : 'ip6') . ' saddr @' . $family[$key] . ' ' . $verdict;
        }
    }
    if ($logDropped) {
        $lines[] = '        limit rate 5/minute burst 5 packets log prefix "lms-restrict-ebok: "';
    }
    $lines[] = '        drop';
    $lines[] = '    }';

    $lines[] = '    chain input {';
    $lines[] = '        type filter hook input priority -1; policy accept;';
    foreach ($portSets as $protocol => $ports) {
        if (empty($ports)) {
            continue;
        }
        foreach ($families as $version => $family) {
            if (empty($destIps[$version])) {
                continue;
            }
            $lines[] = '        ' . ($version == 4 ? 'ip' : 'ip6') . ' daddr @' . $family['dstSet']
                . ' ' . $protocol . ' dport @' . $nftTable . '_' . $protocol . ' jump panel';
        }
    }
    $lines[] = '    }';
    $lines[] = '}';

    foreach ($elements as $setName => $items) {
        foreach (array_chunk($items, 1000) as $chunk) {
            $lines[] = 'add element ' . $table . ' ' . $setName . ' { ' . implode(', ', $chunk) . ' }';
        }
    }

    return implode("\n", $lines) . "\n";
}

function applyNftables($settings)
{
    global $families, $privateNets;

    $intervalSets = [];
    $destIps = [];
    foreach ($families as $version => $family) {
        $denyNets = filterPrivateEntries($settings['blacklist'][$version], $version, $privateNets[$version], 'blacklist');
        $intervalSets[$family['privSet']] = ['version' => $version, 'nets' => nftNormalizeNets($privateNets[$version], $version)];
        $intervalSets[$family['denySet']] = ['version' => $version, 'nets' => nftNormalizeNets($denyNets, $version)];
        $intervalSets[$family['allowSet']] = ['version' => $version, 'nets' => nftNormalizeNets($settings['whitelist'][$version], $version)];
        $intervalSets[$family['asnSet']] = ['version' => $version, 'nets' => nftNormalizeNets($settings['asnNets'][$version], $version)];
        $intervalSets[$family['set']] = ['version' => $version, 'nets' => nftNormalizeNets($settings['ripeNets'][$version], $version)];
        $destIps[$version] = $settings['destIps'][$version];
    }

    $rulesetFile = rulesetFile($settings['stateDir']);
    stageFile($rulesetFile, buildNftRuleset($families, $intervalSets, $destIps, $settings['tcpPorts'], $settings['udpPorts'], $settings['logDropped']));
    exec('nft -f ' . escapeshellarg($rulesetFile . '.new') . ' 2>&1', $output, $code);
    if ($code) {
        updateFailed('nft failed: ' . implode(' ', array_slice($output, 0, 5)));
    }

    foreach ($families as $version => $family) {
        syslog(
            LOG_NOTICE,
            ($settings['strict'] ? 'enabled' : 'updated')
            . (empty($destIps[$version]) ? '' : ' for ' . implode(', ', $destIps[$version]))
            . ': ' . count($settings['ripeNets'][$version]) . ' IPv' . $version . ' country entries (' . implode(',', $settings['countries']) . ')'
        );
    }
}

function ensureDirectory($path)
{
    if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
        fail('cannot create directory ' . $path);
    }
    $htaccess = $path . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($htaccess) && file_put_contents($htaccess, 'Require all denied' . PHP_EOL) === false) {
        fail('cannot write ' . $htaccess);
    }
}

function stateFile($stateDir)
{
    return $stateDir . DIRECTORY_SEPARATOR . 'enabled';
}

function countryNetsFile($stateDir)
{
    return $stateDir . DIRECTORY_SEPARATOR . 'country-nets.json';
}

function rulesetFile($stateDir)
{
    return $stateDir . DIRECTORY_SEPARATOR . 'ruleset.nft';
}

function readState($stateDir)
{
    $file = stateFile($stateDir);
    if (!is_readable($file)) {
        return null;
    }
    $state = json_decode(file_get_contents($file), true);
    if (!is_array($state)) {
        fail('invalid state file ' . $file);
    }
    return $state;
}

function writeState($stateDir, $state)
{
    ensureDirectory($stateDir);
    $file = stateFile($stateDir);
    $tmp = $file . '.tmp';
    if (file_put_contents($tmp, json_encode($state)) === false) {
        fail('cannot write state file ' . $file);
    }
    if (!rename($tmp, $file)) {
        unlink($tmp);
        fail('cannot write state file ' . $file);
    }
}

function removeState($stateDir)
{
    $file = stateFile($stateDir);
    if (file_exists($file) && !unlink($file)) {
        fail('cannot remove state file ' . $file);
    }
}

function getPanelIps($lms, $divisionIds = null, $strict = true)
{
    $divisions = $lms->GetDivisions();
    if (empty($divisions)) {
        $divisions = [];
    }

    if ($divisionIds !== null) {
        $selected = [];
        $missing = [];
        $withoutUrl = [];
        foreach ($divisionIds as $divisionId) {
            if (!isset($divisions[$divisionId])) {
                $missing[] = $divisionId;
                continue;
            }
            $selected[$divisionId] = $divisions[$divisionId];
            if (empty($divisions[$divisionId]['userpanel_url'])) {
                $withoutUrl[] = $divisionId;
            }
        }
        if (!empty($missing)) {
            if ($strict) {
                fail('division(s) not found: ' . implode(', ', $missing));
            }
            syslog(LOG_WARNING, 'division(s) not found: ' . implode(', ', $missing));
        }
        if (!empty($withoutUrl)) {
            if ($strict) {
                fail('specified division(s) have no userpanel_url set: ' . implode(', ', $withoutUrl));
            }
            syslog(LOG_WARNING, 'specified division(s) have no userpanel_url set: ' . implode(', ', $withoutUrl));
        }
        $divisions = $selected;
    }

    $hosts = [];
    foreach ($divisions as $division) {
        if (empty($division['userpanel_url'])) {
            continue;
        }
        $url = trim($division['userpanel_url']);
        $parts = parse_url($url);
        if (empty($parts['host'])) {
            $parts = parse_url('https://' . $url);
        }
        if (empty($parts['host'])) {
            continue;
        }
        $host = strtolower($parts['host']);
        $host = preg_replace('/^\[(.*)\]$/', '\1', $host);
        $hosts[$host] = true;
    }
    if (empty($hosts)) {
        fail('no division has userpanel_url set');
    }

    $ips = [4 => [], 6 => []];
    foreach (array_keys($hosts) as $host) {
        if (check_ip($host)) {
            $ips[4][$host] = true;
            continue;
        }
        if (check_ipv6($host)) {
            $ips[6][$host] = true;
            continue;
        }
        $records = @dns_get_record($host, DNS_A);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip']) && check_ip($record['ip'])) {
                    $ips[4][$record['ip']] = true;
                }
            }
        }
        $records = @dns_get_record($host, DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ipv6']) && check_ipv6($record['ipv6'])) {
                    $ips[6][$record['ipv6']] = true;
                }
            }
        }
    }

    $ips[4] = array_keys($ips[4]);
    $ips[6] = array_keys($ips[6]);
    if (empty($ips[4]) && empty($ips[6])) {
        fail('cannot resolve any address for userpanel host(s): ' . implode(', ', array_keys($hosts)));
    }

    return [
        'hosts' => array_keys($hosts),
        'ips' => $ips,
    ];
}

function parseRipeData($data, $countries)
{
    $countryMap = array_flip($countries);
    $nets = [4 => [], 6 => []];
    foreach (explode("\n", $data) as $line) {
        $row = explode('|', trim($line));
        if (count($row) < 7 || !isset($countryMap[$row[1]]) || ($row[6] != 'allocated' && $row[6] != 'assigned')) {
            continue;
        }
        if ($row[2] == 'ipv4' && check_ip($row[3])) {
            $start = ip2long($row[3]);
            $nets[4][] = $row[3] . '-' . long2ip($start + intval($row[4]) - 1);
        } elseif ($row[2] == 'ipv6' && check_ipv6($row[3])) {
            $nets[6][] = $row[3] . '/' . intval($row[4]);
        }
    }
    return $nets;
}

function ripeDataError($data, $nets, $countries)
{
    if (substr_count($data, "\n") < 10000) {
        return 'RIPE list is too short';
    }
    if (in_array('PL', $countries, true) && count($nets[4]) < 1000) {
        return 'RIPE list has too few PL entries';
    }
    foreach ($countries as $country) {
        if (strpos($data, '|' . $country . '|ipv') === false) {
            return 'RIPE list has no entries for ' . $country;
        }
    }
    return null;
}

function countryNetsJson($nets, $countries)
{
    sort($countries);
    $ranges = [];
    foreach ($nets[4] as $range) {
        [$start, $end] = explode('-', $range);
        $ranges[] = [ip2long($start), ip2long($end)];
    }
    return json_encode(['countries' => $countries, 4 => $ranges, 6 => $nets[6]]);
}

function loadRipeNets($ripeUrl, $countries, $file)
{
    $timeout = ini_set('default_socket_timeout', '30');
    $data = @file_get_contents($ripeUrl);
    if ($timeout !== false) {
        ini_set('default_socket_timeout', $timeout);
    }
    if ($data === false) {
        updateFailed('cannot download ' . $ripeUrl);
    }

    $nets = parseRipeData($data, $countries);
    $error = ripeDataError($data, $nets, $countries);
    if ($error !== null) {
        updateFailed($error);
    }
    stageFile($file, countryNetsJson($nets, $countries));

    return $nets;
}

function fetchJson($url)
{
    $context = stream_context_create([
        'http' => [
            'timeout' => 30,
            'header' => "User-Agent: lms-restrict-ebok\r\n",
        ],
    ]);
    $data = @file_get_contents($url, false, $context);
    if ($data === false) {
        return null;
    }
    $json = json_decode($data, true);
    return is_array($json) ? $json : null;
}

function parseAsns($value)
{
    $items = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
    if (empty($items)) {
        return [];
    }
    $raw = [];
    foreach ($items as $item) {
        if (!preg_match('/^(?:AS|as)?([0-9]+)$/', $item, $match)) {
            fail('invalid userpanel.restrict_asn entry: ' . $item);
        }
        $raw[] = $match[1];
    }
    $filtered = Utils::filterIntegers($raw);
    $asns = [];
    foreach ($filtered as $asn) {
        $asn = intval($asn);
        if ($asn < 1) {
            fail('invalid userpanel.restrict_asn entry: ' . $asn);
        }
        $asns[$asn] = $asn;
    }
    if (count($asns) != count($raw)) {
        fail('invalid userpanel.restrict_asn value');
    }
    return array_values($asns);
}

function extractAnnouncedPrefixes($json)
{
    if (!is_array($json) || empty($json['data']['prefixes']) || !is_array($json['data']['prefixes'])) {
        return null;
    }
    $prefixes = [];
    foreach ($json['data']['prefixes'] as $entry) {
        if (!empty($entry['prefix'])) {
            $prefixes[] = $entry['prefix'];
        }
    }
    return $prefixes;
}

function detectAsns($panelIps, $privateNets)
{
    $asns = [];
    foreach ([4, 6] as $version) {
        foreach ($panelIps[$version] as $ip) {
            if (netIsPrivate($ip, $version, $privateNets[$version])) {
                continue;
            }
            $json = fetchJson('https://stat.ripe.net/data/network-info/data.json?resource=' . rawurlencode($ip));
            if (!is_array($json) || !isset($json['data']['asns']) || !is_array($json['data']['asns'])) {
                syslog(LOG_ERR, 'cannot detect ASN for ' . $ip);
                return null;
            }
            foreach ($json['data']['asns'] as $asn) {
                if (preg_match('/^(?:AS|as)?([0-9]+)$/', (string) $asn, $match)) {
                    $asnId = intval($match[1]);
                    if ($asnId > 0) {
                        $asns[$asnId] = $asnId;
                    }
                }
            }
        }
    }
    return array_values($asns);
}

function loadAsnPrefixes($asns, $stateDir, $label)
{
    $nets = [4 => [], 6 => []];
    foreach ($asns as $asn) {
        $json = fetchJson('https://stat.ripe.net/data/announced-prefixes/data.json?resource=AS' . intval($asn));
        $prefixes = extractAnnouncedPrefixes($json);
        $valid = [];
        foreach (empty($prefixes) ? [] : $prefixes as $prefix) {
            if (check_cidr($prefix)) {
                $valid[] = $prefix;
            }
        }
        if (empty($valid)) {
            updateFailed('cannot load announced prefixes for ' . $label . ' AS' . $asn);
        }
        stageFile($stateDir . DIRECTORY_SEPARATOR . 'asn-AS' . intval($asn) . '-prefixes.json', json_encode($json));
        foreach ($valid as $prefix) {
            $version = check_ip(explode('/', $prefix)[0]) ? 4 : 6;
            $nets[$version][$prefix] = $prefix;
        }
    }
    return [
        4 => array_values($nets[4]),
        6 => array_values($nets[6]),
    ];
}

function applyRestrictions($lms, $divisionIds, $stateDir, $whitelist, $blacklist, $strict, $applyFirewall = true)
{
    global $ripeUrl, $privateNets;

    if ($whitelist === null) {
        $whitelist = parseIpList(ConfigHelper::getConfig('userpanel.restrict_whitelist', '', true), 'userpanel.restrict_whitelist');
    }
    if ($blacklist === null) {
        $blacklist = parseIpList(ConfigHelper::getConfig('userpanel.restrict_blacklist', '', true), 'userpanel.restrict_blacklist', true);
    }

    $destIps = parseDestIps(ConfigHelper::getConfig('userpanel.restrict_ip', '', true));
    $countries = parseCountries(ConfigHelper::getConfig('userpanel.restrict_countries', 'PL'));
    $tcpPorts = parsePorts(ConfigHelper::getConfig('userpanel.restrict_ports', '80,443'), 'userpanel.restrict_ports');
    $udpPorts = parsePorts(ConfigHelper::getConfig('userpanel.restrict_udp_ports', '443', true), 'userpanel.restrict_udp_ports', true);
    if (empty($tcpPorts) && empty($udpPorts)) {
        fail('no ports configured in userpanel.restrict_ports or userpanel.restrict_udp_ports');
    }
    $logDropped = ConfigHelper::checkConfig('userpanel.restrict_log', false);

    ensureDirectory($stateDir);
    $ripeNets = loadRipeNets($ripeUrl, $countries, countryNetsFile($stateDir));

    $asns = parseAsns(ConfigHelper::getConfig('userpanel.restrict_asn', '', true));
    if (empty($asns)) {
        $asns = detectAsns(empty($destIps[4]) && empty($destIps[6]) ? getPanelIps($lms, $divisionIds, $strict)['ips'] : $destIps, $privateNets);
        if ($asns === null) {
            updateFailed('cannot detect operator ASN, set userpanel.restrict_asn');
        }
        if (empty($asns)) {
            syslog(LOG_WARNING, 'no operator ASN detected from userpanel addresses');
        }
    }
    $asnNets = loadAsnPrefixes($asns, $stateDir, 'operator');
    stageFile($stateDir . DIRECTORY_SEPARATOR . 'operator-asns.json', json_encode($asns));

    if (!empty($blacklist['asns'])) {
        $denyAsnNets = loadAsnPrefixes($blacklist['asns'], $stateDir, 'blacklisted');
        $blacklist[4] = array_merge($blacklist[4], $denyAsnNets[4]);
        $blacklist[6] = array_merge($blacklist[6], $denyAsnNets[6]);
    }

    if (!$applyFirewall) {
        commitStagedFiles();
        syslog(LOG_NOTICE, 'fetched country networks and ASN prefixes');
        return;
    }

    applyNftables([
        'stateDir' => $stateDir,
        'destIps' => $destIps,
        'ripeNets' => $ripeNets,
        'asnNets' => $asnNets,
        'whitelist' => $whitelist,
        'blacklist' => $blacklist,
        'tcpPorts' => $tcpPorts,
        'udpPorts' => $udpPorts,
        'countries' => $countries,
        'logDropped' => $logDropped,
        'strict' => $strict,
    ]);
    commitStagedFiles();

    writeState($stateDir, [
        'divisionIds' => $divisionIds,
        'asns' => $asns,
    ]);
}

$families = [
    4 => [
        'set' => 'lms_userpanel_cc4',
        'allowSet' => 'lms_userpanel_allow4',
        'denySet' => 'lms_userpanel_deny4',
        'privSet' => 'lms_userpanel_priv4',
        'asnSet' => 'lms_userpanel_asn4',
        'dstSet' => 'lms_userpanel_dst4',
    ],
    6 => [
        'set' => 'lms_userpanel_cc6',
        'allowSet' => 'lms_userpanel_allow6',
        'denySet' => 'lms_userpanel_deny6',
        'privSet' => 'lms_userpanel_priv6',
        'asnSet' => 'lms_userpanel_asn6',
        'dstSet' => 'lms_userpanel_dst6',
    ],
];

$stateDir = ($CONFIG['directories']['userpanel_dir'] ?? SYS_DIR . DIRECTORY_SEPARATOR . 'userpanel') . DIRECTORY_SEPARATOR . 'restrict-ebok';
$stagedFiles = [];
if (is_dir($stateDir) && (fileperms($stateDir) & 0022)) {
    fail('directory ' . $stateDir . ' must not be group or world writable');
}

$divisionIds = null;
if (isset($options['divisionid'])) {
    $divisionIds = parseDivisionIds($options['divisionid']);
}

$whitelist = null;
if (array_key_exists('whitelist', $options)) {
    $whitelist = parseIpList($options['whitelist'] === false ? '' : $options['whitelist'], '--whitelist');
}

$blacklist = null;
if (array_key_exists('blacklist', $options)) {
    $blacklist = parseIpList($options['blacklist'] === false ? '' : $options['blacklist'], '--blacklist', true);
}

$lock = fopen('/run/lms-restrict-ebok.lock', 'c');
if (!$lock) {
    fail('cannot open lock file /run/lms-restrict-ebok.lock');
}
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    fail('already running');
}

$state = readState($stateDir);

if ($action == 'status') {
    echo 'state: ' . ($state === null ? 'disabled' : 'enabled') . ' (' . stateFile($stateDir) . ')' . PHP_EOL;
    $stateAsns = ($state !== null && !empty($state['asns'])) ? $state['asns'] : [];
    echo 'asn: ' . (empty($stateAsns) ? 'none' : 'AS' . implode(', AS', $stateAsns)) . PHP_EOL;
    $nftActive = nftTableExists();
    $nftCounts = [];
    foreach ($families as $family) {
        foreach (['privSet', 'denySet', 'allowSet', 'asnSet', 'set'] as $key) {
            $nftCounts[] = $family[$key] . ': ' . ($nftActive ? nftSetCount($family[$key]) : 0) . ' entries';
        }
    }
    echo 'nftables: ' . ($nftActive ? 'enabled (table inet ' . $nftTable . ')' : 'disabled')
        . ', ' . implode(', ', $nftCounts) . PHP_EOL;
    if ($state !== null && !$nftActive) {
        echo 'rules missing, run --update to restore after reboot' . PHP_EOL;
    }
    exit(0);
}

if ($action == 'disable') {
    removeNftables();
    removeState($stateDir);
    if (file_exists(rulesetFile($stateDir))) {
        unlink(rulesetFile($stateDir));
    }
    syslog(LOG_NOTICE, 'disabled');
    exit(0);
}

if ($action == 'fetch') {
    if ($divisionIds === null && $state !== null && array_key_exists('divisionIds', $state)) {
        $divisionIds = $state['divisionIds'];
    }
    applyRestrictions($LMS, $divisionIds, $stateDir, $whitelist, $blacklist, false, false);
    exit(0);
}

$restrictIps = parseDestIps(ConfigHelper::getConfig('userpanel.restrict_ip', '', true));
if (empty($restrictIps[4]) && empty($restrictIps[6])) {
    fail('userpanel.restrict_ip is not set: nftables rules are applied only to a dedicated userpanel address;'
        . ' for an address shared with other sites filter in the reverse proxy or in the application');
}

if ($action != 'init') {
    if ($state === null) {
        fail('not initialized or disabled, run with --init first');
    }
    $divisionIds = array_key_exists('divisionIds', $state) ? $state['divisionIds'] : null;
}

applyRestrictions($LMS, $divisionIds, $stateDir, $whitelist, $blacklist, $action == 'init');
