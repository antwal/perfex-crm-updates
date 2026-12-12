<?php

$base = 'https://api.github.com/repos/o/r';
$dl   = 'https://github.com/o/r/releases/download';

function cu_release($tag, array $assetNames, $dl)
{
    $assets = [];
    foreach ($assetNames as $name) {
        $assets[] = ['name' => $name, 'browser_download_url' => $dl . '/' . $tag . '/' . $name];
    }

    return ['tag_name' => $tag, 'name' => 'Release ' . $tag, 'html_url' => 'https://github.com/o/r/releases/tag/' . $tag, 'assets' => $assets];
}

$latestUrl = $base . '/releases/latest';
$listUrl   = $base . '/releases?per_page=4&page=1';

// Each scenario: installed custom_update version, GitHub routes and the expected module-only outcome.
// expect.package is the download URL of the offered package ('' when none); expect.error is true when the check must fail.
return [
    'module_only_manifest' => [
        'module' => '0.2.7',
        'routes' => [
            $latestUrl => cu_release('v0.2.8', ['update-manifest.json', 'custom_update-0.2.8.zip'], $dl),
            $listUrl   => [cu_release('v0.2.8', [], $dl)],
            $dl . '/v0.2.8/update-manifest.json' => ['module_latest_version' => '0.2.8', 'module_packages' => [['from_version' => '0.2.7', 'to_version' => '0.2.8', 'asset_name' => 'custom_update-0.2.8.zip']]],
        ],
        'expect' => ['package' => $dl . '/v0.2.8/custom_update-0.2.8.zip', 'update_available' => true, 'core_data_ignored' => false],
    ],
    'combined_manifest_ignores_core' => [
        'module' => '0.2.7',
        'routes' => [
            $latestUrl => cu_release('v3.4.2', ['update-manifest.json', 'custom_update-0.2.8.zip', 'perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl),
            $listUrl   => [cu_release('v3.4.2', [], $dl)],
            $dl . '/v3.4.2/update-manifest.json' => [
                'latest_version' => '3.4.2',
                'packages' => [['from_version' => '3.4.1', 'to_version' => '3.4.2', 'asset_name' => 'perfex-crm-update-from-3.4.1-to-3.4.2.zip']],
                'module_latest_version' => '0.2.8',
                'module_packages' => [['from_version' => '0.2.7', 'to_version' => '0.2.8', 'asset_name' => 'custom_update-0.2.8.zip']],
            ],
        ],
        'expect' => ['package' => $dl . '/v3.4.2/custom_update-0.2.8.zip', 'update_available' => true, 'core_data_ignored' => true],
    ],
    'module_package_direct_url' => [
        'module' => '0.2.7',
        'routes' => [
            $latestUrl => cu_release('v0.2.8', ['manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v0.2.8/manifest.json' => ['module_package' => ['from_version' => '0.2.7', 'to_version' => '0.2.8', 'url' => 'https://github.com/m/custom_update-0.2.8.zip']],
        ],
        'expect' => ['package' => 'https://github.com/m/custom_update-0.2.8.zip', 'update_available' => true, 'core_data_ignored' => false],
    ],
    'core_assets_no_manifest' => [
        'module' => '0.2.8',
        'routes' => [
            $latestUrl => cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip', 'notes.txt'], $dl),
            $listUrl   => [cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl)],
        ],
        'expect' => ['package' => '', 'update_available' => false, 'core_data_ignored' => false],
    ],
    'core_only_manifest' => [
        'module' => '0.2.8',
        'routes' => [
            $latestUrl => cu_release('v3.4.3', ['manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v3.4.3/manifest.json' => ['latest_version' => '3.4.3', 'depends_on' => ['version' => '3.4.2', 'url' => 'https://github.com/p/perfex-crm-update-from-3.4.1-to-3.4.2.zip']],
        ],
        'expect' => ['package' => '', 'update_available' => false, 'core_data_ignored' => true],
    ],
    'module_from_history_assets' => [
        'module' => '0.2.7',
        'routes' => [
            $latestUrl => cu_release('v0.2.9', [], $dl),
            $listUrl   => [cu_release('v0.2.8', ['custom_update-from-0.2.7-to-0.2.8.zip'], $dl)],
        ],
        'expect' => ['package' => $dl . '/v0.2.8/custom_update-from-0.2.7-to-0.2.8.zip', 'update_available' => true, 'core_data_ignored' => false],
    ],
    'module_from_latest_assets' => [
        'module' => '0.2.7',
        'routes' => [
            $latestUrl => cu_release('v0.2.8', ['custom_update-from-0.2.7-to-0.2.8.zip'], $dl),
            $listUrl   => [],
        ],
        'expect' => ['package' => $dl . '/v0.2.8/custom_update-from-0.2.7-to-0.2.8.zip', 'update_available' => true, 'core_data_ignored' => false],
    ],
    'everything_up_to_date' => [
        'module' => '0.2.8',
        'routes' => [
            $latestUrl => cu_release('v0.2.8', ['update-manifest.json'], $dl),
            $listUrl   => [cu_release('v0.2.8', [], $dl)],
            $dl . '/v0.2.8/update-manifest.json' => ['module_latest_version' => '0.2.8'],
        ],
        'expect' => ['package' => '', 'update_available' => false, 'core_data_ignored' => false],
    ],
    'update_but_no_package' => [
        'module' => '0.2.7',
        'routes' => [
            $latestUrl => cu_release('v0.2.9', ['update-manifest.json'], $dl),
            $listUrl   => [cu_release('v0.2.9', [], $dl)],
            $dl . '/v0.2.9/update-manifest.json' => ['module_latest_version' => '0.2.9', 'module_packages' => [['from_version' => '0.2.8', 'to_version' => '0.2.9', 'asset_name' => 'custom_update-0.2.9.zip']]],
        ],
        'expect' => ['package' => '', 'update_available' => true, 'core_data_ignored' => false],
    ],
    'invalid_manifest_json' => [
        'module' => '0.2.8',
        'routes' => [
            $latestUrl => cu_release('v0.2.9', ['update-manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v0.2.9/update-manifest.json' => 'not json',
        ],
        'expect' => ['error' => true],
    ],
    'latest_release_missing' => [
        'module' => '0.2.8',
        'routes' => [],
        'expect' => ['error' => true],
    ],
    'invalid_latest_payload' => [
        'module' => '0.2.8',
        'routes' => [$latestUrl => ['foo' => 'bar']],
        'expect' => ['error' => true],
    ],
    'unknown_module_version' => [
        'module' => null,
        'routes' => [
            $latestUrl => cu_release('v0.2.8', ['custom_update-from-0.2.7-to-0.2.8.zip'], $dl),
            $listUrl   => [],
        ],
        'expect' => ['package' => '', 'update_available' => false, 'core_data_ignored' => false],
    ],
];
