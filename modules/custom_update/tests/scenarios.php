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

return [
    'core_manifest_asset_name' => [
        'current' => 341, 'module' => '0.2.7',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['update-manifest.json', 'perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl),
            $listUrl   => [cu_release('v3.4.2', [], $dl)],
            $dl . '/v3.4.2/update-manifest.json' => ['latest_version' => '3.4.2', 'additional_data' => "Note <b>x</b>\nline2", 'packages' => [['from_version' => '3.4.1', 'to_version' => '3.4.2', 'asset_name' => 'perfex-crm-update-from-3.4.1-to-3.4.2.zip']]],
        ],
    ],
    'module_only_manifest' => [
        'current' => 342, 'module' => '0.2.7',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['update-manifest.json', 'custom_update-0.2.8.zip'], $dl),
            $listUrl   => [cu_release('v3.4.2', [], $dl)],
            $dl . '/v3.4.2/update-manifest.json' => ['latest_version' => '3.4.2', 'module_latest_version' => '0.2.8', 'module_packages' => [['from_version' => '0.2.7', 'to_version' => '0.2.8', 'asset_name' => 'custom_update-0.2.8.zip']]],
        ],
    ],
    'module_package_direct_url' => [
        'current' => 342, 'module' => '0.2.7',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v3.4.2/manifest.json' => ['module_package' => ['from_version' => '0.2.7', 'to_version' => '0.2.8', 'url' => 'https://example.com/m/custom_update-0.2.8.zip']],
        ],
    ],
    'core_assets_no_manifest' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip', 'notes.txt'], $dl),
            $listUrl   => [cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl)],
        ],
    ],
    'core_history_fallback' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.3', ['perfex-crm-update-from-3.4.2-to-3.4.3.zip'], $dl),
            $listUrl   => [cu_release('v3.4.3', ['perfex-crm-update-from-3.4.2-to-3.4.3.zip'], $dl), cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl)],
        ],
    ],
    'depends_on_url' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.3', ['manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v3.4.3/manifest.json' => ['latest_version' => '3.4.3', 'depends_on' => ['version' => '3.4.2', 'url' => 'https://example.com/p/perfex-crm-update-from-3.4.1-to-3.4.2.zip']],
        ],
    ],
    'depends_on_release_tag' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.3', ['manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v3.4.3/manifest.json' => ['latest_version' => '3.4.3', 'depends_on' => ['release_tag' => 'v3.4.2']],
            $base . '/releases/tags/v3.4.2' => cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl),
        ],
    ],
    'depends_on_scalar_history' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.3', ['manifest.json'], $dl),
            $listUrl   => [cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl)],
            $dl . '/v3.4.3/manifest.json' => ['latest_version' => '3.4.3', 'depends_on' => '3.4.2'],
            $base . '/releases?per_page=10&page=1' => [cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl)],
        ],
    ],
    'module_from_history_assets' => [
        'current' => 342, 'module' => '0.2.7',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', [], $dl),
            $listUrl   => [cu_release('v3.4.2', ['custom_update-from-0.2.7-to-0.2.8.zip'], $dl)],
        ],
    ],
    'module_from_latest_assets' => [
        'current' => 342, 'module' => '0.2.7',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['custom_update-from-0.2.7-to-0.2.8.zip'], $dl),
            $listUrl   => [],
        ],
    ],
    'everything_up_to_date' => [
        'current' => 342, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['update-manifest.json'], $dl),
            $listUrl   => [cu_release('v3.4.2', [], $dl)],
            $dl . '/v3.4.2/update-manifest.json' => ['latest_version' => '3.4.2', 'module_latest_version' => '0.2.8'],
        ],
    ],
    'update_but_no_package' => [
        'current' => 340, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['notes.txt'], $dl),
            $listUrl   => [cu_release('v3.4.2', ['notes.txt'], $dl)],
        ],
    ],
    'unparsable_version' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('latest', [], $dl),
            $listUrl   => [],
        ],
    ],
    'invalid_manifest_json' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['update-manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v3.4.2/update-manifest.json' => 'not json',
        ],
    ],
    'latest_release_missing' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [],
    ],
    'invalid_latest_payload' => [
        'current' => 341, 'module' => '0.2.8',
        'routes'  => [$latestUrl => ['foo' => 'bar']],
    ],
    'null_module_version' => [
        'current' => 341, 'module' => null,
        'routes'  => [
            $latestUrl => cu_release('v3.4.2', ['perfex-crm-update-from-3.4.1-to-3.4.2.zip'], $dl),
            $listUrl   => [],
        ],
    ],
];
