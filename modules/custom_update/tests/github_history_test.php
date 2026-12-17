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

function zipUrl($name)
{
    return 'https://github.test/' . $name;
}

function release($tag, $manifestUrl, array $extraAssets = [])
{
    $assets = $manifestUrl === null ? [] : [['name' => 'update-manifest.json', 'browser_download_url' => $manifestUrl]];
    foreach ($extraAssets as $name) {
        $assets[] = ['name' => $name, 'browser_download_url' => zipUrl($name)];
    }

    return ['tag_name' => $tag, 'html_url' => 'https://github.com/o/r/releases/tag/' . $tag, 'assets' => $assets];
}

function entry($module, $from, $to)
{
    return ['module' => $module, 'from_version' => $from, 'to_version' => $to, 'url' => zipUrl($module . '-' . $from . '-' . $to . '.zip')];
}

function makeProvider(array $pages, array $manifests, &$requests = null)
{
    $routes = $manifests + ['https://api.github.com/repos/o/r/releases/latest' => $pages[0][0]];
    foreach ($pages as $index => $page) {
        $routes['https://api.github.com/repos/o/r/releases?per_page=4&page=' . ($index + 1)] = $page;
    }

    return new Custom_update_github_provider('o', 'r', 'test', function ($url) use ($routes, &$requests) {
        $requests[] = $url;
        if (!array_key_exists($url, $routes)) {
            return ['body' => '[]', 'status_code' => 200];
        }

        return ['body' => is_string($routes[$url]) ? $routes[$url] : json_encode($routes[$url]), 'status_code' => 200];
    }, ['github.test']);
}

function run(array $pages, array $manifests, array $installed, &$requests = null)
{
    $provider = makeProvider($pages, $manifests, $requests);

    return (new Custom_update_resolver($provider))->resolve($provider->fetchContext(), $installed);
}

function offers(array $result)
{
    return array_map(fn ($o) => $o['module'] . ' ' . $o['to_version'] . ' ' . $o['release_url'], $result['offers']);
}

// Releases (newest first): custom_update 0.6.9, an unreadable manifest, sysinfo 1.0.1 + custom_update 0.6.8, no manifest.
$pages = [[
    release('custom_update-v0.6.9', 'https://github.test/m4.json'),
    release('broken', 'https://github.test/m3.json'),
    release('sysinfo-v1.0.1', 'https://github.test/m2.json'),
    release('assets-only', null, ['sysinfo-from-1.0.1-to-1.0.2.zip']),
]];
$manifests = [
    'https://github.test/m4.json' => ['module_latest_version' => '0.6.9', 'module_packages' => [entry('custom_update', '0.6.8', '0.6.9')]],
    'https://github.test/m3.json' => '{not json',
    'https://github.test/m2.json' => ['module_packages' => [entry('sysinfo', '1.0.0', '1.0.1'), entry('custom_update', '0.6.7', '0.6.8')]],
];
$tag = 'https://github.com/o/r/releases/tag/';

$r = run($pages, $manifests, ['custom_update' => '0.6.8']);
check('latest release offer links to its release', offers($r) === ['custom_update 0.6.9 ' . $tag . 'custom_update-v0.6.9']);

$r = run($pages, $manifests, ['custom_update' => '0.6.7', 'sysinfo' => '1.0.0']);
check('lagging modules find their packages in history in manifest order, skipping an unreadable release', offers($r) === [
    'sysinfo 1.0.1 ' . $tag . 'sysinfo-v1.0.1',
    'custom_update 0.6.8 ' . $tag . 'sysinfo-v1.0.1',
]);

$r = run($pages, $manifests, ['sysinfo' => '1.0.1']);
check('history never matches packages by file name', $r['offers'] === [] && $r['update_available'] === false);

$requests = [];
run($pages, $manifests, ['custom_update' => '0.6.8'], $requests);
check('history is not read when every module has an offer in the latest release', !in_array('https://github.test/m2.json', $requests, true));

$requests = [];
run($pages, $manifests, ['custom_update' => '0.6.7'], $requests);
check('manifests are fetched once per release', count($requests) === count(array_unique($requests)));

$requests = [];
$r = run($pages, $manifests, ['sysinfo' => '1.0.0', 'custom_update' => '0.6.8'], $requests);
check('history search stops once every missing module has an offer', !in_array('https://api.github.com/repos/o/r/releases?per_page=4&page=2', $requests, true)
    && offers($r) === ['custom_update 0.6.9 ' . $tag . 'custom_update-v0.6.9', 'sysinfo 1.0.1 ' . $tag . 'sysinfo-v1.0.1']);

$manyPages = [];
for ($page = 0; $page < 7; $page++) {
    $manyPages[] = [release('p' . $page . 'a', null), release('p' . $page . 'b', null), release('p' . $page . 'c', null), release('p' . $page . 'd', null)];
}
$manyPages[0][0] = release('latest', 'https://github.test/latest.json');
$requests = [];
run($manyPages, ['https://github.test/latest.json' => ['module_packages' => [entry('custom_update', '0.6.8', '0.6.9')]]], ['sysinfo' => '1.0.0'], $requests);
check('history stops after five pages', in_array('https://api.github.com/repos/o/r/releases?per_page=4&page=5', $requests, true)
    && !in_array('https://api.github.com/repos/o/r/releases?per_page=4&page=6', $requests, true));

$draft = $pages;
$draft[0][2]['prerelease'] = true;
$r = run($draft, $manifests, ['sysinfo' => '1.0.0']);
check('prereleases are skipped in history', $r['offers'] === []);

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
