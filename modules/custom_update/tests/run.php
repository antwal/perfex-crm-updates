<?php

/**
 * Module-only regression tests for the custom_update resolver, GitHub provider and package policy.
 *
 * Usage (from the module directory): php tests/run.php
 *
 * This folder is a development aid and is excluded from release ZIPs.
 */

define('BASEPATH', __DIR__);

if (!function_exists('html_escape')) {
    function html_escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

$scenarios = require __DIR__ . '/scenarios.php';
$failures  = 0;

function check($label, $condition, $detail, &$failures)
{
    if ($condition) {
        echo "PASS  {$label}\n";

        return;
    }

    $failures++;
    echo "FAIL  {$label}\n  {$detail}\n";
}

function route_http(array $routes, $url)
{
    if (!array_key_exists($url, $routes)) {
        throw new Exception('GitHub API returned HTTP 404 for ' . $url);
    }

    return ['body' => is_string($routes[$url]) ? $routes[$url] : json_encode($routes[$url]), 'status_code' => 200];
}

function run_scenario(array $scenario)
{
    $routes   = $scenario['routes'];
    $provider = new Custom_update_github_provider('o', 'r', 'ua', function ($url) use ($routes) {
        return route_http($routes, $url);
    });

    try {
        $resolution = (new Custom_update_resolver($provider))->resolve($provider->fetchContext(), $scenario['installed']);
    } catch (Exception $e) {
        return ['error' => true];
    }

    return [
        'offers'           => array_map(function ($offer) {
            return $offer['module'] . ' ' . $offer['from_version'] . '>' . $offer['to_version'] . ' ' . $offer['download_url'];
        }, $resolution['offers']),
        'skipped'          => array_map(function ($skipped) {
            return $skipped['module'] . ':' . $skipped['reason'];
        }, $resolution['skipped']),
        'unattributed'     => $resolution['unattributed'],
        'update_available' => $resolution['update_available'],
    ];
}

foreach ($scenarios as $name => $scenario) {
    $actual = run_scenario($scenario);
    check('scenario ' . $name, $actual === $scenario['expect'], 'expected ' . json_encode($scenario['expect']) . ', got ' . json_encode($actual), $failures);
}

$pathCases = [
    'modules'                                  => true,
    'modules/custom_update'                    => true,
    'modules/custom_update/custom_update.php'  => true,
    'modules/custom_update/libraries/x.php'    => true,
    'modules/custom_update_extra/x.php'        => false,
    'modules/sysinfo/sysinfo.php'              => false,
    'modules/surveys/surveys.php'              => false,
    'application/config/migration.php'         => false,
    'assets/js/app.js'                         => false,
    'system/core/CodeIgniter.php'              => false,
    'pipe.php'                                 => false,
    'index.php'                                => false,
    'META-INF/custom-update-patch.json'        => false,
];

foreach ($pathCases as $path => $expected) {
    check('path ' . $path, Custom_update_package_installer::isAllowedModulePath($path, 'custom_update') === $expected, 'expected ' . var_export($expected, true), $failures);
}

function build_zip(array $entries)
{
    $file = tempnam(sys_get_temp_dir(), 'cu');
    $zip  = new ZipArchive();
    $zip->open($file, ZipArchive::OVERWRITE);
    foreach ($entries as $name => $contents) {
        if (substr($name, -1) === '/') {
            $zip->addEmptyDir(rtrim($name, '/'));
        } else {
            $zip->addFromString($name, $contents);
        }
    }
    $zip->close();

    return $file;
}

$main      = 'modules/custom_update/custom_update.php';
$header090 = "<?php\n/*\nModule Name: Custom Update Channel\nVersion: 0.9.0\n*/\n";

$zipCases = [
    'valid_package' => [
        [$main => $header090, 'modules/custom_update/libraries/a.php' => 'x'],
        'ok',
    ],
    'valid_with_directory_entries_and_junk' => [
        ['modules/' => '', 'modules/custom_update/' => '', $main => $header090, '__MACOSX/x' => 'x', 'modules/custom_update/.DS_Store' => 'x'],
        'ok',
    ],
    'ds_store_outside_module' => [
        [$main => $header090, 'application/config/.DS_Store' => 'x'],
        'Disallowed path found in module package: application/config/.DS_Store',
    ],
    'only_ds_store_in_module' => [
        ['modules/custom_update/.DS_Store' => 'x'],
        'Package does not contain modules/custom_update/custom_update.php.',
    ],
    'core_file' => [
        [$main => $header090, 'application/config/migration.php' => 'x'],
        'Disallowed path found in module package: application/config/migration.php',
    ],
    'other_module' => [
        [$main => $header090, 'modules/sysinfo/sysinfo.php' => 'x'],
        'Disallowed path found in module package: modules/sysinfo/sysinfo.php',
    ],
    'prefix_lookalike_module' => [
        [$main => $header090, 'modules/custom_update_extra/x.php' => 'x'],
        'Disallowed path found in module package: modules/custom_update_extra/x.php',
    ],
    'meta_inf_descriptor' => [
        [$main => $header090, 'META-INF/custom-update-patch.json' => '{}'],
        'Disallowed path found in module package: META-INF/custom-update-patch.json',
    ],
    'traversal' => [
        [$main => $header090, 'modules/custom_update/../../index.php' => 'x'],
        'Disallowed path found in module package: modules/custom_update/../../index.php',
    ],
    'missing_main_file' => [
        ['modules/custom_update/libraries/a.php' => 'x'],
        'Package does not contain modules/custom_update/custom_update.php.',
    ],
    'empty_zip' => [
        ['modules/custom_update/' => ''],
        'Package does not contain modules/custom_update/custom_update.php.',
    ],
    'version_mismatch' => [
        [$main => "<?php\n/*\nVersion: 0.8.9\n*/\n"],
        'Package version 0.8.9 does not match the manifest version 0.9.0.',
    ],
    'version_missing' => [
        [$main => "<?php\n"],
        'Package version unknown does not match the manifest version 0.9.0.',
    ],
];

foreach ($zipCases as $name => [$entries, $expected]) {
    $file = build_zip($entries);
    try {
        Custom_update_package_installer::validateModulePackage($file, 'custom_update', '0.9.0');
        $actual = 'ok';
    } catch (Exception $e) {
        $actual = $e->getMessage();
    }
    unlink($file);
    check('zip ' . $name, $actual === $expected, 'expected "' . $expected . '", got "' . $actual . '"', $failures);
}

$requiresCases = [
    'requires_absent'          => ['', '3.4.0', 'ok'],
    'requires_exact_met'       => ["Requires at least: 3.4.2\n", '3.4.2', 'ok'],
    'requires_exact_newer'     => ["Requires at least: 3.4.2\n", '4.0.0', 'ok'],
    'requires_exact_below'     => ["Requires at least: 3.4.2\n", '3.4.1', 'custom_update requires Perfex CRM 3.4.2 or later; detected version: 3.4.1.'],
    'requires_series_met'      => ["Requires at least: 3.4.*\n", '3.4.0', 'ok'],
    'requires_series_later'    => ["Requires at least: 3.4.*\n", '3.5.0', 'ok'],
    'requires_series_below'    => ["Requires at least: 3.4.*\n", '3.3.9', 'custom_update requires Perfex CRM 3.4.* or later; detected version: 3.3.9.'],
    'requires_invalid_short'   => ["Requires at least: 3.4\n", '3.4.3', 'The package of custom_update declares an invalid "Requires at least" header: 3.4. Use X.Y.Z or X.Y.*.'],
    'requires_invalid_operator'=> ["Requires at least: >=3.4.0\n", '3.4.3', 'The package of custom_update declares an invalid "Requires at least" header: >=3.4.0. Use X.Y.Z or X.Y.*.'],
    'requires_invalid_empty'   => ["Requires at least:\n", '3.4.3', 'The package of custom_update declares an invalid "Requires at least" header: . Use X.Y.Z or X.Y.*.'],
];

foreach ($requiresCases as $name => [$header, $perfex, $expected]) {
    $file = build_zip([$main => "<?php\n/*\nModule Name: Custom Update Channel\nVersion: 0.9.0\n" . $header . "*/\n"]);
    try {
        Custom_update_package_installer::validateModulePackage($file, 'custom_update', '0.9.0', $perfex);
        $actual = 'ok';
    } catch (Exception $e) {
        $actual = $e->getMessage();
    }
    unlink($file);
    check('zip ' . $name, $actual === $expected, 'expected "' . $expected . '", got "' . $actual . '"', $failures);
}

$invalidName = null;
try {
    Custom_update_package_installer::validateModulePackage(__FILE__, '../custom_update', '0.9.0');
} catch (Exception $e) {
    $invalidName = $e->getMessage();
}
check('invalid module name rejected', $invalidName === 'Invalid module name: ../custom_update', 'got ' . var_export($invalidName, true), $failures);

echo $failures === 0 ? "\nAll checks passed.\n" : "\n{$failures} check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
