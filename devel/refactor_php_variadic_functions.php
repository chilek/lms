<?php

if ($argc < 2) {
    die("Usage: php refactor_php_variadic_functions.php <file|directory> [--dry-run]\n");
}

$path = $argv[1];
$dryRun = in_array('--dry-run', $argv);

$files = [];

if (is_link($path)) {
    die("Skipping symbolic link.\n");
}

if (is_file($path) && substr($path, -4) === '.php') {
    $files[] = $path;
} else {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $file): bool {
                return !$file->isLink()
                    && (!$file->isDir() || !in_array($file->getFilename(), ['.git', 'vendor', 'node_modules', 'templates_c', 'cache', 'xajax'], true));
            }
        )
    );
    foreach ($iterator as $file) {
        $filePath = $file->getPathname();
        if ($file->isFile() && substr($filePath, -4) === '.php') {
            $files[] = $filePath;
        }
    }
}

$funcsChained = ['isset'];
$funcsStandalone = ['var_dump'];
$funcsTarget = ['array_push'];
$funcsReassign = ['array_merge', 'array_merge_recursive', 'array_intersect', 'array_intersect_assoc',
                  'array_intersect_key', 'array_diff', 'array_diff_assoc', 'array_diff_key', 'max', 'min'];

function getTokenValue($t)
{
    return is_string($t) ? $t : $t[1];
}

