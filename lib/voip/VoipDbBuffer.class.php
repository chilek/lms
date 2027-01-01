<?php

/*!
 * \class VoipDbBuffer
 * \brief Class responsibile for optimize SQL queries to database.
 */
class VoipDbBuffer
{
    private const PHONE_NUMBER_PATTERN = '\+?[0-9]+';
    private const CALLER_PATTERN = '(?:' . self::PHONE_NUMBER_PATTERN . '|C[0-9]+|(?i:anonymous|unavailable)[^"\r\n]*)';

    /*!
     * \brief Container for cdr records.
     */
    private $cdr_container = array();

    /*!
     * \brief Used customer tariff rule states.
     * Units are summed and for excluding multiple UPDATE
     * queries for that same voip account id.
     */
    private $used_rules = array();

    /*!
     * \brief Method of providing information for the class.
     */
    private $provider = null;

    /*!
     * \brief Container for estimate class.
     */
    private $estimate = null;

    /*!
     * \brief Pattern for changing cdr text to array.
     */
    private $pattern = '';

    public function __construct(VoipDataProvider $p)
    {
        $this->provider = $p;
        $this->estimate = new Estimate($p);

        // Quoted CSV fields may contain doubled quotes, but must not consume adjacent columns.
        $quotedField = '(?:[^"\r\n]|"")*+';
        $this->pattern = '/\A' . ConfigHelper::getConfig('voip.cdr_billing_record_format', '"(?<caller>' . self::CALLER_PATTERN . ')",' .
                         '"' . $quotedField . '",' .
                         '"(?<callee>' . self::PHONE_NUMBER_PATTERN . ')",' .
                         '"(?<call_type>(?:incoming|outgoing)' . $quotedField . ')",' .
                         '"' . $quotedField . '",' .
                         '"' . $quotedField . '",' .
                         '"' . $quotedField . '",' .
                         '"' . $quotedField . '",' .
                         '"' . $quotedField . '",' .
                         '"(?<call_start>(?<call_start_year>[0-9]{4})-(?<call_start_month>[0-9]{2})-(?<call_start_day>[0-9]{2}) (?<call_start_hour>[0-9]{2}):(?<call_start_min>[0-9]{2}):(?<call_start_sec>[0-9]{2}))",' .
                         '(?:"(?<call_answer>(?<call_answer_year>[0-9]{4})-(?<call_answer_month>[0-9]{2})-(?<call_answer_day>[0-9]{2}) (?<call_answer_hour>[0-9]{2}):(?<call_answer_min>[0-9]{2}):(?<call_answer_sec>[0-9]{2}))")?,' .
                         '"(?<call_end>(?<call_end_year>[0-9]{4})-(?<call_end_month>[0-9]{2})-(?<call_end_day>[0-9]{2}) (?<call_end_hour>[0-9]{2}):(?<call_end_min>[0-9]{2}):(?<call_end_sec>[0-9]{2}))",(?<totaltime>[0-9]*),(?<billedtime>[0-9]*),' .
                         '"(?<call_status>' . $quotedField . ')",' .
                         '"' . $quotedField . '",' .
                         '"(?<uniqueid>' . $quotedField . ')"(?:,[^\r\n]*)?') . '(?:\r?\n)?\z/';
    }

    /*!
     * \brief Add CDR record to list.
     *
     * \param  array/string $c cdr data
     * \return boolean         when all good
     * \return string       $e error message
     */
    public function appendCdr($c)
    {
        $cdr = is_string($c) ? $this->parseRecord($c) : $c;
        if (!is_array($cdr)) {
            return 'CDR record has incorrect format.';
        }

        $cdr['call_type']   = $this->parseCallType($cdr['call_type'] ?? '');
        $cdr['call_status'] = $this->parseCallStatus($cdr['call_status'] ?? '');

        // Validate before normalizing numbers or looking up customers and tariffs.
        if (($error = $this->validRecord($cdr)) !== true) {
            return $error;
        }

        // Match the dialplan: remove only the international '+' marker from numbers.
        $cdr['caller'] = self::normalizeCaller((string) $cdr['caller']);
        $cdr['callee'] = ltrim((string) $cdr['callee'], '+');

        $this->cdr_container[] = $cdr;
        return true;
    }

