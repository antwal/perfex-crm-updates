<?php

define('BASEPATH', __DIR__);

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
$requiredChannelActions = ['custom_update_channel_enable', 'custom_update_channel_disable'];
foreach ($requiredChannelActions as $key) {
    if (!in_array($key, $englishKeys, true)) {
        echo 'FAIL  english is missing channel action key ' . $key . "\n";
        $failures++;
    }
}

// Keys of the core update features removed in 0.8.9 must not come back.
$removedCoreKeys = [
    'custom_update_tab_manual_core', 'custom_update_upload_description_core', 'custom_update_apply_zip',
    'custom_update_block_core', 'custom_update_channel_scope', 'custom_update_priority_text',
    'custom_update_dependency_required', 'custom_update_target_core', 'custom_update_msg_dependency_required',
    'custom_update_msg_core_data_ignored',
];
foreach (array_intersect($removedCoreKeys, $englishKeys) as $key) {
    echo 'FAIL  english still defines removed core key ' . $key . "\n";
    $failures++;
}

$lang = [];
require $languageDir . '/english/custom_update_lang.php';
$englishText = $lang;

function placeholders($text)
{
    preg_match_all('/%(?:[0-9]+\$)?[sd]|%[0-9]/', (string) $text, $matches);
    sort($matches[0]);

    return $matches[0];
}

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

    $lang = [];
    require $path;
    foreach ($englishText as $key => $text) {
        if (isset($lang[$key]) && placeholders($lang[$key]) !== placeholders($text)) {
            echo 'FAIL  ' . basename(dirname($path)) . ' placeholders differ from English for ' . $key . "\n";
            $failures++;
        }
    }
    $message = $lang['custom_update_msg_write_permissions'] ?? '';
    preg_match_all('/%(?:[0-9]+\$)?[a-zA-Z%]/', $message, $placeholders);
    sort($placeholders[0]);
    $file = '/srv/CRM & "test"/nested/locked.txt';
    $root = '/srv/CRM & "test"/';
    if ($placeholders[0] !== ['%1$s', '%2$s']
        || substr_count($message, "\n") !== 1
        || strip_tags($message) !== $message) {
        echo 'FAIL  ' . basename(dirname($path)) . " invalid write-permission message or placeholders.\n";
        $failures++;
    } else {
        $formatted = sprintf($message, $file, $root);
        if (strpos($formatted, $file) === false || strpos($formatted, $root) === false) {
            echo 'FAIL  ' . basename(dirname($path)) . " write-permission paths were not preserved.\n";
            $failures++;
        }
    }
}

if ($failures > 0) {
    throw new RuntimeException($failures . ' language validation failure(s).');
}

echo 'Language key parity and permission-message checks passed (' . count($languageFiles) . " files).\n";
