<?php

/**
 * Localized exceptions: English for logs and the channel API, the Perfex language for the administrator.
 * Usage: php tests/exception_localization_test.php
 */

define('BASEPATH', __DIR__);

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

$lang = [];

function _l($key)
{
    global $lang;

    $line = $lang[$key] ?? $key;

    return strpos($line, '"') !== false ? htmlspecialchars($line, ENT_QUOTES, 'UTF-8') : $line;
}

require dirname(__DIR__) . '/libraries/custom_update/Custom_update_provider_interface.php';
require dirname(__DIR__) . '/libraries/custom_update/Custom_update_exception.php';
require dirname(__DIR__) . '/libraries/custom_update/Custom_update_resolver.php';

$lang = [
    'custom_update_err_server_http'            => 'Il server ha restituito HTTP %s.',
    'custom_update_err_download_failed'        => 'Impossibile scaricare il pacchetto: %s',
    'custom_update_err_manifest_packages_invalid' => 'Manifest non valido: "module_packages" mancante.',
    'custom_update_err_server_request_failed'  => 'Richiesta fallita: %3$s',
];

$inner = new Custom_update_exception('custom_update_err_server_http', 'The server returned HTTP %s.', [503]);
$outer = new Custom_update_exception('custom_update_err_download_failed', 'Unable to download package: %s', [$inner]);

check('getMessage() stays English for logs and the channel API', $outer->getMessage() === 'Unable to download package: The server returned HTTP 503.');
check('nested messages are localized in the administrator language', $outer->localized() === 'Impossibile scaricare il pacchetto: Il server ha restituito HTTP 503.');
check('other exceptions keep their message', Custom_update_exception::localize(new Exception('raw')) === 'raw');

$raw = new Custom_update_exception('custom_update_err_download_failed', 'Unable to download package: %s', [new Exception('cURL error 28')]);
check('raw technical errors are embedded unchanged', $raw->localized() === 'Impossibile scaricare il pacchetto: cURL error 28');

try {
    (new Custom_update_resolver(new class () implements Custom_update_provider_interface {
        public function fetchContext() { return []; }
        public function findAssetUrlByName(array $context, $assetName) { return null; }
        public function resolveManifestDownloadUrl(array $context, $assetName, $downloadUrl) { return null; }
        public function validateDownloadUrl($url) {}
        public function fetchHistoryContexts(array $context) { return []; }
        public function download($url, $zipFile) {}
    }))->resolve(['manifest' => ['module_packages' => []]], []);
    check('an unusable manifest is rejected', false);
} catch (Custom_update_exception $e) {
    check('escaped translations are shown as plain text', $e->localized() === 'Manifest non valido: "module_packages" mancante.');
    check('manifestError() keeps the English reason', Custom_update_resolver::manifestError([]) === $e->getMessage());
}

$broken = new Custom_update_exception('custom_update_err_server_request_failed', 'Server request failed: %1$s (code %2$s).', ['timeout', 28]);
check('a translation with wrong placeholders falls back to English', $broken->localized() === 'Server request failed: timeout (code 28).');

$untranslated = new Custom_update_exception('custom_update_err_channel_disabled', 'Update channel is disabled.');
check('missing translations fall back to English', $untranslated->localized() === 'Update channel is disabled.');

$english = (static function () {
    $lang = [];
    include dirname(__DIR__) . '/language/english/custom_update_lang.php';

    return $lang;
})();

$sources = array_merge(
    glob(dirname(__DIR__) . '/libraries/custom_update/*.php'),
    glob(dirname(__DIR__) . '/controllers/*.php'),
    glob(dirname(__DIR__) . '/models/*.php')
);
$found      = 0;
$mismatches = [];

foreach ($sources as $file) {
    preg_match_all("/new Custom_update_exception\(\s*'([a-z0-9_]+)',\s*('(?:[^'\\\\]|\\\\.)*')/", file_get_contents($file), $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $found++;
        $text = stripcslashes(substr($match[2], 1, -1));

        if (($english[$match[1]] ?? null) !== $text) {
            $mismatches[] = basename($file) . ': ' . $match[1];
        }
    }
}

check('every localized exception has the same English text in the language file (' . $found . ' found)', $found > 0 && $mismatches === []);
foreach ($mismatches as $mismatch) {
    echo '      ' . $mismatch . PHP_EOL;
}

exit($failures > 0 ? 1 : 0);
