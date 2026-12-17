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

function cu_entry($module, $from, $to, array $extra = [])
{
    $entry = ['module' => $module, 'from_version' => $from, 'to_version' => $to, 'asset_name' => $module . '-' . $to . '.zip'];

    return array_merge($entry, $extra);
}

$latestUrl = $base . '/releases/latest';
$listUrl   = $base . '/releases?per_page=4&page=1';
$sha       = str_repeat('a', 64);

// Each scenario: installed modules, GitHub routes and the expected outcome.
// expect.offers lists "module from>to url"; expect.skipped lists "module:reason"; expect.error is true when the check must fail.
return [
    'canonical_custom_update' => [
        'installed' => ['custom_update' => '0.8.9'],
        'routes'    => [
            $latestUrl => cu_release('custom_update-v0.9.0', ['update-manifest.json', 'custom_update-0.9.0.zip'], $dl),
            $listUrl   => [cu_release('custom_update-v0.9.0', [], $dl)],
            $dl . '/custom_update-v0.9.0/update-manifest.json' => ['module_latest_version' => '0.9.0', 'module_packages' => [cu_entry('custom_update', '0.8.9', '0.9.0', ['sha256' => $sha])]],
        ],
        'expect' => ['offers' => ['custom_update 0.8.9>0.9.0 ' . $dl . '/custom_update-v0.9.0/custom_update-0.9.0.zip'], 'skipped' => [], 'unattributed' => 0, 'update_available' => true],
    ],
    'multi_module_with_disabled_module_and_ignored_keys' => [
        'installed' => ['custom_update' => '0.9.0', 'sysinfo' => ['version' => '1.2.5', 'active' => false]],
        'routes'    => [
            $latestUrl => cu_release('r1', ['update-manifest.json', 'custom_update-0.9.1.zip', 'sysinfo-1.2.6.zip', 'crm_extra-1.0.1.zip'], $dl),
            $listUrl   => [cu_release('r1', [], $dl)],
            $dl . '/r1/update-manifest.json' => [
                'module_latest_version' => '0.9.1',
                'core_latest_version'   => '3.4.3',
                'module_package'        => cu_entry('custom_update', '0.9.0', '0.9.1'),
                'module_packages'       => [
                    cu_entry('sysinfo', '1.2.5', '1.2.6'),
                    cu_entry('crm_extra', '1.0.0', '1.0.1'),
                    cu_entry('custom_update', '0.9.0', '0.9.1', ['unknown_field' => true]),
                ],
            ],
        ],
        'expect' => ['offers' => [
            'sysinfo 1.2.5>1.2.6 ' . $dl . '/r1/sysinfo-1.2.6.zip',
            'custom_update 0.9.0>0.9.1 ' . $dl . '/r1/custom_update-0.9.1.zip',
        ], 'skipped' => [], 'unattributed' => 0, 'update_available' => true],
    ],
    'several_packages_for_one_module_keep_manifest_order' => [
        'installed' => ['sysinfo' => '1.2.5'],
        'routes'    => [
            $latestUrl => cu_release('r2', ['update-manifest.json', 'sysinfo-1.3.0.zip', 'sysinfo-1.2.6.zip'], $dl),
            $listUrl   => [cu_release('r2', [], $dl)],
            $dl . '/r2/update-manifest.json' => ['module_packages' => [cu_entry('sysinfo', '1.2.5', '1.3.0'), cu_entry('sysinfo', '1.2.5', '1.2.6')]],
        ],
        'expect' => ['offers' => [
            'sysinfo 1.2.5>1.3.0 ' . $dl . '/r2/sysinfo-1.3.0.zip',
            'sysinfo 1.2.5>1.2.6 ' . $dl . '/r2/sysinfo-1.2.6.zip',
        ], 'skipped' => [], 'unattributed' => 0, 'update_available' => true],
    ],
    'b17_invalid_entries_are_discarded_one_by_one' => [
        'installed' => ['custom_update' => '0.9.0', 'sysinfo' => '1.2.5', 'surveys' => '2.0.0'],
        'routes'    => [
            $latestUrl => cu_release('r3', ['update-manifest.json', 'custom_update-0.9.1.zip'], $dl),
            $listUrl   => [cu_release('r3', [], $dl)],
            $dl . '/r3/update-manifest.json' => ['module_packages' => [
                cu_entry('custom_update', '0.9.0', '0.9.1', ['additional_data' => 'Fix channel cache.']),
                cu_entry('sysinfo', '1.2.5', 126),
                ['module' => 'surveys', 'from_version' => '2.0.0', 'to_version' => '2.0.1', 'url' => 'http://cdn.example.com/surveys-2.0.1.zip'],
                ['from_version' => '1.0.0', 'to_version' => '1.0.1', 'asset_name' => 'unknown-1.0.1.zip'],
                'not an object',
                ['module' => 'crm_extra', 'to_version' => 'bad'],
            ]],
        ],
        'expect' => ['offers' => ['custom_update 0.9.0>0.9.1 ' . $dl . '/r3/custom_update-0.9.1.zip'], 'skipped' => ['sysinfo:version_format', 'surveys:download_url_policy'], 'unattributed' => 2, 'update_available' => true],
    ],
    'legacy_singular_package_only_is_a_channel_error' => [
        'installed' => ['custom_update' => '0.8.9'],
        'routes'    => [
            $latestUrl => cu_release('r4', ['update-manifest.json', 'custom_update-0.9.0.zip'], $dl),
            $listUrl   => [],
            $dl . '/r4/update-manifest.json' => ['module_latest_version' => '0.9.0', 'module_package' => ['from_version' => '0.8.9', 'to_version' => '0.9.0', 'asset_name' => 'custom_update-0.9.0.zip']],
        ],
        'expect' => ['error' => true],
    ],
    'empty_module_packages_is_a_channel_error' => [
        'installed' => ['custom_update' => '0.8.9'],
        'routes'    => [
            $latestUrl => cu_release('r5', ['update-manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/r5/update-manifest.json' => ['module_latest_version' => '0.9.0', 'module_packages' => []],
        ],
        'expect' => ['error' => true],
    ],
    'module_packages_object_is_a_channel_error' => [
        'installed' => ['custom_update' => '0.8.9'],
        'routes'    => [
            $latestUrl => cu_release('r6', ['update-manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/r6/update-manifest.json' => ['module_packages' => ['a' => cu_entry('custom_update', '0.8.9', '0.9.0')]],
        ],
        'expect' => ['error' => true],
    ],
    'core_only_manifest_is_a_channel_error' => [
        'installed' => ['custom_update' => '0.8.9'],
        'routes'    => [
            $latestUrl => cu_release('v3.4.3', ['update-manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/v3.4.3/update-manifest.json' => ['latest_version' => '3.4.3', 'packages' => [['from_version' => '3.4.2', 'to_version' => '3.4.3', 'asset_name' => 'core.zip']]],
        ],
        'expect' => ['error' => true],
    ],
    'latest_release_without_manifest_is_a_channel_error' => [
        'installed' => ['custom_update' => '0.8.8'],
        'routes'    => [
            $latestUrl => cu_release('r7', ['custom_update-from-0.8.8-to-0.8.9.zip'], $dl),
            $listUrl   => [],
        ],
        'expect' => ['error' => true],
    ],
    'legacy_manifest_file_name_is_not_read' => [
        'installed' => ['custom_update' => '0.8.8'],
        'routes'    => [
            $latestUrl => cu_release('r8', ['manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/r8/manifest.json' => ['module_packages' => [cu_entry('custom_update', '0.8.8', '0.8.9')]],
        ],
        'expect' => ['error' => true],
    ],
    'invalid_latest_manifest_json' => [
        'installed' => ['custom_update' => '0.8.8'],
        'routes'    => [
            $latestUrl => cu_release('r9', ['update-manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/r9/update-manifest.json' => 'not json',
        ],
        'expect' => ['error' => true],
    ],
    'latest_manifest_json_list' => [
        'installed' => ['custom_update' => '0.8.8'],
        'routes'    => [
            $latestUrl => cu_release('r10', ['update-manifest.json'], $dl),
            $listUrl   => [],
            $dl . '/r10/update-manifest.json' => '[]',
        ],
        'expect' => ['error' => true],
    ],
    'latest_release_missing' => [
        'installed' => ['custom_update' => '0.8.8'],
        'routes'    => [],
        'expect'    => ['error' => true],
    ],
    'invalid_latest_payload' => [
        'installed' => ['custom_update' => '0.8.8'],
        'routes'    => [$latestUrl => ['foo' => 'bar']],
        'expect'    => ['error' => true],
    ],
    'history_supplies_only_missing_modules_and_skips_unreadable_releases' => [
        'installed' => ['custom_update' => '0.9.0', 'sysinfo' => '1.2.5'],
        'routes'    => [
            $latestUrl => cu_release('r13', ['update-manifest.json', 'custom_update-0.9.1.zip'], $dl),
            $listUrl   => [
                cu_release('r13', [], $dl),
                cu_release('r12', ['update-manifest.json'], $dl),
                cu_release('r11', ['update-manifest.json', 'sysinfo-1.2.6.zip', 'custom_update-0.9.2.zip'], $dl),
            ],
            $dl . '/r13/update-manifest.json' => ['module_packages' => [cu_entry('custom_update', '0.9.0', '0.9.1')]],
            $dl . '/r12/update-manifest.json' => '{broken',
            $dl . '/r11/update-manifest.json' => ['module_packages' => [cu_entry('sysinfo', '1.2.5', '1.2.6'), cu_entry('custom_update', '0.9.0', '0.9.2')]],
        ],
        'expect' => ['offers' => [
            'custom_update 0.9.0>0.9.1 ' . $dl . '/r13/custom_update-0.9.1.zip',
            'sysinfo 1.2.5>1.2.6 ' . $dl . '/r11/sysinfo-1.2.6.zip',
        ], 'skipped' => [], 'unattributed' => 0, 'update_available' => true],
    ],
    'history_without_manifest_is_never_matched_by_file_name' => [
        'installed' => ['custom_update' => '0.8.8'],
        'routes'    => [
            $latestUrl => cu_release('r15', ['update-manifest.json', 'custom_update-0.9.1.zip'], $dl),
            $listUrl   => [cu_release('r15', [], $dl), cu_release('r14', ['custom_update-from-0.8.8-to-0.8.9.zip'], $dl)],
            $dl . '/r15/update-manifest.json' => ['module_packages' => [cu_entry('custom_update', '0.9.0', '0.9.1')]],
        ],
        'expect' => ['offers' => [], 'skipped' => [], 'unattributed' => 0, 'update_available' => false],
    ],
    'unknown_installed_version_offers_nothing' => [
        'installed' => ['custom_update' => null, 'sysinfo' => '1.2.10'],
        'routes'    => [
            $latestUrl => cu_release('r16', ['update-manifest.json', 'custom_update-0.9.0.zip'], $dl),
            $listUrl   => [],
            $dl . '/r16/update-manifest.json' => ['module_packages' => [cu_entry('custom_update', '0.8.9', '0.9.0'), cu_entry('sysinfo', '1.2.10', '1.3.0')]],
        ],
        'expect' => ['offers' => [], 'skipped' => [], 'unattributed' => 0, 'update_available' => false],
    ],
];
