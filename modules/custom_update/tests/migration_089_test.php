<?php

/**
 * Migration 089 channel normalization with an in-memory database stub.
 * Usage: php tests/migration_089_test.php
 */

define('BASEPATH', __DIR__);

function db_prefix()
{
    return 'tbl';
}

class FakeDb
{
    public $rows = [];
    public $failId = null;
    private $whereId;

    public function table_exists($table) { return $table === 'tblcustom_update_channels'; }
    public function field_exists($field, $table) { return true; }
    public function select($fields) { return $this; }
    public function get($table) { return $this; }
    public function result_array() { return array_values($this->rows); }
    public function where($field, $value) { $this->whereId = (int) $value; return $this; }

    public function update($table, array $data)
    {
        if ($this->whereId === $this->failId) {
            return false;
        }

        $this->rows[$this->whereId] = array_merge($this->rows[$this->whereId], $data);

        return true;
    }
}

$GLOBALS['CI'] = (object) ['db' => new FakeDb()];

function &get_instance()
{
    return $GLOBALS['CI'];
}

require dirname(__DIR__) . '/migrations/089_version_089.php';

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

function channel($id, array $config, $enabled = 1)
{
    return [
        'id' => $id, 'config' => json_encode($config), 'enabled' => $enabled,
        'last_status' => 'update_available', 'last_message' => 'x', 'last_result' => '{"core_package":{}}',
        'last_checked_at' => '2026-12-01 10:00:00',
    ];
}

$db = $GLOBALS['CI']->db;
$db->rows = [
    1 => channel(1, ['owner' => 'o', 'repo' => 'r', 'scope' => 'core']),
    2 => channel(2, ['owner' => 'o', 'repo' => 'r', 'scope' => 'modules']),
    3 => channel(3, ['owner' => 'o', 'repo' => 'r']),
    4 => channel(4, ['url' => 'https://u.example.com', 'purchase_code' => 'enc:abc/def'], 0),
    5 => channel(5, ['owner' => 'o', 'repo' => 'r', 'scope' => 'all']),
];

(new Migration_Version_089())->up();

$config = function ($id) use ($db) {
    return json_decode($db->rows[$id]['config'], true);
};

check('core channel disabled', $db->rows[1]['enabled'] === 0);
check('core channel scope removed', $config(1) === ['owner' => 'o', 'repo' => 'r']);
check('modules channel stays enabled without scope', $db->rows[2]['enabled'] === 1 && $config(2) === ['owner' => 'o', 'repo' => 'r']);
check('all channel stays enabled without scope', $db->rows[5]['enabled'] === 1 && $config(5) === ['owner' => 'o', 'repo' => 'r']);
check('channel without scope keeps its config', $db->rows[3]['config'] === json_encode(['owner' => 'o', 'repo' => 'r']));
check('disabled HTTP channel untouched apart from cache', $db->rows[4]['enabled'] === 0 && $config(4) === ['url' => 'https://u.example.com', 'purchase_code' => 'enc:abc/def']);

$cleared = true;
foreach ($db->rows as $row) {
    $cleared = $cleared && $row['last_status'] === null && $row['last_message'] === null && $row['last_result'] === null && $row['last_checked_at'] === null;
}
check('cached check results cleared on every channel', $cleared);

$db->rows = [7 => channel(7, ['owner' => 'o', 'repo' => 'r'])];
$db->failId = 7;
$error = null;
try {
    (new Migration_Version_089())->up();
} catch (Exception $e) {
    $error = $e->getMessage();
}
check('failed update throws before the version is recorded', $error === 'custom_update 0.8.9 migration failed to update channel #7.');

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
