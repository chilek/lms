<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

if ($argc < 2) {
    die("Usage: php refactor_smarty_assign_using_array.php <file|directory> [--dry-run]\n");
}

$target = $argv[1];
$dryRun = in_array('--dry-run', $argv);

function processFile($filePath, $dryRun)
{
    echo "Processing: $filePath\n";
    $source = file_get_contents($filePath);
    $tokens = token_get_all($source);

    $newSource = '';
    $count = count($tokens);
    $i = 0;

    $modified = false;

    while ($i < $count) {
        $matchFound = false;

        $prev = $i - 1;
        while ($prev >= 0 && is_array($tokens[$prev])
            && in_array($tokens[$prev][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
        ) {
            $prev--;
        }
        $previousToken = $tokens[$prev] ?? null;
        $startsStatement = in_array($previousToken, [null, ';', '{', '}'], true)
            || (is_array($previousToken) && $previousToken[0] === T_OPEN_TAG);
        if ($startsStatement && is_array($tokens[$i]) && $tokens[$i][0] == T_VARIABLE && $tokens[$i][1] == '$SMARTY') {
            $j = $i + 1;
            while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) {
                $j++;
            }

            if ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] == T_OBJECT_OPERATOR) {
                $j++;
                while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) {
                    $j++;
                }

                if ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] == T_STRING && $tokens[$j][1] == 'assign') {
                    $j++;
                    while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) {
                        $j++;
                    }

                    if ($j < $count && $tokens[$j] == '(') {
                        $assignments = [];
                        $keys = [];
                        $currentStart = $i;

                        while (true) {
                            $tempJ = $currentStart;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_WHITESPACE) {
                                $tempJ++;
                            }

                            if (!($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_VARIABLE && $tokens[$tempJ][1] == '$SMARTY')) {
                                break;
                            }
                            $tempJ++;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_WHITESPACE) {
                                $tempJ++;
                            }
                            if (!($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_OBJECT_OPERATOR)) {
                                break;
                            }
                            $tempJ++;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_WHITESPACE) {
                                $tempJ++;
                            }
                            if (!($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_STRING && $tokens[$tempJ][1] == 'assign')) {
                                break;
                            }
                            $tempJ++;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_WHITESPACE) {
                                $tempJ++;
                            }
                            if (!($tempJ < $count && $tokens[$tempJ] == '(')) {
                                break;
                            }
                            $tempJ++;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_WHITESPACE) {
                                $tempJ++;
                            }

                            $key = $tokens[$tempJ] ?? null;
                            if (!is_array($key) || $key[0] !== T_CONSTANT_ENCAPSED_STRING
                                || !preg_match('/^[\x27"][a-zA-Z_][a-zA-Z0-9_.-]*[\x27"]$/D', $key[1])
                            ) {
                                break;
                            }
                            $keyName = substr($key[1], 1, -1);
                            if (isset($keys[$keyName])) {
                                break;
                            }
                            $tempJ++;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_WHITESPACE) {
                                $tempJ++;
                            }

                            if (!($tempJ < $count && $tokens[$tempJ] == ',')) {
                                break;
                            }
                            $tempJ++;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] === T_WHITESPACE) {
                                $tempJ++;
                            }
                            $value = $tokens[$tempJ] ?? null;
                            if (!is_array($value)
                                || (!in_array($value[0], [T_VARIABLE, T_LNUMBER, T_DNUMBER, T_CONSTANT_ENCAPSED_STRING], true)
                                    && !($value[0] === T_STRING && in_array(strtolower($value[1]), ['true', 'false', 'null'], true)))
                                || ($value[0] === T_VARIABLE && $value[1] === '$SMARTY')
                                || strpbrk($value[1], "\r\n") !== false
                            ) {
                                break;
                            }
                            $tempJ++;
                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] === T_WHITESPACE) {
                                $tempJ++;
                            }
                            if (($tokens[$tempJ] ?? null) !== ')') {
                                break;
                            }
                            $tempJ++;

                            while ($tempJ < $count && is_array($tokens[$tempJ]) && $tokens[$tempJ][0] == T_WHITESPACE) {
                                $tempJ++;
                            }

                            if (!($tempJ < $count && $tokens[$tempJ] == ';')) {
                                break;
                            }
                            $tempJ++;

                            $keys[$keyName] = true;
                            $assignments[] = [
                                'key' => $key[1],
                                'value' => $value[1],
                                'end_pos' => $tempJ
                            ];

                            $currentStart = $tempJ;
                        }

                        if (count($assignments) > 1) {
                            $matchFound = true;

                            $baseIndent = "";
                            if ($i > 0 && is_array($tokens[$i - 1]) && $tokens[$i - 1][0] == T_WHITESPACE) {
                                $ws = $tokens[$i - 1][1];
                                $pos = strrpos($ws, "\n");
                                if ($pos !== false) {
                                    $baseIndent = substr($ws, $pos + 1);
                                } else {
                                    $baseIndent = $ws;
                                }
                            }

                            $indentUnit = (strpos($baseIndent, "\t") !== false) ? "\t" : "    ";
                            $twoIndents = $indentUnit . $indentUnit;

                            $newSource .= "\$SMARTY->assign(\n";
                            $newSource .= $baseIndent . $indentUnit . "[\n";

                            foreach ($assignments as $assign) {
                                $newSource .= $baseIndent . $twoIndents . $assign['key'] . ' => ' . $assign['value'] . ",\n";
                            }

                            $newSource .= $baseIndent . $indentUnit . "]\n";
                            $newSource .= $baseIndent . ");";

                            $i = $assignments[count($assignments)-1]['end_pos'];
                            $modified = true;
                        }
                    }
                }
            }
        }

        if (!$matchFound && $i < $count) {
             $token = $tokens[$i];
             $newSource .= is_array($token) ? $token[1] : $token;
             $i++;
        }
    }

    if ($modified) {
        if ($dryRun) {
            echo "Would modify: $filePath\n";
        } else {
            file_put_contents($filePath, $newSource);
            echo "Modified: $filePath\n";
        }
    }
}

if (is_link($target)) {
    die("Skipping symbolic link.\n");
}

if (is_dir($target)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
            static function (SplFileInfo $file): bool {
                return !$file->isLink()
                    && (!$file->isDir() || !in_array($file->getFilename(), ['.git', 'vendor', 'node_modules', 'templates_c', 'cache', 'xajax'], true));
            }
        )
    );
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            processFile($file->getPathname(), $dryRun);
        }
    }
} elseif (is_file($target)) {
    processFile($target, $dryRun);
} else {
    die("Invalid target.\n");
}
