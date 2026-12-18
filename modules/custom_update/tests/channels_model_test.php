<?php

/**
 * Saving an existing channel clears its cached check, so the next check uses the new settings.
 * Usage: php tests/channels_model_test.php
 */

define('BASEPATH', __DIR__);

function db_prefix()
{
    return 'tbl';
}

class FakeDb
{
    public $updates = [];
    private $whereId;

    public function table_exists($table) { return true; }
    public function field_exists($field, $table) { return true; }
    public function where($field, $value) { $this->whereId = (int) $value; return $this; }

    public function update($table, array $data)
    {
        $this->updates[$this->whereId] = $data;

        return true;
    }
}

class App_Model
{
    public $db;

    public function __construct()
    {
        $this->db = get_instance()->db;
    }
}

$GLOBALS['CI'] = (object) ['db' => new FakeDb()];

function &get_instance()
{
    return $GLOBALS['CI'];
}

require dirname(__DIR__) . '/models/Custom_update_channels_model.php';

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

$model = new Custom_update_channels_model();
$model->save(['name' => 'Official', 'type' => 'github', 'config' => ['owner' => 'o', 'repo' => 'r'], 'enabled' => 1], 7);
$row = $GLOBALS['CI']->db->updates[7] ?? [];

check('edited settings are saved', $row['config'] === json_encode(['owner' => 'o', 'repo' => 'r']) && $row['enabled'] === 1);
check('the cached check of the edited channel is cleared', array_key_exists('last_result', $row)
    && $row['last_result'] === null && $row['last_checked_at'] === null && $row['last_status'] === null && $row['last_message'] === null);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
