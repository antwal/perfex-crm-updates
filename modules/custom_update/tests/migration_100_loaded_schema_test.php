<?php

/**
 * The 0.9.0 schema class may already be loaded when migration 100 runs during
 * a self-update. The migration must still add the owner columns.
 *
 * Usage: php tests/migration_100_loaded_schema_test.php
 */

define('BASEPATH', __DIR__);

function db_prefix()
{
    return 'tbl';
}

class Custom_update_schema
{
    public static function channelsTable()
    {
        return db_prefix() . 'custom_update_channels';
    }

    public static function ensure($CI = null)
    {
        return false;
    }
}

class FakeDb
{
    public $fields = ['id', 'name', 'type', 'config', 'enabled', 'priority', 'last_checked_at',
        'last_status', 'last_message', 'last_result', 'created_at'];
    public $queries = [];
    public $tableExists = true;
    public $char_set = 'utf8mb4';

    public function table_exists($table)
    {
        return $this->tableExists && $table === 'tblcustom_update_channels';
    }

    public function field_exists($field, $table)
    {
        return in_array($field, $this->fields, true);
    }

    public function query($sql)
    {
        $this->queries[] = $sql;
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

check('migration adds owner columns when the legacy schema class is already loaded',
    in_array('owner_module', $db->fields, true) && in_array('owner_key', $db->fields, true));
check('migration adds the unique owner key',
    strpos(implode("\n", $db->queries), 'ADD UNIQUE KEY `owner` (`owner_module`, `owner_key`)') !== false);

$GLOBALS['CI']->db = $db = new FakeDb();
$db->fields[] = 'owner_module';
(new Migration_Version_100())->up();
check('migration completes a partially applied owner-column change',
    in_array('owner_key', $db->fields, true)
    && strpos(implode("\n", $db->queries), 'ADD UNIQUE KEY `owner` (`owner_module`, `owner_key`)') !== false);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
