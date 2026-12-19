<?php

/**
 * install_example with a simulated custom_update API.
 * Usage: php tests/install_example_test.php
 */

define('BASEPATH', __DIR__);

$GLOBALS['options']  = [];
$GLOBALS['alerts']   = [];
$GLOBALS['hooks']    = [];
$GLOBALS['active']   = [];
$GLOBALS['request']  = ['class' => 'dashboard', 'group' => null, 'admin' => true];
$GLOBALS['channels'] = [];
$GLOBALS['logs']     = [];
$GLOBALS['register_calls'] = 0;
$GLOBALS['language'] = 'italian';
$GLOBALS['translations'] = [];

class FakeHooks
{
    public function add_action($tag, $callback)
    {
        $GLOBALS['hooks'][$tag][] = $callback;
    }
}

class FakeModules
{
    public function is_active($name)
    {
        return in_array($name, $GLOBALS['active'], true);
    }
}

class FakeRouter
{
    public function fetch_class()
    {
        return $GLOBALS['request']['class'];
    }
}

class FakeInput
{
    public function get($key)
    {
        return $key === 'group' ? $GLOBALS['request']['group'] : null;
    }
}

class FakeCI
{
    public $app_modules;
    public $router;
    public $input;
    public $lang;

    public function __construct()
    {
        $this->app_modules = new FakeModules();
        $this->router      = new FakeRouter();
        $this->input       = new FakeInput();
        $this->lang        = new FakeLang();
    }
}

class FakeLang
{
    public function load($file, $language)
    {
        $path = dirname(__DIR__) . '/language/' . $language . '/install_example_lang.php';
        $lang = [];
        include $path;
        $GLOBALS['translations'] = array_merge($GLOBALS['translations'], $lang);
    }
}

function &get_instance()
{
    static $ci;
    $ci = $ci ?: new FakeCI();

    return $ci;
}

function hooks()
{
    static $hooks;

    return $hooks = $hooks ?: new FakeHooks();
}

function register_activation_hook($module, $callback)
{
    $GLOBALS['activation_hook'] = $callback;
}

function register_language_files($module, $files)
{
}

function _l($key, $label = '')
{
    $translation = $GLOBALS['translations'][$key] ?? $key;

    return $label !== '' ? sprintf($translation, $label) : $translation;
}

function set_alert($type, $message)
{
    $GLOBALS['alerts'][] = [$type, $message];
}

function log_message($level, $message)
{
    $GLOBALS['logs'][] = [$level, $message];
}

function is_admin()
{
    return $GLOBALS['request']['admin'];
}

function add_option($name, $value)
{
    if (!array_key_exists($name, $GLOBALS['options'])) {
        $GLOBALS['options'][$name] = $value;
    }
}

function update_option($name, $value)
{
    $GLOBALS['options'][$name] = $value;
}

function get_option($name)
{
    return $GLOBALS['options'][$name] ?? '';
}

function delete_option($name)
{
    unset($GLOBALS['options'][$name]);
}

$failures = 0;
function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

function fire($tag, $argument = null)
{
    foreach ($GLOBALS['hooks'][$tag] ?? [] as $callback) {
        $callback($argument);
    }
}

// On an inactive module's activation request, Perfex has already fired this language hook.
fire('after_load_admin_language', $GLOBALS['language']);

function activate_install_example()
{
    $GLOBALS['alerts'] = [];
    $GLOBALS['activation_hook']();
}

$moduleDir = dirname(__DIR__);
require $moduleDir . '/install_example.php';

check('hooks are registered', isset($GLOBALS['hooks']['module_activated'], $GLOBALS['hooks']['admin_init']));

// custom_update not installed: warning only, no fatal error.
activate_install_example();
check('missing custom_update: warning is translated during activation', $GLOBALS['alerts'] === [[
    'warning',
    'Install Example: per aggiungere il canale di aggiornamento serve Custom Update Channel 1.0.0 o successivo, installato e attivo.',
]]);
check('missing custom_update: option kept at 0', get_option('install_example_channel_registered') === 0);

$GLOBALS['request'] = ['class' => 'settings', 'group' => 'update', 'admin' => true];
$GLOBALS['alerts']  = [];
fire('admin_init');
check('retry without custom_update stays silent', $GLOBALS['alerts'] === []);

// Simulated custom_update 1.0.0 API, declared only now.
function custom_update_api_version()
{
    return $GLOBALS['api_version'];
}

function custom_update_register_channel($module, $key, $definition)
{
    $GLOBALS['register_calls']++;
    if (!empty($GLOBALS['api_error'])) {
        return ['success' => false, 'error' => $GLOBALS['api_error']];
    }
    $GLOBALS['last_definition'] = $definition;
    $exists = isset($GLOBALS['channels'][$module . '/' . $key]);
    if (!$exists) {
        $GLOBALS['channels'][$module . '/' . $key] = $definition;
    }

    return ['success' => true, 'id' => 1, 'created' => !$exists];
}

function custom_update_unregister_channels($module)
{
    if (!empty($GLOBALS['unregister_error'])) {
        return ['success' => false, 'error' => $GLOBALS['unregister_error']];
    }

    $deleted = 0;
    foreach (array_keys($GLOBALS['channels']) as $id) {
        if (strpos($id, $module . '/') === 0) {
            unset($GLOBALS['channels'][$id]);
            $deleted++;
        }
    }

    return ['success' => true, 'deleted' => $deleted];
}

$GLOBALS['api_version'] = 1;