    private function rateCdr(array $cdr): array
    {
        $cdr['price'] = 0;
        if ($cdr['call_type'] === BILLING_RECORD_DIRECTION_OUTGOING && $cdr['billedtime'] > 0) {
            $info = $this->estimate->getCallCost($cdr['caller'], $cdr['callee'], $cdr['billedtime'], $this->used_rules);
            $cdr['price'] = $info['price'];
            foreach ($info['used_rules'] as $rule) {
                $accountId = $rule['voip_acc_id'];
                $ruleId = $rule['rule_id'];
                if (isset($this->used_rules[$accountId][$ruleId])) {
                    $this->used_rules[$accountId][$ruleId]['used_units'] += $rule['used_units'];
                } else {
                    $this->used_rules[$accountId][$ruleId] = $rule;
                }
            }
        }

        return $cdr;
    }

    private static function normalizeCaller(string $caller): string
    {
        $caller = ltrim($caller, '+');
        if (preg_match('/\A(anonymous|unavailable)/i', $caller, $match)) {
            return strtolower($match[1]);
        }

        return $caller;
    }

    private function sameCall(array $left, array $right): bool
    {
        return self::normalizeCaller($left['caller']) === $right['caller']
            && ltrim($left['callee'], '+') === $right['callee']
            && $left['call_start'] == $right['call_start']
            && $left['totaltime'] == $right['totaltime']
            && $left['billedtime'] == $right['billedtime']
            && $left['call_status'] == $right['call_status'];
    }

    private function pendingRecords(LMSDBInterface $db): array|false
    {
        $seen = [];
        $pending = [];
        foreach ($this->cdr_container as $index => $cdr) {
            $direction = $cdr['call_type'];
            $id = $cdr['uniqueid'];
            if (isset($seen[$direction][$id])) {
                $existing = $seen[$direction][$id];
            } else {
                if ($db->Execute(
                    'SELECT caller, callee, call_start_time AS call_start, totaltime, billedtime, status AS call_status
                    FROM voip_cdr WHERE direction = ? AND uniqueid = ?',
                    [$direction, $id]
                ) === false) {
                    return false;
                }

                $existing = $db->GetRow();
                $seen[$direction][$id] = $existing ?: $cdr;
                if (!$existing) {
                    $pending[] = $cdr;
                    continue;
                }
            }

            if (!$this->sameCall($existing, $cdr)) {
                throw new UnexpectedValueException('Conflicting CDR data for record ' . ($index + 1) . '.');
            }
        }

        return $pending;
    }

    /*!
     * \brief Add used tariff rule units to list.
     *
     * \param int $v_id voip account id
     * \param int $r_id tariff rule id
     * \param int $u    used units
     */
    public function appendRuleState($v_id, $r_id, $u)
    {
        if (isset($this->rule_states[$v_id][$r_id])) {
            $this->rule_states[$v_id][$r_id] += $u;
        } else {
            $this->rule_states[$v_id][$r_id] = $u;
        }
    }

