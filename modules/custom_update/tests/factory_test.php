<?php

/**
 * Unit tests for Custom_update_channel_factory. Usage: php tests/factory_test.php
 */

define('BASEPATH', __DIR__);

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

function throws(callable $fn)
{
    try {
        $fn();
    } catch (Exception $e) {
        return true;
    }

    return false;
}

$ok = Custom_update_channel_factory::normalizeInput(['name' => ' Main ', 'type' => 'github', 'owner' => 'antwal', 'repo' => 'perfex-crm-updates', 'enabled' => '1']);
check('normalize trims name', $ok['name'] === 'Main');
check('normalize config', $ok['config'] === [
    'owner' => 'antwal',
    'repo'  => 'perfex-crm-updates',
    'allowed_download_hosts' => [
        'github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
    ],
]);
check('normalize enabled', $ok['enabled'] === 1);

$off = Custom_update_channel_factory::normalizeInput(['name' => 'X', 'owner' => 'a', 'repo' => 'b', 'enabled' => '0']);
check('enabled=0 disables', $off['enabled'] === 0);

$missing = Custom_update_channel_factory::normalizeInput(['name' => 'X', 'owner' => 'a', 'repo' => 'b']);
check('enabled defaults to 1', $missing['enabled'] === 1);

check('empty name rejected', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => '', 'owner' => 'a', 'repo' => 'b'])));
check('long name rejected', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => str_repeat('a', 101), 'owner' => 'a', 'repo' => 'b'])));
check('unknown type rejected', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => 'X', 'type' => 'ftp', 'owner' => 'a', 'repo' => 'b'])));
check('invalid owner rejected', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => 'X', 'owner' => 'bad/owner', 'repo' => 'b'])));

check('sourceLabel', Custom_update_channel_factory::sourceLabel('github', '{"owner":"a","repo":"b"}') === 'a/b');
check('decodeConfig invalid json', Custom_update_channel_factory::decodeConfig('{oops') === []);

$provider = Custom_update_channel_factory::createProvider(['type' => 'github', 'config' => '{"owner":"a","repo":"b"}']);
check('createProvider github', $provider instanceof Custom_update_github_provider);
check('createProvider unsupported', throws(fn () => Custom_update_channel_factory::createProvider(['type' => 'x', 'config' => '{}'])));

$http = Custom_update_channel_factory::normalizeInput(['name' => 'S', 'type' => 'http', 'url' => 'https://u.example.com/p/']);
check('http config', $http['config'] === ['url' => 'https://u.example.com/p']);
check('http rejects plain http', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => 'S', 'type' => 'http', 'url' => 'http://u.example.com'])));
check('http rejects credentials', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => 'S', 'type' => 'http', 'url' => 'https://a:b@u.example.com'])));
check('http rejects query', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => 'S', 'type' => 'http', 'url' => 'https://u.example.com/?x=1'])));

$lic = Custom_update_channel_factory::normalizeInput(['name' => 'L', 'type' => 'license', 'url' => 'https://u.example.com', 'purchase_code' => 'abcd-1234']);
check('license config', $lic['config'] === ['url' => 'https://u.example.com', 'purchase_code' => 'abcd-1234']);
check('license requires code', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => 'L', 'type' => 'license', 'url' => 'https://u.example.com'])));
check('license rejects bad code', throws(fn () => Custom_update_channel_factory::normalizeInput(['name' => 'L', 'type' => 'license', 'url' => 'https://u.example.com', 'purchase_code' => "a b\n"])));
$keep = Custom_update_channel_factory::normalizeInput(['name' => 'L', 'type' => 'license', 'url' => 'https://u.example.com', 'purchase_code' => ''], ['purchase_code' => 'old-code']);
check('blank code keeps existing', $keep['config']['purchase_code'] === 'old-code');
check('sourceLabel http', Custom_update_channel_factory::sourceLabel('license', ['url' => 'https://u.example.com']) === 'https://u.example.com');
check('createProvider http', Custom_update_channel_factory::createProvider(['type' => 'http', 'config' => ['url' => 'https://u.example.com']]) instanceof Custom_update_http_provider);
check('createProvider license', Custom_update_channel_factory::createProvider(['type' => 'license', 'config' => ['url' => 'https://u.example.com', 'purchase_code' => 'abc']]) instanceof Custom_update_http_provider);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
