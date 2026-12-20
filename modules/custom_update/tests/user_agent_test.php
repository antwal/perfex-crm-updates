<?php

/**
 * Isolated current-controller fixtures; no CRM, network or real extraction.
 * Usage: php tests/user_agent_test.php
 */

if ($argc === 1) {
    foreach (['github', 'http', 'license', 'github_previous', 'http_previous', 'license_previous',
        'file_fallback', 'invalid_metadata', 'prerelease_metadata', 'file_missing',
        'fallback', 'check_fresh', 'check_cached', 'check_error', 'apply_success',
        'apply_error', 'apply_no_package', 'apply_recovered', 'apply_locked', 'dashboard', 'dashboard_nonadmin'] as $case) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($case), $status);
        if ($status !== 0) {
            exit($status);
        }
    }
    exit(0);
}

$case = $argv[1];
$moduleRoot = dirname(__DIR__);
define('BASEPATH', __DIR__);

function expect_agent($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function _l($key)
{
    global $lang;
    return $lang[$key] ?? $key;
}

function e($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function html_escape($text) { return e($text); }
function is_admin() { return $GLOBALS['case'] !== 'dashboard_nonadmin'; }
function staff_cant($permission, $feature) { return false; }
function site_url() { return 'https://private-crm.example/'; }
function admin_url() { return '/synthetic-admin/'; }
function get_temp_dir() { return FCPATH; }
function uninstallable_modules() { return ['surveys']; }
function &get_instance() { return $GLOBALS['controller']; }
function register_activation_hook($module, $callback) {}
function register_language_files($module, $files) {}
function log_activity($message) { $GLOBALS['activity_log'][] = $message; }
$GLOBALS['activity_log'] = [];
function hooks()
{
    static $hooks;
    if (!$hooks) {
        $hooks = new class {
            public $actions = [];
            public function add_action($name, $callback) { $this->actions[$name] = $callback; }
            public function add_filter($name, $callback) {}
            public function do_action($name, $argument) {}
        };
    }
    return $hooks;
}

class AdminController
{
    public $input;
    public $output;
    public $load;
    public $app_modules;
    public $custom_update_channels_model;
    public $session;
    public $lang;
    public $current_db_version = 343;
}

class SyntheticUnzip
{
    public function throwExceptionOnInvalidFileName($enabled) {}
    public function extract($file, $root) {}
}
class_alias('SyntheticUnzip', 'app\\services\\zip\\Unzip');

require $moduleRoot . '/language/english/custom_update_lang.php';
require $moduleRoot . '/libraries/custom_update/Custom_update_provider_interface.php';
require_once $moduleRoot . '/libraries/custom_update/Custom_update_exception.php';

$realFactory = in_array($case, ['github', 'http', 'license', 'github_previous', 'http_previous', 'license_previous',
    'file_fallback', 'invalid_metadata', 'prerelease_metadata', 'file_missing', 'fallback'], true);
$unreadable = in_array($case, ['file_missing', 'fallback', 'check_fresh', 'check_cached', 'check_error', 'apply_success', 'apply_error', 'apply_no_package'], true);
$moduleVersion = substr($case, -9) === '_previous' ? '0.8.7' : '0.8.8';
$metadata = $unreadable || $case === 'invalid_metadata' ? 'unknown' : ($case === 'prerelease_metadata' ? '0.8.8-beta' : $moduleVersion);
if ($case === 'file_fallback') {
    $metadata = '';
}

if (!$realFactory) {
    require $moduleRoot . '/libraries/custom_update/Custom_update_integrity.php';
    require $moduleRoot . '/libraries/custom_update/Custom_update_package_installer.php';

    class Custom_update_channel_factory
    {
        public static function createProvider($channel, $userAgent, $siteUrl)
        {
            return new class {
                public function fetchContext()
                {
                    if (in_array($GLOBALS['case'], ['check_error', 'apply_error'], true)) {
                        throw new Exception('Synthetic network error');
                    }
                    return [];
                }
                public function download($url, $file)
                {
                    $zip = new ZipArchive();
                    expect_agent($zip->open($file, ZipArchive::CREATE) === true, 'Unable to create synthetic ZIP.');
                    $zip->addFromString('modules/custom_update/custom_update.php', "<?php\n/*\nVersion: 0.8.9\n*/\n");
                    $zip->close();
                }
            };
        }
    }

    class Custom_update_check_cache
    {
        public static function get($channel, $installedModules, $ttl)
        {
            return $GLOBALS['case'] === 'check_cached' ? ['update_available' => false] : null;
        }
        public static function prepare($result) { return $result; }
    }

    class Custom_update_resolver
    {
        public function __construct($provider) {}
        public static function isValidModuleName($name) { return is_string($name) && $name !== ''; }
        public static function parseVersion($version) { return is_string($version) && $version !== '' ? $version : null; }
        public static function normalizeInventory(array $modules) { ksort($modules); return $modules; }
        public static function renderReleaseNote($note) { return ''; }
        public static function findOffer(array $offers, $module, $from, $to) { return $offers[0] ?? null; }
        public function resolve($context, $installedModules)
        {
            $offers = $GLOBALS['case'] === 'apply_no_package' ? [] : [[
                'module' => 'custom_update', 'from_version' => $installedModules['custom_update']['version'], 'to_version' => '0.8.9',
                'name' => 'synthetic.zip', 'download_url' => 'https://updates.example/package.zip', 'release_url' => '',
                'requires' => [], 'active' => true, 'blocked' => false, 'reasons' => [], 'warnings' => [],
            ]];
            return ['offers' => $offers, 'skipped' => [], 'unattributed' => 0, 'update_available' => $offers !== []];
        }
    }
}

$GLOBALS['fixtureVersion'] = $metadata;
$fixture = sys_get_temp_dir() . '/custom-update-agent-' . bin2hex(random_bytes(8));
expect_agent(mkdir($fixture, 0700), 'Unable to create owned fixture.');
define('FCPATH', $fixture . '/');

try {
    foreach (['controllers', 'libraries/custom_update', 'modules/custom_update'] as $directory) {
        expect_agent(mkdir($fixture . '/' . $directory, 0700, true), 'Unable to create fixture directory.');
    }
    $source = $moduleRoot . '/controllers/Custom_update.php';
    $copy = $fixture . '/controllers/Custom_update.php';
    expect_agent(copy($source, $copy) && hash_file('sha256', $source) === hash_file('sha256', $copy), 'Controller fixture must be byte-identical to current source.');
    $bootstrap = $realFactory ? '<?php require ' . var_export($moduleRoot . '/libraries/custom_update/bootstrap.php', true) . ';' : '<?php';
    expect_agent(file_put_contents($fixture . '/libraries/custom_update/bootstrap.php', $bootstrap) !== false, 'Unable to write bootstrap fixture.');
    if ($case !== 'file_missing') {
        expect_agent(file_put_contents($fixture . '/custom_update.php', $unreadable ? 'Invalid fixture header' : "Version: 0.8.8\n") !== false, 'Unable to write version fixture.');
    }

    $dashboard = strpos($case, 'dashboard') === 0;
    if ($dashboard) {
        require $moduleRoot . '/custom_update.php';
    } else {
        define('CUSTOM_UPDATE_MODULE_NAME', 'custom_update');
        function custom_update_load_language_fallbacks() {}
    }
    require $copy;
    $controller = (new ReflectionClass('Custom_update'))->newInstanceWithoutConstructor();
    $controller->input = new class {
        public function post($name)
        {
            $values = ['channel_id' => 1, 'module' => 'custom_update', 'from_version' => $GLOBALS['fixtureVersion'], 'to_version' => '0.8.9'];
            return $values[$name] ?? 0;
        }
    };
    $controller->output = new class {
        public $body;
        public $status = 200;
        public function set_status_header($status) { $this->status = $status; return $this; }
        public function set_content_type($type) { return $this; }
        public function set_output($body) { $this->body = json_decode($body, true); return $this; }
    };
    $controller->app_modules = new class($metadata) {
        private $version;
        public function __construct($version) { $this->version = $version; }
        public function get($name = null) { return $name === null ? [] : ['headers' => ['version' => $this->version]]; }
    };
    $controller->custom_update_channels_model = new class {
        public $recorded = [];
        public function get($id)
        {
            $type = str_replace('_previous', '', $GLOBALS['case']);
            $type = in_array($type, ['github', 'license'], true) ? $type : 'http';
            return ['id' => 1, 'enabled' => 1, 'type' => $type, 'config' => [
                'url' => 'https://updates.example', 'owner' => 'owner', 'repo' => 'repo', 'purchase_code' => 'synthetic-code',
            ]];
        }
        public function reveal($channel) { return $channel; }
        public function get_all() { return [$this->get(1)]; }
        public function record_check($id, $status, $error = null, $result = null) { $this->recorded[] = [$status, $error, $result]; }
    };
    $controller->session = new class {
        public $data = ['alert-success' => 'Existing success', 'alert-warning' => 'Existing warning'];
        public function userdata($key) { return $this->data[$key] ?? null; }
        public function set_userdata($key, $value) { $this->data[$key] = $value; }
        public function unset_userdata($key) { unset($this->data[$key]); }
    };
    $controller->lang = (object) ['language' => $lang];
    $controller->load = new class {
        public function view($view, $data = [], $return = false)
        {
            if ($return) { return '<table>synthetic</table>'; }
            require $GLOBALS['moduleRoot'] . '/views/user_agent_warning.php';
        }
    };
    $key = 'custom_update_user_agent_warning';

    if ($realFactory) {
        $resolve = new ReflectionMethod($controller, 'resolveChannelProvider');
        $resolve->setAccessible(true);
        [, $provider] = $resolve->invoke($controller);
        $agent = new ReflectionProperty($provider, 'userAgent');
        $agent->setAccessible(true);
        expect_agent($agent->getValue($provider) === 'Custom-Update-Channel' . ($unreadable ? '' : '/' . $moduleVersion), 'Real factory/provider must receive the module User-Agent, never the CRM URL or core version.');
        $version = new ReflectionMethod($controller, 'getCurrentModuleVersion');
        $version->setAccessible(true);
        expect_agent($version->invoke($controller) === ($metadata !== '' ? $metadata : '0.8.8'), 'Other version consumers must retain their existing contract.');
        $json = new ReflectionMethod($controller, 'jsonSuccess');
        $json->setAccessible(true);
        $json->invoke($controller, []);
        expect_agent(isset($controller->output->body['user_agent_warning']) === $unreadable, 'Warn only when both sources fail, not when file fallback succeeds.');
    } elseif ($dashboard) {
        $controller->session->data[$key] = true;
        $lang['custom_update_msg_user_agent_version_unavailable_previous'] = '<b>Past operation & warning</b>';
        expect_agent((hooks()->actions['before_start_render_dashboard_content'] ?? null) === 'custom_update_render_user_agent_warning', 'Register the module-owned dashboard callback.');
        ob_start();
        custom_update_render_user_agent_warning();
        $html = ob_get_clean();
        if (is_admin()) {
            expect_agent(strpos($html, e($lang['custom_update_msg_user_agent_version_unavailable_previous'])) !== false && strpos($html, '<b>') === false, 'Render escaped past-operation warning separately.');
            expect_agent(!isset($controller->session->data[$key]), 'Consume the owned key after rendering.');
            ob_start();
            custom_update_render_user_agent_warning();
            expect_agent(ob_get_clean() === '', 'Do not show the warning twice.');
        } else {
            expect_agent($html === '' && isset($controller->session->data[$key]), 'Non-admin rendering must not consume the admin warning.');
        }
    } else {
        $heldLock = null;
        if ($case === 'apply_locked') {
            $heldLock = fopen(FCPATH . 'custom_update.lock', 'c');
            expect_agent($heldLock !== false && flock($heldLock, LOCK_EX | LOCK_NB), 'Unable to hold the synthetic update lock.');
        }
        if (strpos($case, 'apply_') === 0) {
            if ($case === 'apply_recovered') { $controller->session->data[$key] = true; }
            $controller->apply_remote_update();
            if ($heldLock !== null) {
                flock($heldLock, LOCK_UN);
                fclose($heldLock);
            }
        } else {
            $controller->check_update_info();
        }
        $body = $controller->output->body;
        expect_agent(isset($body['user_agent_warning']) === $unreadable, 'Current response must carry the warning independently of cache and outcome.');
        if ($unreadable) {
            expect_agent($body['user_agent_warning'] === _l('custom_update_msg_user_agent_version_unavailable'), 'Use the localized warning.');
        }
        $error = in_array($case, ['check_error', 'apply_error', 'apply_no_package', 'apply_locked'], true);
        expect_agent($body['success'] === !$error, 'The warning must not change success/error semantics.');
        if ($case === 'apply_locked') {
            expect_agent($controller->output->status === 409 && $body['message'] === $lang['custom_update_msg_update_in_progress'], 'A held lock must refuse a concurrent update.');
            expect_agent($GLOBALS['activity_log'] === [], 'A refused concurrent update is not logged.');
        }
        if ($case === 'apply_success' || $case === 'apply_recovered') {
            expect_agent(count($GLOBALS['activity_log']) === 1 && strpos($GLOBALS['activity_log'][0], 'custom_update: module custom_update updated from') === 0, 'A successful update must be logged.');
            expect_agent(glob(FCPATH . 'custom-update-*.zip') === [], 'The temporary ZIP must be removed after a successful update.');
        }
        if ($case === 'apply_error') {
            expect_agent(count($GLOBALS['activity_log']) === 1 && strpos($GLOBALS['activity_log'][0], 'failed: Synthetic network error') !== false, 'A failed update must be logged.');
        }
        if ($case === 'check_error' || $case === 'apply_error') {
            expect_agent($body['message'] === 'Synthetic network error', 'Preserve the actual error alongside the warning.');
        }
        if ($case === 'check_cached') { expect_agent($body['cached'] === true, 'Exercise the cached response path.'); }
        foreach ($controller->custom_update_channels_model->recorded as $record) {
            expect_agent(!isset($record[2]['user_agent_warning']), 'Do not persist the response-only warning in the cache.');
        }
        expect_agent(isset($controller->session->data[$key]) === ($case === 'apply_success'), 'Only successful apply with fallback queues a warning; recovery clears stale state.');
    }
    expect_agent(($controller->session->data['alert-success'] ?? '') === 'Existing success'
        && ($controller->session->data['alert-warning'] ?? '') === 'Existing warning', 'Preserve other session messages.');
    echo "PASS  User-Agent fixture: $case\n";
} finally {
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($fixture);
}
