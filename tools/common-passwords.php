<?php

declare(strict_types=1);

/**
 * Writes the list of common passwords of the strength meter
 * (`modules/Core/Assets/data/common-passwords.json`, D-62-01) from Shield's dictionary
 * (`DictionaryValidator`, which the server uses to refuse common passwords), so the two never
 * disagree: every entry of the bundled list is also in Shield's dictionary.
 *
 * Shield's dictionary is not ordered by frequency, so the words kept are those with the most
 * variants in it (`password`, `Password1`, `p@ssw0rd!`… count for `password`): lower case, the
 * digits and symbols at the ends removed, `p4ssw0rd`-style substitutions undone, letters only, at
 * least 4 of them, and the word itself in the dictionary.
 *
 *   php tools/common-passwords.php            (writes the file)
 *   php tools/common-passwords.php --check    (exit code 1 when the file is out of date)
 *
 * Run it after updating codeigniter4/shield; `PasswordStrengthListTest` checks the list.
 */

const LIMIT       = 3000;
const MIN_VARIANT = 3;

$root       = dirname(__DIR__);
$dictionary = $root . '/vendor/codeigniter4/shield/src/Authentication/Passwords/_dictionary.txt';
$target     = $root . '/modules/Core/Assets/data/common-passwords.json';

if (! is_file($dictionary)) {
    fwrite(STDERR, "Shield's dictionary not found: run composer install.\n");

    exit(1);
}

$leet    = ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b', '9' => 'g', '@' => 'a', '$' => 's', '!' => 'i', '|' => 'i', '+' => 't'];
$entries = [];
$counts  = [];
$handle  = fopen($dictionary, 'rb');

while ($handle !== false && ($line = fgets($handle, 4096)) !== false) {
    $entry = trim($line);

    if ($entry === '') {
        continue;
    }

    $entries[$entry] = true;
    $base            = strtr((string) preg_replace('/^[^a-z]+|[^a-z]+$/', '', strtolower($entry)), $leet);

    if (preg_match('/^[a-z]{4,}$/', $base) === 1) {
        $counts[$base] = ($counts[$base] ?? 0) + 1;
    }
}

if ($handle !== false) {
    fclose($handle);
}

// Most variants first, then alphabetical (a stable result).
uksort($counts, static fn (string $a, string $b): int => [$counts[$b], $a] <=> [$counts[$a], $b]);

$list = [];

foreach ($counts as $word => $count) {
    if ($count < MIN_VARIANT || ! isset($entries[$word])) {
        continue;
    }

    $list[] = (string) $word;

    if (count($list) >= LIMIT) {
        break;
    }
}

sort($list, SORT_STRING);
$json = json_encode($list, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

if (in_array('--check', $argv, true)) {
    $current = is_file($target) ? file_get_contents($target) : '';

    if ($current !== $json) {
        fwrite(STDERR, "modules/Core/Assets/data/common-passwords.json is out of date: run php tools/common-passwords.php\n");

        exit(1);
    }

    echo "The list of common passwords is up to date.\n";

    exit(0);
}

if (! is_dir(dirname($target))) {
    mkdir(dirname($target), 0o755, true);
}

file_put_contents($target, $json);
printf("%d common passwords written to modules/Core/Assets/data/common-passwords.json (%d bytes).\n", count($list), strlen($json));
