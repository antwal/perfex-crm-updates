<?php

$languageDir = dirname(__DIR__) . '/language';
$languageFiles = glob($languageDir . '/*/custom_update_lang.php');
$keyPattern = '~\\$lang\\[\\x27([^\\x27]+)\\x27\\]\\s*=~';

function language_keys($path, $pattern)
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Unable to read language file: ' . $path);
    }

    preg_match_all($pattern, $contents, $matches);

    return $matches[1];
}

$englishKeys = language_keys($languageDir . '/english/custom_update_lang.php', $keyPattern);
$englishCounts = array_count_values($englishKeys);
if (count($englishKeys) !== count($englishCounts)) {
    throw new RuntimeException('The English language file contains duplicate keys.');
}

$failures = 0;

foreach ($languageFiles as $path) {
    $keys = language_keys($path, $keyPattern);
    $counts = array_count_values($keys);
    $missing = array_values(array_diff($englishKeys, $keys));
    $extra = array_values(array_diff($keys, $englishKeys));
    $duplicates = array_keys(array_filter($counts, function ($count) {
        return $count > 1;
    }));

    if ($missing || $extra || $duplicates) {
        echo 'FAIL  ' . basename(dirname($path))
            . ' missing=' . implode(',', $missing)
            . ' extra=' . implode(',', $extra)
            . ' duplicate=' . implode(',', $duplicates) . "\n";
        $failures++;
    }
}

if ($failures > 0) {
    throw new RuntimeException($failures . ' language file(s) have mismatched keys.');
}

echo 'Language key parity checks passed (' . count($languageFiles) . " files).\n";
