<?php

/**
 * Migration 090 clears cached channel checks with an in-memory database stub.
 * Usage: php tests/migration_090_test.php
 */

define('BASEPATH', __DIR__);

function db_prefix()
{
    return 'tbl';
}

class FakeDb
{
    public $rows = [];
    public $fail = false;

    public function table_exists($table) { return $table === 'tblcustom_update_channels'; }
    public function field_exists($field, $table) { return true; }

    public function update($table, array $data)
    {
        if ($this->fail) {
            return false;
        }

        foreach ($this->rows as $id => $row) {
            $this->rows[$id] = array_merge($row, $data);
        }

        return true;
    }
}

$GLOBALS['CI'] = (object) ['db' => new FakeDb()];

function &get_instance()
{
    return $GLOBALS['CI'];
}

require dirname(__DIR__) . '/migrations/090_version_090.php';

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

$settings = ['config' => '{"owner":"o","repo":"r"}', 'enabled' => 0];
$db = $GLOBALS['CI']->db;
$db->rows = [1 => $settings + [
    'last_status' => 'update_available', 'last_message' => 'x',
    'last_result' => '{"package":{"to_version":"0.9.0"}}', 'last_checked_at' => '2026-12-01 10:00:00',
]];

(new Migration_Version_090())->up();
$row = $db->rows[1];

check('cached check results cleared', $row['last_status'] === null && $row['last_message'] === null
    && $row['last_result'] === null && $row['last_checked_at'] === null);
check('channel settings untouched', $row['config'] === $settings['config'] && $row['enabled'] === 0);

$db->fail = true;
$error = null;
try {
    (new Migration_Version_090())->up();
} catch (Exception $e) {
    $error = $e->getMessage();
}
check('failed update throws before the version is recorded', $error === 'custom_update 0.9.0 migration failed to clear the cached channel checks.');

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
