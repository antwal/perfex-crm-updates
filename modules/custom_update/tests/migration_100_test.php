<?php

/**
 * Migration 100 and Custom_update_schema::ensure() add the channel owner columns once.
 * Usage: php tests/migration_100_test.php
 */

define('BASEPATH', __DIR__);

function db_prefix()
{
    return 'tbl';
}

class FakeDb
{
    public $fields = ['id', 'name', 'type', 'config', 'enabled', 'priority', 'last_checked_at',
        'last_status', 'last_message', 'last_result', 'created_at'];
    public $queries = [];
    public $ignoreAlter = false;
    public $tableExists = true;
    public $char_set = 'utf8mb4';

    public function table_exists($table) { return $this->tableExists && $table === 'tblcustom_update_channels'; }
    public function field_exists($field, $table) { return in_array($field, $this->fields, true); }

    public function query($sql)
    {
        $this->queries[] = $sql;
        if ($this->ignoreAlter) {
            return true;
        }
        if (strpos($sql, 'CREATE TABLE') !== false) {
            $this->tableExists = true;
        }
        if (preg_match_all('/ADD `([a-z_]+)`/', $sql, $matches)) {
            $this->fields = array_merge($this->fields, $matches[1]);
        }

        return true;
    }
}

$GLOBALS['CI'] = (object) ['db' => new FakeDb()];

function &get_instance()
{
    return $GLOBALS['CI'];
}

function get_option($name)
{
    return '';
}

require dirname(__DIR__) . '/migrations/100_version_100.php';

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

$db = $GLOBALS['CI']->db;

(new Migration_Version_100())->up();
$alter = implode("\n", $db->queries);
check('0.9.0 table gains owner_module and owner_key', in_array('owner_module', $db->fields, true) && in_array('owner_key', $db->fields, true));
check('owner pair is unique', strpos($alter, 'ADD UNIQUE KEY `owner` (`owner_module`, `owner_key`)') !== false);

$count = count($db->queries);
Custom_update_schema::ensure($GLOBALS['CI']);
check('ensure() is a no-op once the columns exist', count($db->queries) === $count);

$GLOBALS['CI']->db = $db = new FakeDb();
$db->fields = array_diff($db->fields, ['owner_module']);
Custom_update_schema::ensure($GLOBALS['CI']);
check('ensure() alone adds the columns before "Upgrade database"', in_array('owner_module', $db->fields, true));

$GLOBALS['CI']->db = $db = new FakeDb();
$db->tableExists = false;
Custom_update_schema::ensure($GLOBALS['CI']);
$create = implode("\n", $db->queries);
check('fresh install creates the owner columns and key', strpos($create, '`owner_module` VARCHAR(100) NULL') !== false
    && strpos($create, 'UNIQUE KEY `owner` (`owner_module`, `owner_key`)') !== false);

$GLOBALS['CI']->db = $db = new FakeDb();
$db->fields = array_diff($db->fields, ['owner_module']);
$db->ignoreAlter = true;
$error = null;
try {
    (new Migration_Version_100())->up();
} catch (Exception $e) {
    $error = $e->getMessage();
}
check('a failed schema change throws before the version is recorded',
    $error === 'custom_update 1.0.0 migration failed to add the channel owner columns.');

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
