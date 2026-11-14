<?php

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

$latest = [
    'core_latest_version' => 343,
    'core_packages' => [['from_version' => 342, 'to_version' => 343, 'asset_name' => 'core-342-343.zip', 'sha256' => str_repeat('b', 64), 'additional_data' => 'Latest core']],
    'module_latest_version' => '0.6.7',
    'module_packages' => [['to_version' => '0.6.7', 'asset_name' => 'module.zip', 'additional_data' => 'Module note']],
];
$old = ['core_packages' => [['from_version' => 341, 'to_version' => 342, 'asset_name' => 'core-341-342.zip', 'sha256' => str_repeat('a', 64), 'additional_data' => 'Old core']]];
$latest['core_history'] = ['core-342.json'];
$get = function ($url, $headers) use ($latest, $old) {
    $files = ['https://u.test/update-manifest.json' => $latest, 'https://u.test/core-342.json' => $old];
    if (!isset($files[$url])) {
        return ['body' => '', 'status_code' => 404];
    }
    return ['body' => json_encode($files[$url]), 'status_code' => 200];
};
$provider = new Custom_update_http_provider('https://u.test', null, 'test', $get);
$resolver = new Custom_update_resolver($provider);
$context = $provider->fetchContext();
$r = $resolver->resolve($context, 341, '0.6.6');
expect_contract($r['target'] === 'module', 'Module dependency must be installed before core.');
expect_contract(($r['core_package']['sha256'] ?? '') === str_repeat('a', 64), 'Historic core checksum must be retained.');
expect_contract(strpos($provider->describe($context, $r, 341, '0.6.6'), 'Old core') !== false, 'Historic package note must be displayed.');
$r = $resolver->resolve($context, 341, '0.6.7');
expect_contract($r['target'] === 'core' && $r['package']['to_version'] === 342, 'Historic core package must be offered after module update.');
$r = $resolver->resolve($context, 342, '0.6.8');
expect_contract($r['target'] === 'core' && $r['package']['to_version'] === 343, 'Newer module version must satisfy dependency.');
expect_contract(strpos($provider->describe($context, $r, 342, '0.6.8'), 'satisfies this requirement') !== false, 'A satisfied dependency must be displayed.');

$blocked = $latest;
$blocked['module_packages'][0]['from_version'] = '0.6.5';
$p = new Custom_update_http_provider('https://u.test', null, 'test', fn ($url, $headers) => ['body' => json_encode($blocked), 'status_code' => 200]);
$r = (new Custom_update_resolver($p))->resolve($p->fetchContext(), 342, '0.6.6');
expect_contract($r['target'] === 'none' && empty($r['package']), 'Core must remain blocked if the required module package is incompatible.');
expect_contract(strpos($p->describe($p->fetchContext(), $r, 342, '0.6.6'), 'No compatible module package') !== false, 'Blocked dependency must be explained.');

$missing = $latest;
$missing['module_packages'] = [];
$p = new Custom_update_http_provider('https://u.test', null, 'test', fn ($url, $headers) => ['body' => json_encode($missing), 'status_code' => 200]);
$r = (new Custom_update_resolver($p))->resolve($p->fetchContext(), 342, '0.6.6');
expect_contract($r['target'] === 'core', 'A manifest without a module package must not impose a dependency.');

$moduleOnly = ['module_latest_version' => '0.6.7', 'module_packages' => $latest['module_packages']];
$p = new Custom_update_http_provider('https://u.test', null, 'test', fn ($url, $headers) => ['body' => json_encode($moduleOnly), 'status_code' => 200]);
$r = (new Custom_update_resolver($p))->resolve($p->fetchContext(), 342, '0.6.6');
expect_contract($r['target'] === 'module' && $r['latest_version'] === 342, 'A module-only manifest must not require a core version.');

$invalidFrom = ['core_latest_version' => 343, 'core_packages' => [['from_version' => 'invalid', 'to_version' => 343, 'asset_name' => 'core.zip']]];
$p = new Custom_update_http_provider('https://u.test', null, 'test', fn ($url, $headers) => ['body' => json_encode($invalidFrom), 'status_code' => 200]);
$r = (new Custom_update_resolver($p))->resolve($p->fetchContext(), 342, '0.6.7');
expect_contract(empty($r['package']), 'Invalid from_version must not match every installation.');

$githubLatest = [
    'tag_name' => 'v343',
    'assets' => [
        ['name' => 'update-manifest.json', 'browser_download_url' => 'https://github.test/latest.json'],
        ['name' => 'core-342-343.zip', 'browser_download_url' => 'https://github.test/core-latest.zip'],
    ],
];
$oldRelease = [
    'tag_name' => 'v342',
    'assets' => [
        ['name' => 'update-manifest.json', 'browser_download_url' => 'https://github.test/old.json'],
        ['name' => 'core-341-342.zip', 'browser_download_url' => 'https://github.test/core-old.zip'],
    ],
];
$routes = [
    'https://api.github.com/repos/o/r/releases/latest' => $githubLatest,
    'https://api.github.com/repos/o/r/releases?per_page=4&page=1' => [$githubLatest, ['tag_name' => 'x1'], ['tag_name' => 'x2'], ['tag_name' => 'x3']],
    'https://api.github.com/repos/o/r/releases?per_page=4&page=2' => [$oldRelease],
    'https://github.test/latest.json' => array_diff_key($latest, ['core_history' => true]),
    'https://github.test/old.json' => $old,
];
$gh = new Custom_update_github_provider('o', 'r', 'test', function ($url) use ($routes) {
    if (!isset($routes[$url])) {
        throw new Exception('Unexpected URL: ' . $url);
    }
    return ['body' => json_encode($routes[$url]), 'status_code' => 200];
}, 'all', ['github.test']);
$ctx = $gh->fetchContext();
$r = (new Custom_update_resolver($gh))->resolve($ctx, 341, '0.6.7');
expect_contract(($r['package']['download_url'] ?? '') === 'https://github.test/core-old.zip', 'GitHub must paginate historical manifests.');
expect_contract(($r['package']['sha256'] ?? '') === str_repeat('a', 64), 'GitHub history must retain the checksum.');
expect_contract(($r['package']['additional_data'] ?? '') === 'Old core', 'GitHub history must retain package notes.');

$legacy = $old['core_packages'][0];
unset($legacy['additional_data']);
$routes['https://github.test/old.json'] = ['packages' => [$legacy], 'additional_data' => 'Legacy core note'];
$gh = new Custom_update_github_provider('o', 'r', 'test', function ($url) use ($routes) {
    if (!isset($routes[$url])) {
        throw new Exception('Unexpected URL: ' . $url);
    }
    return ['body' => json_encode($routes[$url]), 'status_code' => 200];
}, 'all', ['github.test']);
$ctx = $gh->fetchContext();
$r = (new Custom_update_resolver($gh))->resolve($ctx, 341, '0.6.7');
expect_contract(($r['package']['additional_data'] ?? '') === 'Legacy core note', 'Historic legacy notes must follow the package.');

$linked = Custom_update_resolver::renderUpdateBlocks(
    ['latest_version' => 342, 'core_package' => ['name' => 'a.zip', 'release_url' => 'https://github.com/o/r/releases/tag/v342']],
    341,
    '0.6.7'
);
expect_contract(strpos($linked, '<a href="https://github.com/o/r/releases/tag/v342"') !== false, 'New version must link to the release of its package.');

echo "Manifest contract checks passed.\n";
