<?php

/**
 * Controller check/apply flow with the real resolver and synthetic CRM services; no network or real extraction.
 * Usage: php tests/apply_flow_test.php
 */

define('BASEPATH', __DIR__);
define('CUSTOM_UPDATE_MODULE_NAME', 'custom_update');

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

function _l($key)
{
    global $lang;

    $line = $lang[$key] ?? $key;

    return strpos($line, '"') !== false ? html_escape($line) : $line;
}

function html_escape($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function staff_cant($permission, $feature) { return false; }
function site_url() { return 'https://crm.example/'; }
function admin_url() { return '/admin/'; }
function get_temp_dir() { return FCPATH; }
function log_activity($message) { $GLOBALS['activity'][] = $message; }
function custom_update_load_language_fallbacks() {}

class AdminController
{
    public $input;
    public $output;
    public $load;
    public $app_modules;
    public $custom_update_channels_model;
    public $session;
    public $current_db_version;
}

class App_module_migration
{
    public function __construct($module) { $GLOBALS['migrated'][] = $module; }
    public function to_latest() { return $GLOBALS['migration_ok']; }
    public function error_string() { return 'Synthetic migration error'; }
}

class SyntheticUnzip
{
    public function throwExceptionOnInvalidFileName($enabled) {}
    public function extract($file, $root) { $GLOBALS['extracted'][] = $file; }
}
class_alias('SyntheticUnzip', 'app\\services\\zip\\Unzip');

require dirname(__DIR__) . '/language/english/custom_update_lang.php';
foreach (['provider_interface', 'exception', 'resolver', 'integrity', 'package_installer', 'check_cache'] as $library) {
    require_once dirname(__DIR__) . '/libraries/custom_update/Custom_update_' . $library . '.php';
}

class Custom_update_channel_factory
{
    public static function createProvider($channel, $userAgent, $siteUrl)
    {
        return new Synthetic_provider();
    }
}

class Synthetic_provider implements Custom_update_provider_interface
{
    public function fetchContext() { return ['manifest' => $GLOBALS['manifest']]; }
    public function fetchHistoryContexts(array $context) { return []; }
    public function findAssetUrlByName(array $context, $assetName) { return 'https://updates.example/' . $assetName; }
    public function resolveManifestDownloadUrl(array $context, $assetName, $downloadUrl) { return $this->findAssetUrlByName($context, $assetName); }
    public function validateDownloadUrl($url) {}
    public function download($url, $zipFile)
    {
        $GLOBALS['downloaded'][] = $url;
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::CREATE);
        $zip->addFromString('modules/sysinfo/sysinfo.php', "<?php\n/*\nVersion: 1.2.6\n" . $GLOBALS['zip_requires'] . "*/\n");
        $zip->close();
    }
}

$fixture = sys_get_temp_dir() . '/custom-update-apply-' . bin2hex(random_bytes(8));
mkdir($fixture . '/modules/sysinfo', 0700, true);
file_put_contents($fixture . '/modules/sysinfo/sysinfo.php', "<?php\n/*\nVersion: 1.2.5\n*/\n");
define('FCPATH', $fixture . '/');
define('APP_MODULES_PATH', $fixture . '/modules/');

// The controller is loaded from a byte-identical copy whose bootstrap is empty: libraries and factory are defined above.
mkdir($fixture . '/controllers', 0700);
mkdir($fixture . '/libraries/custom_update', 0700, true);
copy(dirname(__DIR__) . '/controllers/Custom_update.php', $fixture . '/controllers/Custom_update.php');
copy(dirname(__DIR__) . '/libraries/custom_update/Custom_update_module_migration.php', $fixture . '/libraries/custom_update/Custom_update_module_migration.php');
file_put_contents($fixture . '/libraries/custom_update/bootstrap.php', '<?php');
require_once $fixture . '/controllers/Custom_update.php';