// custom_update installed but inactive (its file loaded only while Perfex activates it).
$GLOBALS['request'] = ['class' => 'modules', 'group' => null, 'admin' => true];
activate_install_example();
check('inactive custom_update: translated warning, no channel', $GLOBALS['alerts'] === [[
    'warning',
    'Install Example: per aggiungere il canale di aggiornamento serve Custom Update Channel 1.0.0 o successivo, installato e attivo.',
]] && $GLOBALS['channels'] === []);

// R1: custom_update activated later; is_active() is still false in that request.
fire('module_activated', ['system_name' => 'other_module']);
check('other module activation ignored', $GLOBALS['register_calls'] === 0);
fire('module_activated', ['system_name' => 'custom_update']);
check('custom_update activation adds the channel', isset($GLOBALS['channels']['install_example/github']) && get_option('install_example_channel_registered') === 1);
$definition = $GLOBALS['last_definition'];
check('default GitHub channel definition', $definition['type'] === 'github' && $definition['owner'] === 'example'
    && $definition['repo'] === 'mymodule' && $definition['name'] === 'My Module updates' && $definition['enabled'] === 1);

// R3: the administrator deletes the channel; later custom_update activations and page visits do not recreate it.
$GLOBALS['active']   = ['custom_update'];
$GLOBALS['channels'] = [];
$calls = $GLOBALS['register_calls'];
fire('module_activated', ['system_name' => 'custom_update']);
$GLOBALS['request'] = ['class' => 'settings', 'group' => 'update', 'admin' => true];
fire('admin_init');
check('deleted channel not recreated automatically', $GLOBALS['channels'] === [] && $GLOBALS['register_calls'] === $calls);

// Only a new activation of install_example restores it.
activate_install_example();
check('reactivating install_example restores the channel', isset($GLOBALS['channels']['install_example/github']) && $GLOBALS['alerts'] === []);
$GLOBALS['channels']['install_example/github']['name'] = 'Edited by admin';
activate_install_example();
check('existing channel kept as edited', $GLOBALS['channels']['install_example/github']['name'] === 'Edited by admin');

// Upgrade of custom_update without reactivation: retry only on Setup > Settings > Update.
$GLOBALS['options']  = ['install_example_channel_registered' => 0];
$GLOBALS['channels'] = [];
$GLOBALS['request']  = ['class' => 'dashboard', 'group' => null, 'admin' => true];
fire('admin_init');
check('no retry outside the update settings page', $GLOBALS['channels'] === []);
$GLOBALS['request'] = ['class' => 'settings', 'group' => 'update', 'admin' => false];
fire('admin_init');
check('no retry for non-admin staff', $GLOBALS['channels'] === []);
$GLOBALS['request'] = ['class' => 'settings', 'group' => 'update', 'admin' => true];
fire('admin_init');
check('retry on the update settings page adds the channel', isset($GLOBALS['channels']['install_example/github']) && get_option('install_example_channel_registered') === 1);

// Older API version: treated as missing.
$GLOBALS['options']     = [];
$GLOBALS['channels']    = [];
$GLOBALS['api_version'] = 0;
activate_install_example();
check('older API version: translated warning, no channel', $GLOBALS['alerts'] === [[
    'warning',
    'Install Example: per aggiungere il canale di aggiornamento serve Custom Update Channel 1.0.0 o successivo, installato e attivo.',
]] && $GLOBALS['channels'] === []);
$GLOBALS['api_version'] = 1;

// API error: reported, option not set.
$GLOBALS['api_error'] = 'Maximum number of update channels reached (25).';
activate_install_example();
check('API error shown as translated warning', $GLOBALS['alerts'] === [[
    'warning',
    'Install Example: impossibile aggiungere il canale di aggiornamento: Maximum number of update channels reached (25).',
]]);
check('API error leaves retries enabled', get_option('install_example_channel_registered') === 0);
unset($GLOBALS['api_error']);

// R2: uninstall removes channels and the option.
activate_install_example();
require $moduleDir . '/uninstall.php';
check('uninstall removes channels and option', $GLOBALS['channels'] === [] && !array_key_exists('install_example_channel_registered', $GLOBALS['options']));

$GLOBALS['channels']['install_example/github'] = $definition;
update_option('install_example_channel_registered', 1);
$GLOBALS['logs'] = [];
$GLOBALS['unregister_error'] = 'Database is unavailable.';
require $moduleDir . '/uninstall.php';
check('uninstall logs channel cleanup failures', $GLOBALS['logs'] === [['error', 'install_example: failed to remove update channels: Database is unavailable.']]
    && isset($GLOBALS['channels']['install_example/github'])
    && !array_key_exists('install_example_channel_registered', $GLOBALS['options']));
unset($GLOBALS['unregister_error']);

$migrationPath = $moduleDir . '/migrations/011_version_011.php';
$migration = is_file($migrationPath) ? file_get_contents($migrationPath) : '';
preg_match('/^Version:\s*(\S+)/m', file_get_contents($moduleDir . '/install_example.php'), $version);
check('version 0.1.1 has migration 011', ($version[1] ?? '') === '0.1.1' && strpos($migration, 'class Migration_Version_011') !== false);

$english = $italian = null;
$lang = [];
require $moduleDir . '/language/english/install_example_lang.php';
$english = $lang;
$lang = [];
require $moduleDir . '/language/italian/install_example_lang.php';
$italian = $lang;
check('English and Italian keys match', array_keys($english) === array_keys($italian) && count($english) === 2);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
