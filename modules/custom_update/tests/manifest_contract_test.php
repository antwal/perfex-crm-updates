<?php

/**
 * Module-only manifest contract. Usage: php tests/manifest_contract_test.php
 */

define('BASEPATH', __DIR__);

function html_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

function expect_contract($condition, $message)
{
    if (!$condition) {
        throw new Exception($message);
    }
}

function http_resolve(array $manifest, $installed)
{
    $provider = new Custom_update_http_provider('https://u.test', null, 'test', fn ($url, $headers) => ['body' => json_encode($manifest), 'status_code' => 200]);
    $context  = $provider->fetchContext();
    $result   = (new Custom_update_resolver($provider))->resolve($context, ['custom_update' => $installed]);

    return [$result, $provider->describe($context, $result)];
}

$module = [
    'module'          => 'custom_update',
    'from_version'    => '0.8.9',
    'to_version'      => '0.9.0',
    'asset_name'      => 'custom_update-0.9.0.zip',
    'sha256'          => str_repeat('a', 64),
    'additional_data' => "### Changed\n- Module note",
];
$moduleOnly = ['module_latest_version' => '0.9.0', 'module_packages' => [$module]];

[$r, $html] = http_resolve($moduleOnly, '0.8.9');
expect_contract($r['target'] === 'module' && $r['target_module'] === 'custom_update', 'A module-only manifest must offer the module package.');
expect_contract($r['package']['download_url'] === 'https://u.test/custom_update-0.9.0.zip', 'asset_name must resolve against the channel URL.');
expect_contract($r['package']['to_version_display'] === '0.9.0' && $r['package']['sha256'] === str_repeat('a', 64), 'Version and checksum must be retained.');
expect_contract($r['core_data_ignored'] === false && strpos($html, 'core data') === false, 'A module-only manifest has no core note.');
expect_contract(strpos($html, 'Module note') !== false, 'The package note must be displayed.');

$combined = $moduleOnly + [
    'core_latest_version' => '3.4.3',
    'core_packages'       => [['from_version' => '3.4.2', 'to_version' => '3.4.3', 'asset_name' => 'core.zip']],
    'depends_on'          => ['module_version' => '0.9.0'],
    'core_history'        => ['core-342.json'],
];
[$r, $html] = http_resolve($combined, '0.8.9');
expect_contract($r['package']['name'] === 'custom_update-0.9.0.zip' && count($r['targets']) === 1, 'Core keys must not change the module offer.');
expect_contract($r['core_data_ignored'] === true && strpos($html, 'This channel also publishes core data, which is ignored.') !== false, 'Core keys must produce the informational note.');

foreach (['latest_version', 'packages', 'package', 'core_patch'] as $legacyCoreKey) {
    [$r] = http_resolve($moduleOnly + [$legacyCoreKey => []], '0.8.9');
    expect_contract($r['core_data_ignored'] === true, 'Legacy core key ' . $legacyCoreKey . ' must produce the note.');
}

$legacyEntry = $module;
unset($legacyEntry['module']);
[$r] = http_resolve(['module_latest_version' => '0.9.0', 'module_packages' => [$legacyEntry]], '0.8.9');
expect_contract(($r['package']['to_version'] ?? 0) === 90, 'An entry without "module" describes custom_update.');

[$r] = http_resolve(['module_latest_version' => '0.9.0', 'module_package' => $module], '0.8.9');
expect_contract(($r['package']['to_version'] ?? 0) === 90, 'The singular module_package key must be supported.');

$other = ['module' => 'sysinfo'] + $module;
[$r] = http_resolve(['module_packages' => [$other]], '0.8.9');
expect_contract($r['package'] === [] && $r['update_available'] === false, 'Entries of other modules must be ignored.');

[$r, $html] = http_resolve($moduleOnly, '0.8.8');
expect_contract($r['package'] === [] && $r['update_available'] === true, 'A different from_version must not match; the newer version is still reported.');
expect_contract(strpos($html, 'No compatible package') !== false, 'A newer version without a package must be explained.');

