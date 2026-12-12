<?php

/**
 * GitHub module history tests. Usage: php tests/github_history_test.php
 */

define('BASEPATH', __DIR__);

function html_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

function release($tag, $manifestUrl)
{
    return [
        'tag_name' => $tag,
        'assets'   => [['name' => 'update-manifest.json', 'browser_download_url' => $manifestUrl]],
    ];
}

function zipUrl($name)
{
    return 'https://github.test/' . $name;
}

// Releases (newest first): module-only 0.6.9, core-only 3.4.3, core 3.4.2 + module 0.6.8.
$releases = [
    release('v0.6.9', 'https://github.test/m3.json'),
    release('v3.4.3', 'https://github.test/m2.json'),
    release('v3.4.2', 'https://github.test/m1.json'),
];
$manifests = [
    'https://github.test/m3.json' => [
        'module_latest_version' => '0.6.9',
        'module_packages'       => [['module' => 'custom_update', 'from_version' => '0.6.8', 'to_version' => '0.6.9', 'url' => zipUrl('mod-068-069.zip')]],
    ],
    'https://github.test/m2.json' => [
        'core_latest_version' => 343,
        'core_packages'       => [['from_version' => 342, 'to_version' => 343, 'url' => zipUrl('core-342-343.zip')]],
    ],
    'https://github.test/m1.json' => [
        'core_latest_version'   => 342,
        'core_packages'         => [['from_version' => 341, 'to_version' => 342, 'url' => zipUrl('core-341-342.zip')]],
        'module_latest_version' => '0.6.8',
        'module_packages'       => [
            ['from_version' => '0.6.7', 'to_version' => '0.6.8', 'url' => zipUrl('mod-067-068.zip')],
            ['module' => 'other_module', 'from_version' => '1.0.0', 'to_version' => '1.1.0', 'url' => zipUrl('other-100-110.zip')],
        ],
    ],
];

function makeProvider(array $releases, array $manifests, &$requests = null)
{
    $routes = $manifests + [
        'https://api.github.com/repos/o/r/releases/latest' => $releases[0],
        'https://api.github.com/repos/o/r/releases?per_page=4&page=1' => $releases,
    ];

    return new Custom_update_github_provider('o', 'r', 'test', function ($url) use ($routes, &$requests) {
        $requests[] = $url;
        if (!isset($routes[$url])) {
            return ['body' => '[]', 'status_code' => 200];
        }

        return ['body' => json_encode($routes[$url]), 'status_code' => 200];
    }, ['github.test']);
}

function run(array $releases, array $manifests, $module, &$requests = null)
{
    $provider = makeProvider($releases, $manifests, $requests);

    return (new Custom_update_resolver($provider))->resolve($provider->fetchContext(), ['custom_update' => $module]);
}

$r = run($releases, $manifests, '0.6.8');
check('module package found in the latest release', ($r['package']['to_version'] ?? 0) === 69 && $r['target_module'] === 'custom_update');
check('module-only latest release sets no core note', $r['core_data_ignored'] === false);

$r = run($releases, $manifests, '0.6.7');
check('lagging module finds its package in history', ($r['package']['download_url'] ?? '') === zipUrl('mod-067-068.zip'));
check('core packages in history are never offered', count($r['targets']) === 1);

$r = run($releases, $manifests, '0.6.9');
check('up to date module offers nothing', $r['package'] === [] && $r['update_available'] === false);

$r = run($releases, $manifests, '1.0.0');
check('manifest entries of other modules are ignored', $r['package'] === []);

$coreLatest = $releases;
array_unshift($coreLatest, release('v3.4.4', 'https://github.test/m4.json'));
$coreManifests = $manifests + ['https://github.test/m4.json' => [
    'core_latest_version' => 344,
    'core_packages'       => [['from_version' => 343, 'to_version' => 344, 'url' => zipUrl('core-343-344.zip')]],
]];
$r = run(array_slice($coreLatest, 0, 4), $coreManifests, '0.6.8');
check('core-only latest release: module found in an older release', ($r['package']['download_url'] ?? '') === zipUrl('mod-068-069.zip'));
check('core-only latest release: core data note', $r['core_data_ignored'] === true);

$requests = [];
run($releases, $manifests, '0.6.9', $requests);
check('manifests are fetched once per release', count($requests) === count(array_unique($requests)));

$assetRelease = [[
    'tag_name' => 'v0.9.0',
    'assets'   => [
        ['name' => 'custom_update_extra-from-0.8.9-to-0.9.0.zip', 'browser_download_url' => zipUrl('extra.zip')],
        ['name' => 'perfex-crm-update-from-0.8.9-to-0.9.0.zip', 'browser_download_url' => zipUrl('core.zip')],
        ['name' => 'custom_update-from-0.8.9-to-0.9.0.zip', 'browser_download_url' => zipUrl('cu.zip')],
    ],
]];
$r = run($assetRelease, [], '0.8.9');
check('asset fallback matches only the module name prefix', ($r['package']['download_url'] ?? '') === zipUrl('cu.zip'));

$c = Custom_update_channel_factory::normalizeInput(['name' => 'X', 'owner' => 'a', 'repo' => 'b', 'scope' => 'core']);
check('scope is no longer accepted or stored', !array_key_exists('scope', $c['config']));
check('legacy scope is not shown in the source label', Custom_update_channel_factory::sourceLabel('github', ['owner' => 'a', 'repo' => 'b', 'scope' => 'modules']) === 'a/b');

// Must stay last: defining the constant affects every provider created afterwards.
define('CUSTOM_UPDATE_GITHUB_API_BASE', 'http://127.0.0.1:8082/');
$seen = [];
$p = new Custom_update_github_provider('o', 'r', 'test', function ($url) use (&$seen) {
    $seen[] = $url;

    return ['body' => '[]', 'status_code' => 200];
});
try {
    $p->fetchContext();
} catch (Exception $e) {
}
check('API base constant redirects requests', $seen !== [] && strpos($seen[0], 'http://127.0.0.1:8082/repos/o/r/releases') === 0);

echo $failures === 0 ? "\nAll GitHub history checks passed.\n" : "\n{$failures} check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
