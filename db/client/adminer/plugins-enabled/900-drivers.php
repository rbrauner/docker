<?php

/**
 * Loads Adminer drivers listed in ADMINER_DRIVERS (space separated), e.g. "redis clickhouse".
 *
 * Name = file in the image's plugins/drivers/ (clickhouse, elastic, firebird, igdb, imap, mongo, redis, simpledb)
 * or a path to your own driver file (e.g. plugins/my-driver.php mounted from ./plugins).
 *
 * The driver files are development sources with type declarations the compiled adminer.php rejects
 * ("Declaration of Adminer\Db::attach(...) must be compatible"), so the types are stripped the same way
 * as Adminer's compile.php does; the result is cached in the temp dir.
 */

foreach (preg_split('~\s+~', trim((string) getenv('ADMINER_DRIVERS')), -1, PREG_SPLIT_NO_EMPTY) as $driver) {
    $file = str_contains($driver, '/') ? $driver : "plugins/drivers/$driver.php";
    $source = file_get_contents($file);
    $cache = sys_get_temp_dir() . '/adminer-driver-' . md5($file . $source) . '.php';
    if (!is_file($cache)) {
        file_put_contents($cache . '.tmp', strip_adminer_types($source));
        rename($cache . '.tmp', $cache);
    }
    require_once $cache;
}

// Every file in plugins-enabled must return a plugin object.
return new class extends \Adminer\Plugin {
};

function strip_adminer_types(string $source): string
{
    $tokens = token_get_all($source);
    $typeTokens = [T_STRING, T_ARRAY, T_CALLABLE, T_STATIC, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];
    $out = '';
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $out .= is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];

        if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }

        // Copy up to the opening parenthesis of the parameter list (function name, "&", whitespace).
        while (++$i < $count && $tokens[$i] !== '(') {
            $out .= is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
        }
        if ($i >= $count) {
            break;
        }
        $out .= '(';

        // Parameter list: drop type tokens ("?", "|", "&" in types, names) that precede a variable.
        $depth = 1;
        $pending = '';
        while (++$i < $count && $depth > 0) {
            $t = $tokens[$i];
            $text = is_array($t) ? $t[1] : $t;
            if ($t === '(' || $t === '[') {
                $depth++;
            } elseif ($t === ')' || $t === ']') {
                $depth--;
            }
            if ($depth === 0) {
                $out .= $pending . ')';
                break;
            }
            $isType = $t === '?' || $t === '|' || (is_array($t) && in_array($t[0], $typeTokens, true));
            if ($depth === 1 && ($isType || ($pending !== '' && is_array($t) && $t[0] === T_WHITESPACE))) {
                $pending .= $text;
                continue;
            }
            if ($depth === 1 && is_array($t) && ($t[0] === T_VARIABLE || $t[0] === T_ELLIPSIS)) {
                $pending = '';
            }
            // Default values (e.g. "= array()") reach here: keep them and whatever was pending.
            $out .= $pending . $text;
            $pending = '';
        }

        // Return type: ": ?type" / ": a|b" before "{" or ";".
        $j = $i + 1;
        while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }
        if ($j < $count && $tokens[$j] === ':') {
            $j++;
            while ($j < $count && ($tokens[$j] === '?' || $tokens[$j] === '|'
                || (is_array($tokens[$j]) && ($tokens[$j][0] === T_WHITESPACE || in_array($tokens[$j][0], $typeTokens, true))))) {
                $j++;
            }
            $out .= ' ';
            $i = $j - 1;
        }
    }

    return $out;
}
