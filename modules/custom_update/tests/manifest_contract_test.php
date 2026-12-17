<?php

/**
 * Canonical module manifest contract (D2c, B17, D4a). Usage: php tests/manifest_contract_test.php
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

function http_resolve(array $manifest, array $installed)
{
    $provider = new Custom_update_http_provider('https://u.test', null, 'test', fn ($url, $headers) => ['body' => json_encode($manifest), 'status_code' => 200]);

    return (new Custom_update_resolver($provider))->resolve($provider->fetchContext(), $installed);
}

function http_error(array $manifest)
{
    try {
        http_resolve($manifest, ['custom_update' => '0.8.9']);
    } catch (Exception $e) {
        return $e->getMessage();
    }

    return null;
}

function skipped_reasons(array $result)
{
    return array_map(fn ($item) => $item['module'] . ':' . $item['reason'], $result['skipped']);
}

$sha = str_repeat('a', 64);
$cu  = [
    'module'          => 'custom_update',
    'from_version'    => '0.8.9',
    'to_version'      => '0.9.0',
    'asset_name'      => 'custom_update-0.9.0.zip',
    'sha256'          => $sha,
    'additional_data' => "### Changed\n- Module note",
];
$sys = ['module' => 'sysinfo', 'from_version' => '1.2.5', 'to_version' => '1.2.6', 'asset_name' => 'sysinfo-1.2.6.zip'];
$installed = ['custom_update' => '0.8.9', 'sysinfo' => '1.2.5'];

// Canonical offers and per-entry notes.
$r = http_resolve(['module_latest_version' => '0.9.0', 'module_packages' => [$cu, $sys]], $installed);
check('builder-generated canonical manifest is offered', count($r['offers']) === 2 && $r['update_available'] === true);
check('asset_name resolves against the channel URL', $r['offers'][0]['download_url'] === 'https://u.test/custom_update-0.9.0.zip');
check('integrity fields are kept per entry', $r['offers'][0]['sha256'] === $sha && !isset($r['offers'][1]['sha256']));
check('notes belong only to their entry', strpos($r['offers'][0]['additional_data'], 'Module note') !== false && !isset($r['offers'][1]['additional_data']));
check('offer identity uses installed and target versions', Custom_update_resolver::findOffer($r['offers'], 'sysinfo', '1.2.5', '1.2.6') !== null
    && Custom_update_resolver::findOffer($r['offers'], 'sysinfo', '1.2.5', '1.3.0') === null);

$noNote = $cu;
unset($noNote['additional_data']);
$r = http_resolve(['module_additional_data' => 'Top-level note', 'module_packages' => [$noNote]], $installed);
check('top-level module_additional_data is never used', !isset($r['offers'][0]['additional_data']));

// Retired legacy forms.
$implicit = $cu;
unset($implicit['module']);
$r = http_resolve(['module_packages' => [$implicit]], $installed);
check('an entry without module is not attributed to custom_update', $r['offers'] === [] && $r['unattributed'] === 1);

$numeric = ['from_version' => 89, 'to_version' => 90] + $cu;
$r = http_resolve(['module_packages' => [$numeric]], $installed);
check('numeric manifest versions are rejected', $r['offers'] === [] && skipped_reasons($r) === ['custom_update:version_format']);

check('singular module_package alone is a channel error', http_error(['module_package' => $cu]) !== null);
check('a JSON object without module_packages is a channel error', http_error([]) !== null);
check('legacy core keys next to module_packages are ignored silently', ($r = http_resolve(['core_latest_version' => '3.4.3', 'packages' => [], 'module_packages' => [$cu]], $installed)) && count($r['offers']) === 1 && $r['skipped'] === []);

// Applicability.
check('a different from_version is not applicable and not reported', ($r = http_resolve(['module_packages' => [$cu]], ['custom_update' => '0.8.8'])) && $r['offers'] === [] && $r['skipped'] === []);
check('a target that is not newer is not offered', ($r = http_resolve(['module_packages' => [$cu]], ['custom_update' => '0.9.0'])) && $r['offers'] === [] && $r['update_available'] === false);
$anyFrom = $cu;
unset($anyFrom['from_version']);
check('an entry without from_version applies to any older version', ($r = http_resolve(['module_packages' => [$anyFrom]], ['custom_update' => '0.8.7'])) && ($r['offers'][0]['from_version'] ?? '') === '0.8.7');
check('multi-digit components are not supported', ($r = http_resolve(['module_packages' => [['to_version' => '1.2.10'] + $sys]], $installed)) && skipped_reasons($r) === ['sysinfo:version_format']);
check('an invalid from_version is reported', ($r = http_resolve(['module_packages' => [['from_version' => 'invalid'] + $sys]], $installed)) && skipped_reasons($r) === ['sysinfo:version_format']);
check('entries of modules that are not installed are ignored silently', ($r = http_resolve(['module_packages' => [['module' => 'crm_extra', 'to_version' => 'bad']]], $installed)) && $r['skipped'] === [] && $r['unattributed'] === 0);

// B17: each invalid entry discards only its own package, with a reason code.
$cases = [
    'download_source'     => array_diff_key($sys, ['asset_name' => true]),
    'download_url_policy' => ['url' => 'https://evil.example/sysinfo.zip'] + array_diff_key($sys, ['asset_name' => true]),
    'asset_name_invalid'  => ['asset_name' => '../secret.zip'] + $sys,
    'checksum_format'     => ['sha256' => 'abc'] + $sys,
    'field_type'          => ['additional_data' => ['x']] + $sys,
    'requires_invalid'    => ['requires' => ['custom_update' => ['max_version_exclusive' => '1.0.0']]] + $sys,
];
foreach ($cases as $reason => $entry) {
    $r = http_resolve(['module_packages' => [$entry, $cu]], $installed);
    check('B17 ' . $reason . ' discards only that entry', skipped_reasons($r) === ['sysinfo:' . $reason]
        && count($r['offers']) === 1 && $r['offers'][0]['module'] === 'custom_update');
}
$r = http_resolve(['module_packages' => [['url' => 'https://evil.example/x.zip?token=secret'] + array_diff_key($sys, ['asset_name' => true])]], $installed);
check('diagnostics never include the download URL', strpos(json_encode($r['skipped']), 'evil.example') === false);

// D4a requirements.
$requires = function (array $requires) use ($sys) {
    return ['requires' => $requires] + $sys;
};
foreach ([
    'missing minimum'      => ['report_helper' => ['max_version_exclusive' => '2.0.0']],
    'invalid minimum'      => ['report_helper' => ['min_version' => '1.2']],
    'upper not above min'  => ['report_helper' => ['min_version' => '1.2.0', 'max_version_exclusive' => '1.2.0']],
    'invalid module name'  => ['../x' => ['min_version' => '1.0.0']],
    'self reference'       => ['sysinfo' => ['min_version' => '1.0.0']],
    'range not an object'  => ['report_helper' => '>=1.0.0'],
] as $label => $value) {
    $r = http_resolve(['module_packages' => [$requires($value)]], $installed);
    check('requires_invalid: ' . $label, skipped_reasons($r) === ['sysinfo:requires_invalid']);
}
check('requires as a list is a field type error', ($r = http_resolve(['module_packages' => [$requires([['min_version' => '1.0.0']])]], $installed)) && skipped_reasons($r) === ['sysinfo:field_type']);
check('empty requires means no requirement', ($r = http_resolve(['module_packages' => [$requires([])]], $installed)) && $r['offers'][0]['blocked'] === false);

$inventory = [
    'custom_update'  => '0.9.0',
    'sysinfo'        => '1.2.5',
    'surveys'        => '2.0.0',
    'invoicing_plus' => '1.0.0',
    'report_helper'  => ['version' => '1.1.0', 'active' => false],
    'widget_a'       => '1.0.0',
    'widget_b'       => '1.0.0',
    'broken'         => ['version' => '1.0.0', 'incomplete' => true],
    'on_broken'      => '1.0.0',
];
$offers = [
    $requires(['report_helper' => ['min_version' => '1.0.0', 'max_version_exclusive' => '2.0.0'], 'custom_update' => ['min_version' => '0.9.0']]),
    ['module' => 'surveys', 'from_version' => '2.0.0', 'to_version' => '2.0.1', 'asset_name' => 's.zip', 'requires' => ['report_helper' => ['min_version' => '1.2.0']]],
    ['module' => 'invoicing_plus', 'from_version' => '1.0.0', 'to_version' => '1.0.1', 'asset_name' => 'i.zip', 'requires' => ['crm_core' => ['min_version' => '1.0.0']]],
    ['module' => 'report_helper', 'from_version' => '1.1.0', 'to_version' => '1.2.0', 'asset_name' => 'r.zip', 'requires' => ['custom_update' => ['min_version' => '0.8.0', 'max_version_exclusive' => '0.9.0']]],
    ['module' => 'widget_a', 'from_version' => '1.0.0', 'to_version' => '1.1.0', 'asset_name' => 'a.zip', 'requires' => ['widget_b' => ['min_version' => '1.1.0']]],
    ['module' => 'widget_b', 'from_version' => '1.0.0', 'to_version' => '1.1.0', 'asset_name' => 'b.zip', 'requires' => ['widget_a' => ['min_version' => '1.1.0']]],
    ['module' => 'broken', 'from_version' => '1.0.0', 'to_version' => '1.0.1', 'asset_name' => 'x.zip'],
    ['module' => 'on_broken', 'from_version' => '1.0.0', 'to_version' => '1.0.1', 'asset_name' => 'o.zip', 'requires' => ['broken' => ['min_version' => '1.0.0']]],
];
$r = http_resolve(['module_packages' => $offers], $inventory);
$byModule = array_column($r['offers'], null, 'module');
$codes = fn ($module) => array_column($byModule[$module]['reasons'], 'code');
check('satisfied range with disabled dependency: available with a warning', $byModule['sysinfo']['blocked'] === false
    && array_column($byModule['sysinfo']['warnings'], 'module') === ['report_helper']);
check('minimum not met: blocked with installed version', $codes('surveys') === ['requires_version'] && $byModule['surveys']['reasons'][0]['installed'] === '1.1.0');
check('dependency not installed: blocked', $codes('invoicing_plus') === ['requires_missing']);
check('upper bound is exclusive: blocked', $codes('report_helper') === ['requires_version'] && $byModule['report_helper']['reasons'][0]['max_version_exclusive'] === '0.9.0');
check('mutual dependencies: both blocked', $byModule['widget_a']['blocked'] && $byModule['widget_b']['blocked']);
check('incomplete update blocks its own module (D4b)', $codes('broken') === ['incomplete']);
check('incomplete dependency blocks dependants (D4b)', $codes('on_broken') === ['requires_incomplete']);
check('disabled module state is reported on its offer', $byModule['report_helper']['active'] === false && $byModule['sysinfo']['active'] === true);
check('blocked offers do not count as available', ($r = http_resolve(['module_packages' => [$offers[2]]], $inventory)) && $r['update_available'] === false && count($r['offers']) === 1);

// Unusable manifests.
foreach (['missing' => ['module_latest_version' => '0.9.0'], 'empty' => ['module_packages' => []], 'object' => ['module_packages' => ['x' => $cu]], 'scalar' => ['module_packages' => 'x']] as $label => $manifest) {
    check('module_packages ' . $label . ' is a channel error', http_error($manifest) !== null);
}

echo $failures === 0 ? PHP_EOL . 'Manifest contract checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