    /**
     * Saves the batch and returns the number of skipped duplicates, or false on a database error.
     */
    public function insert(): int|false
    {
        if (!$this->cdr_container) {
            return 0;
        }

        $db = LMSDB::getInstance();
        // Another writer may insert the same CDR without taking the import lock.
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            if ($db->BeginTrans() === false) {
                return false;
            }

            $locked = false;
            $committed = false;
            try {
                // Serialize importers from duplicate detection through rating and commit.
                $lock = $db->LockByHandle(LOCK_VOIP_CDR_IMPORT);
                $locked = $db->GetDbType() === LMSDB::POSTGRESQL
                    ? $lock !== false
                    : (int) $lock === 1;
                if (!$locked) {
                    return false;
                }

                $records = $this->pendingRecords($db);
                if ($records === false) {
                    return false;
                }

                $this->used_rules = [];
                if ($records && !$this->saveRecords($db, $records)) {
                    $errors = $db->GetErrors();
                    $lastError = end($errors);
                    if ($attempt === 0 && $this->isCdrDuplicateError($lastError['error'] ?? '')) {
                        continue;
                    }
                    return false;
                }

                if ($db->CommitTrans() === false) {
                    return false;
                }
                $committed = true;
                $skipped = count($this->cdr_container) - count($records);
                $this->cdr_container = [];
                return $skipped;
            } catch (UnexpectedValueException $e) {
                throw $e;
            } catch (Exception $e) {
                if ($attempt === 0 && $this->isCdrDuplicateError($e->getMessage())) {
                    continue;
                }
                return false;
            } finally {
                $this->used_rules = [];
                if (!$committed) {
                    $db->RollbackTrans();
                }
                if ($locked) {
                    $db->UnLockByHandle(LOCK_VOIP_CDR_IMPORT);
                }
            }
        }
        return false;
    }

    private function isCdrDuplicateError(string $message): bool
    {
        return str_contains($message, 'voip_cdr_direction_uniqueid_ukey');
    }

    private function saveRecords(LMSDBInterface $db, array $records): bool
    {
        $P         = $this->provider;
        $insert    = array();
        $args      = [];
        $cust_load = array();

        foreach ($records as $record) {
            $c = $this->rateCdr($record);
            $caller    = $P->getCustomerByPhone($c['caller']);
            if (empty($caller)) {
                $caller['phone'] = $c['caller'];
            }
            $callee    = $P->getCustomerByPhone($c['callee']);
            if (empty($callee)) {
                $callee['phone'] = $c['callee'];
            }
            $caller_gr = $P->getPrefixGroupName($caller['phone'], $caller['tariffid']);
            $callee_gr = $P->getPrefixGroupName($callee['phone'], $caller['tariffid']);

            $insert[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
            array_push(
                $args,
                $c['caller'],
                $c['callee'],
                $c['call_start'],
                $c['totaltime'],
                $c['billedtime'],
                $c['price'],
                $c['call_status'],
                $c['call_type'],
                $caller['voipaccountid'] ?: null,
                $callee['voipaccountid'] ?: null,
                (int) $caller['flags'],
                (int) $callee['flags'],
                $caller_gr ?: null,
                $callee_gr ?: null,
                $c['uniqueid']
            );

            if ($c['price'] > 0) {
                if (isset($cust_load[$caller['voipaccountid']])) {
                    $cust_load[$caller['voipaccountid']] += $c['price'];
                } else {
                    $cust_load[$caller['voipaccountid']] = $c['price'];
                }
            }
        }

        //insert cdr records
        if ($db->Execute('INSERT INTO voip_cdr
                         (caller, callee, call_start_time, totaltime, billedtime,
                          price, status, direction, callervoipaccountid, calleevoipaccountid, caller_flags,
                          callee_flags, caller_prefix_group, callee_prefix_group, uniqueid)
                      VALUES ' . implode(',', $insert), $args) === false) {
            return false;
        }

        //update customer account balance
        foreach ($cust_load as $k => $v) {
            if ($db->Execute('UPDATE voipaccounts SET balance = balance - ? WHERE id = ?', [$v, $k]) === false) {
                return false;
            }
        }

        //update customer tariff rules
        $new_rules = array();
        foreach ($this->used_rules as $rule_list) {
            foreach ($rule_list as $r) {
                if ($db->Execute(
                    'SELECT 1 FROM voip_rule_states WHERE voip_account_id = ? AND rule_id = ?',
                    array($r['voip_acc_id'], $r['rule_id'])
                ) === false) {
                    return false;
                }

                if ($db->GetOne()) {
                    if ($db->Execute(
                        'UPDATE voip_rule_states SET units_left = units_left - ?
                        WHERE voip_account_id = ? AND rule_id = ?',
                        array($r['used_units'], $r['voip_acc_id'], $r['rule_id'])
                    ) === false) {
                        return false;
                    }
                } else {
                    $new_rules[] = '(' . $r['voip_acc_id'] . ','
                                       . $r['rule_id']     . ','
                                       . ($r['rule_units']-$r['used_units']) . ')';
                }
            }
        }

        return !$new_rules || $db->Execute('INSERT INTO voip_rule_states
                              (voip_account_id, rule_id, units_left)
                          VALUES ' . implode(',', $new_rules)) !== false;
    }

    /*!
     * \brief Change call type (string) to defined number (int).
     *
     * \param string $type call type
     * \return int       number assigned to call type
     * \return exception when can't match string to call type
     */
    public function parseCallType($type)
    {
        if (preg_match("/incoming/i", $type)) {
            return BILLING_RECORD_DIRECTION_INCOMING;
        }

        if (preg_match("/outgoing/i", $type)) {
            return BILLING_RECORD_DIRECTION_OUTGOING;
        }

        return 'incorrect';
    }

    /*!
     * \brief Change call status (string) to defined number (int).
     *
     * \param string $type call type
     * \return int number assigned to call status
     * \return php_function die when can't match string to call type
     */
    public function parseCallStatus($type)
    {
        if (preg_match("/busy/i", $type)) {
            return BILLING_RECORD_STATUS_BUSY;
        }

        if (preg_match("/answered/i", $type)) {
            return BILLING_RECORD_STATUS_ANSWERED;
        }

        if (preg_match("/(noanswer|no answer)/i", $type)) {
            return BILLING_RECORD_STATUS_NO_ANSWER;
        }

        if (preg_match("/fail/i", $type)) {
            return BILLING_RECORD_STATUS_SERVER_FAILED;
        }

        return 'incorrect';
    }

    /*!
     * \brief Change text to asociative array.
     *
     * \param  string $r string to parse
     * \return array|false associative array with parameters, or false for an invalid record
     */
    private function parseRecord($r)
    {
        if (preg_match($this->pattern, $r, $matches) !== 1) {
            return false;
        }

        $matches['call_start'] = mktime(
            $matches['call_start_hour'],
            $matches['call_start_min'],
            $matches['call_start_sec'],
            $matches['call_start_month'],
            $matches['call_start_day'],
            $matches['call_start_year']
        );

        foreach ($matches as $k => $v) {
            if (is_numeric($k)) {
                unset($matches[$k]);
            } else if (!$v && $k !== 'caller' && $k !== 'callee') {
                $matches[$k] = 0;
            }
        }

        return $matches;
    }

    /*!
     * \brief Valid array with cdr data.
     *
     * \param  array  $r cdr record
     * \return true      when everything is fine
     * \return string    first founded error description
     */
    private function validRecord($r)
    {

        if (!isset($r['caller']) || $r['caller'] === '') {
            return "Caller phone number isn't set.";
        }
        if ((!is_string($r['caller']) && !is_int($r['caller']))
            || !preg_match('/\A' . self::CALLER_PATTERN . '\z/', (string) $r['caller'])
        ) {
            return "Caller phone number has incorrect format.";
        }

        if (!isset($r['callee']) || $r['callee'] === '') {
            return "Callee phone number isn't set.";
        }
        if ((!is_string($r['callee']) && !is_int($r['callee']))
            || !preg_match('/\A' . self::PHONE_NUMBER_PATTERN . '\z/', (string) $r['callee'])
        ) {
            return "Callee phone number has incorrect format.";
        }

        if (empty($r['call_type'])) {
            return "Call type isn't set.";
        } else if (!is_int($r['call_type'])) {
            return "Call type has incorrect format.";
        }

        if (!isset($r['call_start'])) {
            return "Call start isn't set.";
        } else if (!is_numeric($r['call_start'])) {
            return "Call start time has incorrect format.";
        }

        if (!isset($r['totaltime'])) {
            return "Totaltime isn't set.";
        } else if (!is_numeric($r['totaltime'])) {
            return "Totaltime has incorrect format.";
        }

        if (!isset($r['billedtime'])) {
            return "Billedtime isn't set.";
        } else if (!is_numeric($r['billedtime'])) {
            return "Billedtime has incorrect format.";
        }

        if (empty($r['uniqueid'])) {
            return "Call unique id isn't set.";
        } else if (!preg_match('/\A[0-9]+\.[0-9]+\z/', $r['uniqueid'])) {
            return "Call unique id has incorrect format.";
        }

        return true;
    }
}
