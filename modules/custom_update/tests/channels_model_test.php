<?php

/**
 * Saving an existing channel clears its cached check, so the next check uses the new settings.
 * New channels respect the 25-channel limit and record the module that added them.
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
    public $rows = [];
    public $deleteFails = false;
    private $where = [];
    private $affected = 0;
    private $maxAlias;
    private $insertId;

    public function table_exists($table) { return true; }
    public function field_exists($field, $table) { return true; }
    public function where($field, $value) { $this->where[$field] = $value; return $this; }

    private function matching()
    {
        $where       = $this->where;
        $this->where = [];

        return array_filter($this->rows, function ($row) use ($where) {
            foreach ($where as $field => $value) {
                if ((string) ($row[$field] ?? '') !== (string) $value) {
                    return false;
                }
            }

            return true;
        });
    }

    public function update($table, array $data)
    {
        $this->updates[(int) $this->where['id']] = $data;
        $this->where = [];

        return true;
    }

    public function count_all_results($table) { return count($this->matching()); }
    public function select_max($field, $alias) { $this->maxAlias = $alias; return $this; }

    public function get($table)
    {
        $rows = $this->maxAlias !== null
            ? [[$this->maxAlias => max(array_merge([0], array_column($this->rows, 'priority')))]]
            : array_values($this->matching());
        $this->maxAlias = null;

        return new class ($rows) {
            private $rows;
            public function __construct($rows) { $this->rows = $rows; }
            public function row_array() { return $this->rows[0] ?? null; }
        };
    }

    public function insert($table, array $row)
    {
        $id              = count($this->rows) + 100;
        $this->rows[$id] = $row + ['id' => $id];
        $this->insertId  = $id;

        return true;
    }

    public function insert_id() { return $this->insertId; }

    public function delete($table)
    {
        if ($this->deleteFails) {
            $this->where = [];

            return false;
        }

        $matching       = $this->matching();
        $this->affected = count($matching);
        $this->rows     = array_diff_key($this->rows, $matching);

        return true;
    }

    public function affected_rows() { return $this->affected; }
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

$db  = $GLOBALS['CI']->db;
$new = ['name' => 'Vendor', 'type' => 'github', 'config' => ['owner' => 'o', 'repo' => 'r'], 'enabled' => 1];
$id  = $model->save($new, 0, ['module' => 'install_example', 'key' => 'github']);
check('a module channel records its owner', $db->rows[$id]['owner_module'] === 'install_example' && $db->rows[$id]['owner_key'] === 'github');
check('a channel from the settings page has no owner', !isset($db->rows[$model->save($new)]['owner_module']));
check('get_by_owner finds the module channel', $model->get_by_owner('install_example', 'github')['id'] === $id
    && $model->get_by_owner('install_example', 'http') === null);

while (count($db->rows) < Custom_update_channels_model::MAX_CHANNELS) {
    $model->save($new);
}
$error = null;
try {
    $model->save($new, 0, ['module' => 'install_example', 'key' => 'http']);
} catch (Exception $e) {
    $error = $e->getMessage();
}
check('the 26th channel is refused for UI and API alike', $error === 'Maximum number of update channels reached (25).'
    && count($db->rows) === 25);
check('editing still works at the limit', $model->save($new, $id) === $id);

$db->deleteFails = true;
$deleteError = null;
try {
    $model->delete_by_owner('install_example');
} catch (RuntimeException $e) {
    $deleteError = $e->getMessage();
}
check('delete_by_owner surfaces database failures', $deleteError === 'Unable to delete module update channels.'
    && count($db->rows) === 25);
$db->deleteFails = false;

check('delete_by_owner removes only that module channels', $model->delete_by_owner('install_example') === 1
    && count($db->rows) === 24 && $model->delete_by_owner('install_example') === 0);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