[$r] = http_resolve($moduleOnly, '0.9.0');
expect_contract($r['package'] === [] && $r['update_available'] === false, 'A to_version that is not greater must not be offered.');

$invalidFrom = ['from_version' => 'invalid'] + $module;
[$r] = http_resolve(['module_packages' => [$invalidFrom]], '0.8.9');
expect_contract($r['package'] === [], 'An invalid from_version must not match every installation.');

$noFrom = $module;
unset($noFrom['from_version']);
[$r] = http_resolve(['module_packages' => [$noFrom]], '0.8.7');
expect_contract(($r['package']['to_version'] ?? 0) === 90, 'An entry without from_version applies to any older version.');

$noteFallback = $module;
unset($noteFallback['additional_data']);
[$r, $html] = http_resolve(['module_latest_version' => '0.9.0', 'module_additional_data' => 'Top-level note', 'module_packages' => [$noteFallback]], '0.8.9');
expect_contract(strpos($html, 'Top-level note') !== false, 'module_additional_data must be used when the entry has no note.');

$githubLatest = [
    'tag_name' => 'v0.9.1',
    'html_url' => 'https://github.com/o/r/releases/tag/v0.9.1',
    'assets'   => [
        ['name' => 'update-manifest.json', 'browser_download_url' => 'https://github.test/latest.json'],
        ['name' => 'custom_update-0.9.1.zip', 'browser_download_url' => 'https://github.test/custom_update-0.9.1.zip'],
    ],
];
$oldRelease = [
    'tag_name' => 'v0.9.0',
    'assets'   => [
        ['name' => 'update-manifest.json', 'browser_download_url' => 'https://github.test/old.json'],
        ['name' => 'custom_update-0.9.0.zip', 'browser_download_url' => 'https://github.test/custom_update-0.9.0.zip'],
    ],
];
$routes = [
    'https://api.github.com/repos/o/r/releases/latest'           => $githubLatest,
    'https://api.github.com/repos/o/r/releases?per_page=4&page=1' => [$githubLatest, ['tag_name' => 'x1'], ['tag_name' => 'x2'], ['tag_name' => 'x3']],
    'https://api.github.com/repos/o/r/releases?per_page=4&page=2' => [$oldRelease],
    'https://github.test/latest.json' => ['module_latest_version' => '0.9.1', 'module_packages' => [[
        'from_version' => '0.9.0', 'to_version' => '0.9.1', 'asset_name' => 'custom_update-0.9.1.zip',
    ]]],
    'https://github.test/old.json' => $moduleOnly,
];
$gh = new Custom_update_github_provider('o', 'r', 'test', function ($url) use ($routes) {
    if (!isset($routes[$url])) {
        throw new Exception('Unexpected URL: ' . $url);
    }

    return ['body' => json_encode($routes[$url]), 'status_code' => 200];
}, ['github.test']);
$ctx = $gh->fetchContext();
$r = (new Custom_update_resolver($gh))->resolve($ctx, ['custom_update' => '0.8.9']);
expect_contract(($r['package']['download_url'] ?? '') === 'https://github.test/custom_update-0.9.0.zip', 'GitHub must paginate historical module manifests.');
expect_contract(($r['package']['sha256'] ?? '') === str_repeat('a', 64), 'GitHub history must retain the checksum.');
expect_contract(strpos($r['package']['additional_data'] ?? '', 'Module note') !== false, 'GitHub history must retain package notes.');

$r = (new Custom_update_resolver($gh))->resolve($ctx, ['custom_update' => '0.9.0']);
expect_contract(strpos($gh->describe($ctx, $r), '<a href="https://github.com/o/r/releases/tag/v0.9.1"') !== false, 'New version must link to the release of its package.');

echo "Manifest contract checks passed.\n";
