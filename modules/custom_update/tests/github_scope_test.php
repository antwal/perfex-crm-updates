<?php

/**
 * GitHub scope and history tests. Usage: php tests/github_scope_test.php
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

function makeProvider(array $releases, array $manifests, $scope = 'all', &$requests = null)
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
    }, $scope, ['github.test']);
}

function run(array $releases, array $manifests, $scope, $core, $module, &$requests = null)
{
    $provider = makeProvider($releases, $manifests, $scope, $requests);

    return (new Custom_update_resolver($provider))->resolve($provider->fetchContext(), $core, $module);
}

$r = run($releases, $manifests, 'all', 342, '0.6.9');
check('all: core still offered after a module-only latest release', ($r['core_package']['to_version'] ?? 0) === 343 && $r['target'] === 'core');
check('all: core latest version comes from the core release', $r['latest_version'] === 343);

$r = run($releases, $manifests, 'all', 342, '0.6.8');
check('all: module package found in the latest release', ($r['module_package']['to_version'] ?? 0) === 69);
check('all: core also resolved', ($r['core_package']['to_version'] ?? 0) === 343);

$r = run($releases, $manifests, 'all', 341, '0.6.7');
check('all: lagging module finds its package in history', ($r['module_package']['download_url'] ?? '') === zipUrl('mod-067-068.zip'));
check('all: lagging core finds its package in history', ($r['core_package']['download_url'] ?? '') === zipUrl('core-341-342.zip'));

$r = run($releases, $manifests, 'all', 343, '1.0.0');
check('manifest entries of other modules are ignored', empty($r['module_package']));

$r = run($releases, $manifests, 'core', 342, '0.6.8');
check('core scope: core offered', ($r['core_package']['to_version'] ?? 0) === 343);
check('core scope: modules are not checked', empty($r['module_package']) && $r['module_latest_version'] === '0.6.8');

$r = run($releases, $manifests, 'modules', 341, '0.6.8');
check('modules scope: core is not checked', empty($r['core_package']) && $r['latest_version'] === 341);
check('modules scope: module offered', ($r['module_package']['to_version'] ?? 0) === 69);
check('modules scope: no core dependency imposed', !isset($r['required_module_version']));

$requests = [];
run($releases, $manifests, 'all', 343, '0.6.9', $requests);
check('manifests are fetched once per release', count($requests) === count(array_unique($requests)));

check('invalid scope rejected', (function () {
    try {
        Custom_update_channel_factory::normalizeInput(['name' => 'X', 'owner' => 'a', 'repo' => 'b', 'scope' => 'everything']);
    } catch (Exception $e) {
        return true;
    }

    return false;
})());
$c = Custom_update_channel_factory::normalizeInput(['name' => 'X', 'owner' => 'a', 'repo' => 'b', 'scope' => 'core']);
check('scope core stored', ($c['config']['scope'] ?? '') === 'core');
$c = Custom_update_channel_factory::normalizeInput(['name' => 'X', 'owner' => 'a', 'repo' => 'b', 'scope' => '']);
check('empty scope is not stored', !array_key_exists('scope', $c['config']));
check('scope shown in the source label', Custom_update_channel_factory::sourceLabel('github', ['owner' => 'a', 'repo' => 'b', 'scope' => 'modules']) === 'a/b (modules)');
check('source label unchanged without scope', Custom_update_channel_factory::sourceLabel('github', ['owner' => 'a', 'repo' => 'b']) === 'a/b');

$policy = Custom_update_package_installer::isAllowedCorePath('modules/my_installed/x.php', ['my_installed']);
check('installed module paths are allowed', $policy);
check('manual core-only policy refuses custom_update', !Custom_update_package_installer::isAllowedCorePath('modules/custom_update/x.php', [], false));
check('manual core-only policy refuses installed modules', !Custom_update_package_installer::isAllowedCorePath('modules/my_installed/x.php', ['backup'], false));
check('manual core-only policy keeps preinstalled modules', Custom_update_package_installer::isAllowedCorePath('modules/backup/x.php', ['backup'], false));
check('uninstalled module paths are refused', !Custom_update_package_installer::isAllowedCorePath('modules/unknown/x.php', ['my_installed']));

// Must stay last: defining the constant affects every provider created afterwards.
define('CUSTOM_UPDATE_GITHUB_API_BASE', 'http://127.0.0.1:8082/');
$seen = [];
$p = new Custom_update_github_provider('o', 'r', 'test', function ($url) use (&$seen) {
    $seen[] = $url;

    return ['body' => '[]', 'status_code' => 200];
}, 'all');
try {
    $p->fetchContext();
} catch (Exception $e) {
}
check('API base constant redirects requests', $seen !== [] && strpos($seen[0], 'http://127.0.0.1:8082/repos/o/r/releases') === 0);

echo $failures === 0 ? "\nAll scope checks passed.\n" : "\n{$failures} check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