function make_controller(array $post, array $modules, array $incomplete)
{
    $controller = (new ReflectionClass('Custom_update'))->newInstanceWithoutConstructor();
    $controller->input = new class($post) {
        private $post;
        public function __construct($post) { $this->post = $post; }
        public function post($name) { return $this->post[$name] ?? null; }
    };
    $controller->output = new class {
        public $body;
        public $status = 200;
        public function set_status_header($status) { $this->status = $status; return $this; }
        public function set_content_type($type) { return $this; }
        public function set_output($body) { $this->body = json_decode($body, true); return $this; }
    };
    $controller->app_modules = new class($modules, $incomplete) {
        private $modules;
        private $incomplete;
        public function __construct($modules, $incomplete) { $this->modules = $modules; $this->incomplete = $incomplete; }
        public function get($name = null) { return $name === null ? array_values($this->modules) : ($this->modules[$name] ?? null); }
        public function is_database_upgrade_required($name) { return in_array($name, $this->incomplete, true); }
    };
    $controller->custom_update_channels_model = new class {
        public $recorded = [];
        public function get($id) { return ['id' => 1, 'name' => 'Synthetic', 'enabled' => 1, 'type' => 'http', 'config' => []]; }
        public function reveal($channel) { return $channel; }
        public function get_all() { return []; }
        public function record_check($id, $status, $error = null, $result = null) { $this->recorded[] = [$status, $error, $result]; }
    };
    $controller->load = new class {
        public function view($view, $data = [], $return = false) { return ''; }
    };
    $controller->current_db_version = 343;
    $controller->session = new class {
        public function set_userdata($key, $value) {}
        public function unset_userdata($key) {}
    };

    return $controller;
}

function module_row($name, $version, $active = 1)
{
    return ['system_name' => $name, 'headers' => ['version' => $version], 'activated' => $active, 'installed_version' => $version];
}

$modules = [
    'custom_update' => module_row('custom_update', '0.9.0'),
    'sysinfo'       => module_row('sysinfo', '1.2.5', 0),
];
$sysinfo = ['module' => 'sysinfo', 'from_version' => '1.2.5', 'to_version' => '1.2.6', 'asset_name' => 'sysinfo-1.2.6.zip', 'additional_data' => 'Sysinfo note'];
$apply = ['channel_id' => 1, 'module' => 'sysinfo', 'from_version' => '1.2.5', 'to_version' => '1.2.6'];

function run_apply(array $post, array $manifest, array $modules, array $incomplete = [], $migrationOk = true, $zipRequires = '')
{
    $GLOBALS['manifest']     = $manifest;
    $GLOBALS['migration_ok'] = $migrationOk;
    $GLOBALS['zip_requires'] = $zipRequires;
    $GLOBALS['downloaded']   = [];
    $GLOBALS['extracted']    = [];
    $GLOBALS['migrated']     = [];
    $GLOBALS['activity']     = [];

    $controller = make_controller($post, $modules, $incomplete);
    $controller->apply_remote_update();

    return $controller->output;
}

$out = run_apply($apply, ['module_packages' => [$sysinfo]], $modules);
check('the confirmed offer of another module is installed', $out->body['success'] === true
    && $GLOBALS['downloaded'] === ['https://updates.example/sysinfo-1.2.6.zip'] && count($GLOBALS['extracted']) === 1);
check('the migrations of the updated module run', $GLOBALS['migrated'] === ['sysinfo']);
check('the activity log names the updated module', strpos($GLOBALS['activity'][0] ?? '', 'module sysinfo updated from 1.2.5 to 1.2.6') !== false);

$out = run_apply(['to_version' => '1.2.7'] + $apply, ['module_packages' => [$sysinfo]], $modules);
check('a version no longer offered is refused without downloading', $out->body['success'] === false
    && $out->body['message'] === _l('custom_update_msg_offer_changed') && $GLOBALS['downloaded'] === []);

$out = run_apply(['from_version' => '1.2.4'] + $apply, ['module_packages' => [$sysinfo]], $modules);
check('a different installed version is refused', $out->body['message'] === _l('custom_update_msg_offer_changed') && $GLOBALS['downloaded'] === []);

$out = run_apply(['module' => '../x'] + $apply, ['module_packages' => [$sysinfo]], $modules);
check('an invalid selection is refused', $out->body['message'] === _l('custom_update_msg_check_first') && $GLOBALS['downloaded'] === []);

