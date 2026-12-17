<?php

/**
 * Unit tests for Custom_update_check_cache. Usage: php tests/check_cache_test.php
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

$now       = strtotime('2026-11-05 10:00:00');
$installed = Custom_update_resolver::normalizeInventory(['custom_update' => '0.9.0', 'sysinfo' => ['version' => '1.2.5', 'active' => false]]);
$payload   = ['installed_modules' => $installed, 'update_available' => true, 'offers' => []];
$channel   = ['last_result' => json_encode($payload), 'last_checked_at' => '2026-11-05 09:55:00', 'last_status' => 'update_available'];

check('fresh cache hit', Custom_update_check_cache::get($channel, $installed, 900, $now) === $payload);
check('expired cache miss', Custom_update_check_cache::get($channel, $installed, 120, $now) === null);
check('map order does not invalidate the cache', Custom_update_check_cache::get($channel, array_reverse($installed, true), 900, $now) === $payload);
check('module version changed', Custom_update_check_cache::get($channel, ['custom_update' => '0.9.1'] + $installed, 900, $now) === null);
check('module list changed', Custom_update_check_cache::get($channel, $installed + ['surveys' => '2.0.0'], 900, $now) === null);
check('module removed', Custom_update_check_cache::get($channel, ['custom_update' => $installed['custom_update']], 900, $now) === null);
check('activation state changed', Custom_update_check_cache::get($channel, ['sysinfo' => ['version' => '1.2.5', 'active' => true]] + $installed, 900, $now) === null);
check('incomplete state changed', Custom_update_check_cache::get($channel, ['sysinfo' => ['version' => '1.2.5', 'active' => false, 'incomplete' => true]] + $installed, 900, $now) === null);
check('0.8.9 payload without offers misses', Custom_update_check_cache::get(
    ['last_result' => json_encode(['installed_modules' => ['custom_update' => '0.9.0'], 'update_available' => false])] + $channel,
    ['custom_update' => '0.9.0'],
    900,
    $now
) === null);
check('0.8.8 payload without installed_modules misses', Custom_update_check_cache::get(
    ['last_result' => json_encode(['current_version' => 342, 'current_module_version' => '0.8.9'])] + $channel,
    $installed,
    900,
    $now
) === null);
check('error status never cached', Custom_update_check_cache::get(['last_status' => 'error'] + $channel, $installed, 900, $now) === null);
check('empty result miss', Custom_update_check_cache::get(['last_result' => null] + $channel, $installed, 900, $now) === null);
check('invalid json miss', Custom_update_check_cache::get(['last_result' => '{bad'] + $channel, $installed, 900, $now) === null);
check('future timestamp miss', Custom_update_check_cache::get(['last_checked_at' => '2026-11-05 12:00:00'] + $channel, $installed, 900, $now) === null);
check('prepare keeps small payload', Custom_update_check_cache::prepare($payload) === $payload);
check('prepare drops oversized payload', Custom_update_check_cache::prepare(['additional_data' => str_repeat('x', 70000)]) === null);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
