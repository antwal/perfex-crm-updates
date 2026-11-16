<?php

/**
 * Unit tests for Custom_update_http_provider. Usage: php tests/http_provider_test.php
 */

define('BASEPATH', __DIR__);

if (!function_exists('html_escape')) {
    function html_escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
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

function throwsMessage(callable $fn)
{
    try {
        $fn();
    } catch (Exception $e) {
        return $e->getMessage();
    }

    return null;
}

$manifest = [
    'latest_version'        => 343,
    'packages'              => [['from_version' => 342, 'to_version' => 343, 'asset_name' => 'core-342-343.zip']],
    'module_latest_version' => '0.4.0',
    'module_packages'       => [['from_version' => '0.3.0', 'to_version' => '0.4.0', 'url' => 'https://u.example.com/p/custom_update-0.4.0.zip']],
];

$seen = [];
$get  = function ($url, array $headers) use (&$seen, $manifest) {
    $seen[] = [$url, $headers];

    return ['body' => json_encode($manifest), 'status_code' => 200];
};

$provider = new Custom_update_http_provider('https://u.example.com/p/', 'code-1', 'UA', $get, 'https://crm.test/');
$context  = $provider->fetchContext();
check('manifest URL', $seen[0][0] === 'https://u.example.com/p/update-manifest.json');
check('bearer header sent', ($seen[0][1]['Authorization'] ?? '') === 'Bearer code-1');
check('site header sent', ($seen[0][1]['X-Site-Url'] ?? '') === 'https://crm.test/');

$resolution = (new Custom_update_resolver($provider))->resolve($context, 342, '0.3.0');
check('core package resolved', ($resolution['package']['download_url'] ?? '') === 'https://u.example.com/p/core-342-343.zip');

$resolution = (new Custom_update_resolver($provider))->resolve($context, 343, '0.3.0');
check('module package resolved via url', ($resolution['package']['download_url'] ?? '') === 'https://u.example.com/p/custom_update-0.4.0.zip');

$public = new Custom_update_http_provider('https://u.example.com', null, 'UA', $get, 'https://private-crm.example/');
$public->fetchContext();
check('no auth header for public', !isset(end($seen)[1]['Authorization']));
check('no site header for public even when configured', !isset(end($seen)[1]['X-Site-Url']));

check('asset name with slash rejected', $provider->findAssetUrlByName($context, '../x.zip') === '');

foreach ([401, 403] as $status) {
    $bad = new Custom_update_http_provider('https://u.example.com', 'c', 'UA', fn ($u, $h) => ['body' => '', 'status_code' => $status]);
    $msg = throwsMessage(fn () => $bad->fetchContext());
    check("HTTP $status mapped to purchase code error", $msg !== null && strpos($msg, 'purchase code') !== false);
}

$invalid = new Custom_update_http_provider('https://u.example.com', null, 'UA', fn ($u, $h) => ['body' => 'not json', 'status_code' => 200]);
check('invalid manifest rejected', throwsMessage(fn () => $invalid->fetchContext()) !== null);

foreach ([null, 'fake-code'] as $code) {
    $empty = new Custom_update_http_provider('https://u.example.com', $code, 'UA', fn ($u, $h) => ['body' => '{}', 'status_code' => 200]);
    $emptyResult = null;
    $error = throwsMessage(function () use ($empty, &$emptyResult) {
        $emptyResult = (new Custom_update_resolver($empty))->resolve($empty->fetchContext(), 342, '0.8.1');
    });
    $label = $code === null ? 'public' : 'purchase-code';
    check("$label empty object offers no update", $error === null
        && $emptyResult['latest_version'] === 342
        && $emptyResult['module_latest_version'] === '0.8.1'
        && $emptyResult['update_available'] === false
        && $emptyResult['target'] === 'none'
        && $emptyResult['package'] === []);
}

foreach (['[]', '{"unexpected":"value"}'] as $body) {
    $badManifest = new Custom_update_http_provider('https://u.example.com', null, 'UA', fn ($u, $h) => ['body' => $body, 'status_code' => 200]);
    check("manifest $body without version remains an error", throwsMessage(
        fn () => (new Custom_update_resolver($badManifest))->resolve($badManifest->fetchContext(), 342, '0.8.1')
    ) === 'Unable to determine the latest version from the update channel data.');
}

check('download from other host rejected', throwsMessage(fn () => $provider->download('https://evil.example.org/x.zip', sys_get_temp_dir() . '/x.zip')) !== null);
check('download over http rejected', throwsMessage(fn () => $provider->download('http://u.example.com/x.zip', sys_get_temp_dir() . '/x.zip')) !== null);
check('same-host HTTPS URL validates during resolution', $provider->validateDownloadUrl('https://u.example.com/p/package.zip') === null);
check('URL with credentials rejected during resolution', throwsMessage(fn () => $provider->validateDownloadUrl('https://user:pass@u.example.com/p/package.zip')) !== null);
check('URL on a different explicit port rejected during resolution', throwsMessage(fn () => $provider->validateDownloadUrl('https://u.example.com:444/p/package.zip')) !== null);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
