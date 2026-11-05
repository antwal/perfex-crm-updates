<?php

/**
 * Unit tests for Custom_update_integrity and manifest integrity fields. Usage: php tests/integrity_test.php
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

function throwsMessage(callable $fn)
{
    try {
        $fn();
    } catch (Exception $e) {
        return $e->getMessage();
    }

    return null;
}

$file = tempnam(sys_get_temp_dir(), 'cu');
file_put_contents($file, 'package-bytes');
$sha = hash('sha256', 'package-bytes');

$pair = sodium_crypto_sign_keypair();
$pub  = base64_encode(sodium_crypto_sign_publickey($pair));
$sig  = base64_encode(sodium_crypto_sign_detached($sha, sodium_crypto_sign_secretkey($pair)));

check('no checksum, not required', Custom_update_integrity::verify($file, [], []) === 'none');
check('checksum ok', Custom_update_integrity::verify($file, ['sha256' => strtoupper($sha)], []) === 'checksum');
check('checksum mismatch', throwsMessage(fn () => Custom_update_integrity::verify($file, ['sha256' => str_repeat('a', 64)], [])) !== null);
check('malformed checksum', throwsMessage(fn () => Custom_update_integrity::verify($file, ['sha256' => 'xyz'], [])) !== null);
check('required but missing', throwsMessage(fn () => Custom_update_integrity::verify($file, [], ['require_checksum' => 1])) !== null);
check('signature ok', Custom_update_integrity::verify($file, ['sha256' => $sha, 'signature' => $sig], ['public_key' => $pub]) === 'signature');
check('signature missing', throwsMessage(fn () => Custom_update_integrity::verify($file, ['sha256' => $sha], ['public_key' => $pub])) !== null);
check('signature with checksum missing', throwsMessage(fn () => Custom_update_integrity::verify($file, ['signature' => $sig], ['public_key' => $pub])) !== null);

$other = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
check('wrong key rejected', throwsMessage(fn () => Custom_update_integrity::verify($file, ['sha256' => $sha, 'signature' => $sig], ['public_key' => $other])) !== null);

file_put_contents($file, 'tampered');
check('tampered file rejected', throwsMessage(fn () => Custom_update_integrity::verify($file, ['sha256' => $sha, 'signature' => $sig], ['public_key' => $pub])) !== null);
unlink($file);

check('options: key implies checksum', Custom_update_integrity::normalizeOptions(['public_key' => $pub]) === ['public_key' => $pub, 'require_checksum' => 1]);
check('options: checkbox', Custom_update_integrity::normalizeOptions(['require_checksum' => '1']) === ['require_checksum' => 1]);
check('options: empty', Custom_update_integrity::normalizeOptions([]) === []);
check('options: bad key', throwsMessage(fn () => Custom_update_integrity::normalizeOptions(['public_key' => 'abc'])) !== null);

$ch = Custom_update_channel_factory::normalizeInput(['name' => 'S', 'type' => 'http', 'url' => 'https://u.example.com', 'public_key' => $pub]);
check('factory stores integrity options', ($ch['config']['public_key'] ?? '') === $pub && $ch['config']['require_checksum'] === 1);

$manifest = ['latest_version' => 343, 'packages' => [['from_version' => 342, 'to_version' => 343, 'url' => 'https://u.example.com/c.zip', 'sha256' => $sha, 'signature' => $sig]],
    'module_latest_version' => '0.6.0', 'module_packages' => [['from_version' => '0.5.0', 'to_version' => '0.6.0', 'url' => 'https://u.example.com/m.zip', 'sha256' => $sha]]];
$provider = new Custom_update_http_provider('https://u.example.com', null, 'UA', fn ($u, $h) => ['body' => json_encode($manifest), 'status_code' => 200]);
$resolver = new Custom_update_resolver($provider);
$core     = $resolver->resolve($provider->fetchContext(), 342, '0.5.0');
check('resolver carries core sha256/signature', ($core['package']['sha256'] ?? '') === $sha && ($core['package']['signature'] ?? '') === $sig);
$module = $resolver->resolve($provider->fetchContext(), 343, '0.5.0');
check('resolver carries module sha256', ($module['package']['sha256'] ?? '') === $sha && !isset($module['package']['signature']));

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
