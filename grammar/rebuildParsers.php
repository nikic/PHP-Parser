<?php declare(strict_types=1);

require __DIR__ . '/phpyLang.php';

$parserToDefines = [
    'Php7' => ['PHP7' => true],
    'Php8' => ['PHP8' => true],
];

$grammarFile    = __DIR__ . '/php.y';
$skeletonFile   = __DIR__ . '/parser.template';
$tmpGrammarFile = __DIR__ . '/tmp_parser.phpy';
$tmpResultFile  = __DIR__ . '/tmp_parser.php';
$resultDir = __DIR__ . '/../lib/PhpParser/Parser';

$kmyacc = getenv('KMYACC');
if (!$kmyacc) {
    // Use phpyacc from dev dependencies by default.
    $kmyacc = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../vendor/bin/phpyacc');
}

$options = array_flip($argv);
$optionDebug = isset($options['--debug']);
$optionKeepTmpGrammar = isset($options['--keep-tmp-grammar']);

///////////////////
/// Main script ///
///////////////////

foreach ($parserToDefines as $name => $defines) {
    echo "Building temporary $name grammar file.\n";

    $grammarCode = file_get_contents($grammarFile);
    $grammarCode = replaceIfBlocks($grammarCode, $defines);
    $grammarCode = preprocessGrammar($grammarCode);

    file_put_contents($tmpGrammarFile, $grammarCode);

    $additionalArgs = $optionDebug ? '-t -v' : '';

    echo "Building $name parser.\n";
    $output = execCmd("$kmyacc $additionalArgs -m $skeletonFile -p $name $tmpGrammarFile");

    $resultCode = file_get_contents($tmpResultFile);
    $resultCode = generateReductions($resultCode);
    $resultCode = removeTrailingWhitespace($resultCode);

    ensureDirExists($resultDir);
    file_put_contents("$resultDir/$name.php", $resultCode);
    unlink($tmpResultFile);

    if (!$optionKeepTmpGrammar) {
        unlink($tmpGrammarFile);
    }
}

////////////////////////////////
/// Utility helper functions ///
////////////////////////////////

function ensureDirExists($dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

function execCmd($cmd) {
    $output = trim(shell_exec("$cmd 2>&1") ?? '');
    if ($output !== "") {
        echo "> " . $cmd . "\n";
        echo $output;
    }
    return $output;
}

function replaceIfBlocks(string $code, array $defines): string {
    return preg_replace_callback('/\n#if\s+(\w+)\n(.*?)\n#endif/s', function ($matches) use ($defines) {
        $value = $defines[$matches[1]] ?? false;
        return $value ? $matches[2] : '';
    }, $code);
}

/**
 * Specialize the stack updates for each production and share the transition code
 * between all productions with the same left-hand side.
 */
function generateReductions(string $code): string {
    // Read the integer tables emitted by the parser generator. Only goto and
    // gotoCheck are still needed at runtime.
    $tables = [];
    $code = preg_replace_callback('/^@table (\w+)\n([\d,\s-]+)/m', function ($match) use (&$tables) {
        preg_match_all('/-?\d+/', $match[2], $values);
        $tables[$match[1]] = array_map('intval', $values[0]);
        return '';
    }, $code);

    $checked = array_flip($tables['check']);
    $transitions = [];
    $code = preg_replace_callback('/^( *)@rule (\d+)\n(.*?)^@end\n/ms', function ($match) use (
        $tables, $checked, &$transitions
    ) {
        [, $indent, $rule, $action] = $match;
        if ($rule === '0') {
            // The start production is handled by the accept action.
            return '';
        }

        $length = $tables['length'][$rule];
        $lhs = $tables['lhs'][$rule];
        $action = trim($action);
        $case = $indent . "case $rule:";
        $indent .= '    ';
        if ($action !== '') {
            $case .= "\n" . $indent . implode("\n" . $indent, array_map('trim', explode("\n", $action)));
            if (strpos($action, 'throw ') === 0) {
                return $case . "\n";
            }
        }

        // Reuse the first symbol's slot, including its start position and
        // (for productions without an explicit action) its semantic value.
        $updates = [];
        if ($length === 0) {
            $updates[] = '++$stackPos;';
            $updates[] = '$this->tokenStartStack[$stackPos] = $this->tokenPos;';
            $updates[] = '$this->tokenEndStack[$stackPos] = $this->tokenEndStack[$stackPos - 1];';
        } elseif ($length > 1) {
            $offset = $length - 1;
            $updates[] = '$this->tokenEndStack[$stackPos - ' . $offset . '] = $this->tokenEndStack[$stackPos];';
            $updates[] = '$stackPos -= ' . $offset . ';';
        }
        if ($action !== '' || $length === 0) {
            $updates[] = '$semStack[$stackPos] = $semValue;';
        }

        // A non-terminal with no entries in gotoCheck always takes its default transition.
        $default = $tables['default'][$lhs];
        if (isset($checked[$lhs])) {
            $transitions[$lhs] = $tables['base'][$lhs];
            $updates[] = "goto nonTerminal$lhs;";
        } else {
            $updates[] = '$state = ' . $default . ';';
            $updates[] = 'goto pushState;';
        }

        return $case . "\n" . $indent . implode(' ', $updates) . "\n";
    }, $code);

    $lines = [];
    foreach ($transitions as $lhs => $base) {
        $lines[] = "nonTerminal$lhs:";
        $lines[] = '$idx = ' . $base . ' + $stateStack[$stackPos - 1];';
        $lines[] = '$state = ($gotoCheck[$idx] ?? -1) === ' . $lhs . ' ? $gotoTable[$idx] : '
            . $tables['default'][$lhs] . ';';
        $lines[] = 'goto pushState;';
    }

    return preg_replace_callback('/^( *)@transitions$/m', function ($match) use ($lines) {
        return $match[1] . implode("\n" . $match[1], $lines);
    }, $code);
}