function skipWhitespaceAndComments($tokens, &$idx, $count)
{
    while ($idx < $count && is_array($tokens[$idx]) && in_array($tokens[$idx][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
        $idx++;
    }
}

function skipWhitespaceAndCommentsBack($tokens, &$idx)
{
    while ($idx >= 0 && is_array($tokens[$idx]) && in_array($tokens[$idx][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
        $idx--;
    }
}

function isNegationToken($t)
{
    if ($t === '!') {
        return true;
    }
    return is_array($t) && $t[0] === T_STRING && strtolower($t[1]) === 'not';
}

function formatNegationPrefix($negToken)
{
    if ($negToken === null) {
        return '';
    }
    if ($negToken === '!') {
        return '!';
    }
    return getTokenValue($negToken) . ' ';
}

function isChainedCallToken($t, $funcName)
{
    if (!is_array($t)) {
        return false;
    }
    if (strtolower($funcName) === 'isset') {
        return $t[0] == T_ISSET;
    }
    return $t[0] == T_STRING && strtolower(getTokenValue($t)) === strtolower($funcName);
}

function parseFunctionCall($tokens, $startIdx, $count)
{
    $idx = $startIdx;
    $idx++;
    skipWhitespaceAndComments($tokens, $idx, $count);
    if ($idx >= $count || getTokenValue($tokens[$idx]) !== '(') {
        return null;
    }
    $idx++;
    
    $args = [];
    $currentArg = [];
    $parenDepth = 1;
    
    while ($idx < $count) {
        $t = $tokens[$idx];
        $tval = getTokenValue($t);

        // Unpacked or named arguments cannot safely be combined with later calls.
        if (is_array($t) && $t[0] === T_ELLIPSIS) {
            return null;
        }
        if ($parenDepth === 1 && $t === ':') {
            $argIdx = 0;
            $argCount = count($currentArg);
            skipWhitespaceAndComments($currentArg, $argIdx, $argCount);
            if ($argIdx < $argCount) {
                $argIdx++;
                skipWhitespaceAndComments($currentArg, $argIdx, $argCount);
                if ($argIdx === $argCount) {
                    return null;
                }
            }
        }

        if ($tval === '(') {
            $parenDepth++;
        }
        if ($tval === ')') {
            $parenDepth--;
            if ($parenDepth === 0) {
                if (!empty($currentArg)) {
                    $argIdx = 0;
                    $argCount = count($currentArg);
                    skipWhitespaceAndComments($currentArg, $argIdx, $argCount);
                    if ($argIdx === $argCount) {
                        return null;
                    }
                    $args[] = $currentArg;
                }
                $idx++;
                return ['args' => $args, 'endIdx' => $idx];
            }
        }
        
        if ($parenDepth === 1 && $tval === ',') {
            $args[] = $currentArg;
            $currentArg = [];
        } else {
            if (empty($currentArg) && is_array($t) && $t[0] == T_WHITESPACE && strpos($tval, "\n") === false) {
            } else {
                $currentArg[] = $t;
            }
        }
        $idx++;
    }
    return null;
}

function hasCommentBetween($tokens, $from, $to)
{
    for ($k = $from; $k < $to; $k++) {
        if (is_array($tokens[$k]) && in_array($tokens[$k][0], [T_COMMENT, T_DOC_COMMENT], true)) {
            return true;
        }
    }
    return false;
}

function argsReferenceTarget($args, $targetArg)
{
    $base = null;
    $simple = true;
    foreach ($targetArg as $t) {
        if (is_array($t) && $t[0] == T_VARIABLE && $base === null) {
            $base = $t[1];
        } elseif (!is_array($t) || $t[0] != T_WHITESPACE) {
            $simple = false;
        }
    }
    if ($base === null) {
        return true;
    }
    foreach ($args as $arg) {
        foreach ($arg as $t) {
            if ($t === '$' || (!$simple && $t === '(')) {
                return true;
            }
            if (is_array($t)
                && (($t[0] == T_VARIABLE && $t[1] === $base)
                    || ($t[0] == T_STRING && in_array(strtolower($t[1]), ['compact', 'extract', 'get_defined_vars'], true)))
            ) {
                return true;
            }
        }
    }
    return false;
}

function compareTokens($tokensA, $tokensB)
{
    if (count($tokensA) !== count($tokensB)) {
        return false;
    }
    foreach ($tokensA as $i => $ta) {
        if (getTokenValue($ta) !== getTokenValue($tokensB[$i])) {
            return false;
        }
    }
    return true;
}

foreach ($files as $filePath) {
    $source = file_get_contents($filePath);
    $tokens = token_get_all($source);
    $count = count($tokens);
    $newSource = '';
    $i = 0;
    $modified = false;

    while ($i < $count) {
        $t = $tokens[$i];
        $tval = getTokenValue($t);

        $negToken = null;
        $funcIdx = $i;
        $funcName = null;

        if (isNegationToken($t)) {
            $tempIdx = $i + 1;
            skipWhitespaceAndComments($tokens, $tempIdx, $count);
            if ($tempIdx < $count) {
                $maybeFunc = $tokens[$tempIdx];
                $maybeVal = getTokenValue($maybeFunc);
                if (is_array($maybeFunc) && ($maybeFunc[0] == T_ISSET || (in_array(strtolower($maybeVal), $funcsChained) && $maybeFunc[0] == T_STRING))) {
                    $negToken = $t;
                    $funcIdx = $tempIdx;
                    $funcName = $maybeFunc[0] == T_ISSET ? 'isset' : $maybeVal;
                }
            }
        } elseif (is_array($t) && ($t[0] == T_ISSET || (in_array(strtolower($tval), $funcsChained) && $t[0] == T_STRING))) {
            $backIdx = $i - 1;
            skipWhitespaceAndCommentsBack($tokens, $backIdx);
            if ($backIdx < 0 || !isNegationToken($tokens[$backIdx])) {
                $funcName = $t[0] == T_ISSET ? 'isset' : $tval;
            }
        }

        if ($funcName !== null) {
            $call = parseFunctionCall($tokens, $funcIdx, $count);

            if ($call !== null) {
                $consolidatedArgs = $call['args'];
                $idx = $call['endIdx'];
                $hasChain = false;
                $expectedOp = $negToken !== null ? T_BOOLEAN_OR : T_BOOLEAN_AND;
                $beforeIdx = $i - 1;
                skipWhitespaceAndCommentsBack($tokens, $beforeIdx);
                $before = $tokens[$beforeIdx] ?? null;
                $before = is_array($before) ? $before[0] : $before;

                while ($idx < $count) {
                    $tempIdx = $idx;
                    skipWhitespaceAndComments($tokens, $tempIdx, $count);

                    if ($tempIdx < $count && is_array($tokens[$tempIdx]) && $tokens[$tempIdx][0] === $expectedOp) {
                        $tempIdx++;
                        skipWhitespaceAndComments($tokens, $tempIdx, $count);

                        if ($negToken !== null) {
                            if ($tempIdx >= $count || !isNegationToken($tokens[$tempIdx])) {
                                break;
                            }
                            $tempIdx++;
                            skipWhitespaceAndComments($tokens, $tempIdx, $count);
                        } elseif ($tempIdx < $count && isNegationToken($tokens[$tempIdx])) {
                            break;
                        }

                        if ($tempIdx < $count && isChainedCallToken($tokens[$tempIdx], $funcName) && !hasCommentBetween($tokens, $idx, $tempIdx)) {
                            $nextCall = parseFunctionCall($tokens, $tempIdx, $count);
                            if ($nextCall !== null) {
                                foreach ($nextCall['args'] as $a) {
                                    $consolidatedArgs[] = $a;
                                }
                                $idx = $nextCall['endIdx'];
                                $hasChain = true;
                                continue;
                            }
                        }
                    }
                    break;
                }

                $afterIdx = $idx;
                skipWhitespaceAndComments($tokens, $afterIdx, $count);
                $after = $tokens[$afterIdx] ?? null;
                $after = is_array($after) ? $after[0] : $after;
                if ($hasChain
                    && in_array($before, [null, '(', '[', '{', '}', ';', ',', '=', '?', ':', T_OPEN_TAG, T_RETURN, T_ECHO, $expectedOp], true)
                    && in_array($after, [null, ')', ']', '}', ';', ',', '?', ':', T_CLOSE_TAG, T_DOUBLE_ARROW, $expectedOp], true)
                ) {
                    $modified = true;
                    $newSource .= formatNegationPrefix($negToken) . $funcName . '(';
                    foreach ($consolidatedArgs as $k => $arg) {
                        if ($k > 0) {
                            $newSource .= ', ';
                        }
                        foreach ($arg as $at) {
                            $newSource .= getTokenValue($at);
                        }
                    }
                    $newSource .= ')';
                    $i = $idx;
                    continue;
                }
            }
        }
        
        $newSource .= $tval;
        $i++;
    }

    if ($modified) {
        $tokens = token_get_all($newSource);
        $count = count($tokens);
    }
    
    $finalSource = '';
    $i = 0;
    $seqModified = false;
    
    while ($i < $count) {
        $t = $tokens[$i];

        // Do not absorb a sibling statement into an unbraced control-flow body.
        $prevIdx = $i - 1;
        skipWhitespaceAndCommentsBack($tokens, $prevIdx);
        $prev = $tokens[$prevIdx] ?? null;
        if (!in_array($prev, [null, ';', '{', '}'], true)
            && !(is_array($prev) && $prev[0] === T_OPEN_TAG)
        ) {
            $finalSource .= getTokenValue($t);
            $i++;
            continue;
        }

        $assignVar = null;
        $tempIdx = $i;
        if (is_array($t) && $t[0] == T_VARIABLE) {
            $assignVarTokens = [$t];
            $tempIdx++;
            skipWhitespaceAndComments($tokens, $tempIdx, $count);
            while ($tempIdx < $count && (getTokenValue($tokens[$tempIdx]) === '[' || is_array($tokens[$tempIdx]))) {
                if (getTokenValue($tokens[$tempIdx]) === '=') {
                    break;
                }
                 $assignVarTokens[] = $tokens[$tempIdx];
                 $tempIdx++;
            }
            if ($tempIdx < $count && getTokenValue($tokens[$tempIdx]) === '=') {
                $tempIdx++;
                skipWhitespaceAndComments($tokens, $tempIdx, $count);
                if ($tempIdx < $count && is_array($tokens[$tempIdx]) && $tokens[$tempIdx][0] == T_STRING) {
                    $assignVar = $assignVarTokens;
                }
            }
        }
        
        $funcStartIdx = $assignVar ? $tempIdx : $i;
        $funcT = $tokens[$funcStartIdx];
        
        if (is_array($funcT) && $funcT[0] == T_STRING) {
            $funcName = strtolower(getTokenValue($funcT));
            
            $isStandalone = in_array($funcName, $funcsStandalone) && !$assignVar;
            $isTarget     = in_array($funcName, $funcsTarget) && !$assignVar;
            $isReassign   = in_array($funcName, $funcsReassign) && $assignVar;
            
            if ($isStandalone || $isTarget || $isReassign) {
                $call = parseFunctionCall($tokens, $funcStartIdx, $count);
                
                if ($call !== null) {
                    $endIdx = $call['endIdx'];
                    skipWhitespaceAndComments($tokens, $endIdx, $count);
                    
                    if ($endIdx < $count && getTokenValue($tokens[$endIdx]) === ';') {
                        $endIdx++;
                        
                        $isValidFirstCall = true;
                        $targetArg = null;
                        
                        if ($isTarget || $isReassign) {
                            if (count($call['args']) < 1) {
                                $isValidFirstCall = false;
                            } else {
                                $targetArg = $call['args'][0];
                            }
                            
                            if ($isReassign && $isValidFirstCall) {
                                if (!compareTokens($assignVar, $targetArg)) {
                                    $isValidFirstCall = false;
                                }
                            }
                        }
                        
                        if ($isValidFirstCall) {
                            $consolidatedArgs = $call['args'];
                            $hasSequence = false;
                            $idx = $endIdx;
                            
                            while ($idx < $count) {
                                $scanIdx = $idx;
                                skipWhitespaceAndComments($tokens, $scanIdx, $count);
                                if (hasCommentBetween($tokens, $idx, $scanIdx)) {
                                    break;
                                }
                                
                                $nextAssignVar = null;
                                if ($isReassign) {
                                    $nextAssignTokens = [];
                                    while ($scanIdx < $count && getTokenValue($tokens[$scanIdx]) !== '=') {
                                        if (!in_array(is_array($tokens[$scanIdx]) ? $tokens[$scanIdx][0] : '', [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
                                            $nextAssignTokens[] = $tokens[$scanIdx];
                                        }
                                        $scanIdx++;
                                    }
                                    if ($scanIdx < $count && getTokenValue($tokens[$scanIdx]) === '=') {
                                        $nextAssignVar = $nextAssignTokens;
                                        $scanIdx++;
                                        skipWhitespaceAndComments($tokens, $scanIdx, $count);
                                    }
                                }
                                
                                if ($scanIdx < $count && is_array($tokens[$scanIdx]) && $tokens[$scanIdx][0] == T_STRING && strtolower(getTokenValue($tokens[$scanIdx])) === $funcName) {
                                    $nextCall = parseFunctionCall($tokens, $scanIdx, $count);
                                    
                                    if ($nextCall !== null) {
                                        $nextEndIdx = $nextCall['endIdx'];
                                        skipWhitespaceAndComments($tokens, $nextEndIdx, $count);
                                        
                                        if ($nextEndIdx < $count && getTokenValue($tokens[$nextEndIdx]) === ';') {
                                            $nextEndIdx++;
                                            
                                            $isValidNext = true;
                                            if ($isTarget || $isReassign) {
                                                if (count($nextCall['args']) < 1) {
                                                    $isValidNext = false;
                                                } else if (!compareTokens($targetArg, $nextCall['args'][0])) {
                                                    $isValidNext = false;
                                                }
                                            }
                                            if ($isReassign && $isValidNext) {
                                                if (!compareTokens($assignVar, $nextAssignVar)) {
                                                    $isValidNext = false;
                                                }
                                            }
                                            if ($isValidNext && ($isTarget || $isReassign)
                                                && argsReferenceTarget(array_slice($nextCall['args'], 1), $targetArg)
                                            ) {
                                                $isValidNext = false;
                                            }
                                            
                                            if ($isValidNext) {
                                                $argsToAdd = $nextCall['args'];
                                                if ($isTarget || $isReassign) {
                                                    array_shift($argsToAdd);
                                                }
                                                foreach ($argsToAdd as $a) {
                                                    $consolidatedArgs[] = $a;
                                                }
                                                
                                                $hasSequence = true;
                                                $idx = $nextEndIdx;
                                                continue;
                                            }
                                        }
                                    }
                                }
                                break;
                            }
                            
                            if ($hasSequence) {
                                $seqModified = true;
                                if ($assignVar) {
                                    foreach ($assignVar as $at) {
                                        $finalSource .= getTokenValue($at);
                                    }
                                    $finalSource .= ' = ';
                                }
                                $finalSource .= getTokenValue($funcT) . '(';
                                foreach ($consolidatedArgs as $k => $arg) {
                                    if ($k > 0) {
                                        $finalSource .= ', ';
                                    }
                                    foreach ($arg as $at) {
                                        $finalSource .= getTokenValue($at);
                                    }
                                }
                                $finalSource .= ');';
                                $i = $idx;
                                continue;
                            }
                        }
                    }
                }
            }
        }
        
        $finalSource .= getTokenValue($t);
        $i++;
    }

    if ($modified || $seqModified) {
        $outSource = $seqModified ? $finalSource : $newSource;
        if ($dryRun) {
            echo "Would change: $filePath\n";
        } else {
            file_put_contents($filePath, $outSource);
            echo "Changed: $filePath\n";
        }
    }
}