$out = run_apply($apply, ['module_packages' => [$sysinfo, ['module' => 'custom_update', 'from_version' => '0.9.0', 'to_version' => '0.9.1', 'asset_name' => 'cu.zip']]], $modules);
check('another offer of the channel is never installed instead', $GLOBALS['downloaded'] === ['https://updates.example/sysinfo-1.2.6.zip']);

$out = run_apply($apply, ['module_packages' => [$sysinfo]], $modules, ['sysinfo']);
check('an incomplete update blocks the module (D4b)', $out->body['success'] === false
    && strpos($out->body['message'], 'incomplete update') !== false && $GLOBALS['downloaded'] === []);

$out = run_apply($apply, ['module_packages' => [['requires' => ['report_helper' => ['min_version' => '1.2.0']]] + $sysinfo]], $modules);
check('an unmet requirement is rechecked under the lock (D4a)', $out->body['success'] === false
    && strpos($out->body['message'], 'Requires module report_helper 1.2.0 or later (not installed).') !== false && $GLOBALS['downloaded'] === []);

$out = run_apply($apply, ['module_packages' => [$sysinfo]], $modules, [], true, "Requires at least: 9.9.9\n");
check('a Perfex minimum not met stops before extraction (D4c)', $out->body['success'] === false
    && $out->body['message'] === 'sysinfo requires Perfex CRM 9.9.9 or later; detected version: 3.4.3.' && $GLOBALS['extracted'] === []);

$out = run_apply($apply, ['module_packages' => [$sysinfo]], $modules, [], false);
check('a failed migration is an error, not a success (D4b)', $out->body['success'] === false
    && strpos($out->body['message'], 'database migration failed: Synthetic migration error') !== false && count($GLOBALS['extracted']) === 1);
check('migration error text is not double-escaped for display',
    strpos($out->body['message'], '&quot;') === false && strpos($out->body['message'], '&gt;') === false
    && strpos($out->body['message'], '"Upgrade database" in Setup > Modules') !== false);
check('a failed migration is logged as a failed update', strpos($GLOBALS['activity'][0] ?? '', 'failed') !== false);

// Check results sent to the browser and cached on the channel.
$GLOBALS['manifest'] = ['module_packages' => [
    $sysinfo + ['sha256' => str_repeat('b', 64), 'signature' => 'c2ln'],
    ['module' => 'custom_update', 'from_version' => '0.9.0', 'to_version' => '0.9.1', 'asset_name' => '../bad.zip'],
]];
$controller = make_controller(['channel_id' => 1, 'force' => 1], $modules, []);
$controller->check_update_info();
$body = $controller->output->body;
check('check lists every installed module with its state', $body['installed_modules']['sysinfo'] === ['version' => '1.2.5', 'active' => false, 'incomplete' => false]);
check('offers sent to the browser carry no download URL, checksum or signature', count($body['offers']) === 1
    && !isset($body['offers'][0]['download_url']) && !isset($body['offers'][0]['sha256']) && !isset($body['offers'][0]['signature']) && $body['offers'][0]['note_html'] === 'Sysinfo note');
check('discarded entries carry a translated reason', $body['skipped'][0]['reason'] === 'asset_name_invalid' && $body['skipped'][0]['text'] === _l('custom_update_skip_reason_asset_name_invalid'));
check('the channel status counts installable offers', $controller->custom_update_channels_model->recorded[0][0] === 'update_available');

$controller = make_controller(['channel_id' => 1, 'force' => 1], $modules, ['sysinfo']);
$controller->check_update_info();
check('a channel whose offers are all blocked has no installable package', $controller->custom_update_channels_model->recorded[0][0] === 'no_package'
    && $controller->output->body['offers'][0]['reasons'][0]['text'] === sprintf(_l('custom_update_offer_reason_incomplete'), 'sysinfo'));

$entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($entries as $entry) {
    $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
}
rmdir($fixture);

echo $failures === 0 ? PHP_EOL . 'All apply flow checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
