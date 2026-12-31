<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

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
// Only array_merge is associative for the literal-array cases handled below.
$funcsReassign = ['array_merge'];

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
    $delimiters = ['('];

    while ($idx < $count) {
        $t = $tokens[$idx];
        $tval = getTokenValue($t);

        // Unpacked or named arguments cannot safely be combined with later calls.
        if (is_array($t) && $t[0] === T_ELLIPSIS) {
            return null;
        }
        if (count($delimiters) === 1 && $t === ':') {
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

        // Delimiters in quoted strings are token contents, not PHP syntax.
        if (is_string($t) && in_array($t, ['(', '[', '{'], true)) {
            $delimiters[] = $t;
        } elseif (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE], true)) {
            $delimiters[] = $t[0] === T_ATTRIBUTE ? '[' : '{';
        } elseif (is_string($t) && in_array($t, [')', ']', '}'], true)) {
            if (array_pop($delimiters) !== [')' => '(', ']' => '[', '}' => '{'][$t]) {
                return null;
            }
            if (!$delimiters) {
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

        if (count($delimiters) === 1 && $t === ',') {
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

function isSimpleVariable(array $tokens): bool
{
    $tokens = array_values(array_filter($tokens, static function ($token) {
        return !is_array($token) || $token[0] !== T_WHITESPACE;
    }));
    return count($tokens) === 1 && is_array($tokens[0]) && $tokens[0][0] === T_VARIABLE;
}

// A later argument must not observe or modify the target through an alias, a call or an expression.
function isLiteralArgument(array $tokens, bool $allowArray): bool
{
    $tokens = array_values(array_filter($tokens, static function ($token) {
        return !is_array($token) || $token[0] !== T_WHITESPACE;
    }));
    if (!$tokens) {
        return false;
    }
    if (count($tokens) === 1 && is_array($tokens[0])) {
        $token = $tokens[0];
        return in_array($token[0], [T_LNUMBER, T_DNUMBER, T_CONSTANT_ENCAPSED_STRING], true)
            || ($token[0] === T_STRING && in_array(strtolower($token[1]), ['true', 'false', 'null'], true));
    }
    if (!$allowArray || $tokens[0] !== '[' || end($tokens) !== ']') {
        return false;
    }
    // Only literal array syntax and scalar literals; reject all operators/calls, variables and unpacking.
    foreach ($tokens as $token) {
        if (is_string($token)) {
            if (!in_array($token, ['[', ']', ','], true)) {
                return false;
            }
        } elseif (!isLiteralArgument([$token], false)) {
            return false;
        }
    }
    return true;
}

function isSafeSequenceCall(array $args, bool $target, bool $reassign): bool
{
    if (!$args) {
        return false;
    }
    if ($target || $reassign) {
        if (count($args) < 2 || !isSimpleVariable(array_shift($args))) {
            return false;
        }
    }
    foreach ($args as $arg) {
        if (!isLiteralArgument($arg, $reassign)) {
            return false;
        }
        // array_merge requires array arguments. Do not combine a failing scalar call.
        if ($reassign) {
            $first = 0;
            skipWhitespaceAndComments($arg, $first, count($arg));
            if (($arg[$first] ?? null) !== '[') {
                return false;
            }
        }
    }
    return true;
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
    // Unqualified function names may resolve to custom or imported functions in these files.
    $allowSequence = true;
    foreach ($tokens as $tokenIdx => $token) {
        if (is_array($token) && $token[0] === T_NAMESPACE) {
            $allowSequence = false;
            break;
        }
        if (is_array($token) && $token[0] === T_USE) {
            // A grouped import can contain function aliases alongside class imports.
            for ($next = $tokenIdx + 1; $next < $count && !in_array($tokens[$next], [';', '}', '('], true); $next++) {
                if (is_array($tokens[$next]) && $tokens[$next][0] === T_FUNCTION) {
                    $allowSequence = false;
                    break 2;
                }
            }
        }
    }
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
                    && !hasCommentBetween($tokens, $i, $idx)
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

            if ($allowSequence && ($isStandalone || $isTarget || $isReassign)) {
                $call = parseFunctionCall($tokens, $funcStartIdx, $count);

                if ($call !== null) {
                    $endIdx = $call['endIdx'];
                    skipWhitespaceAndComments($tokens, $endIdx, $count);

                    if ($endIdx < $count && getTokenValue($tokens[$endIdx]) === ';') {
                        $endIdx++;

                        $isValidFirstCall = !hasCommentBetween($tokens, $i, $endIdx)
                            && isSafeSequenceCall($call['args'], $isTarget, $isReassign);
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

                                            $isValidNext = !hasCommentBetween($tokens, $idx, $nextEndIdx)
                                                && isSafeSequenceCall($nextCall['args'], $isTarget, $isReassign);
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
        try {
            token_get_all($outSource, TOKEN_PARSE);
        } catch (ParseError $e) {
            echo "Skipping invalid transformed PHP: $filePath\n";
            continue;
        }
        if ($dryRun) {
            echo "Would change: $filePath\n";
        } else {
            file_put_contents($filePath, $outSource);
            echo "Changed: $filePath\n";
        }
    }
}
