<?php

/**
 * Public channel API for other modules (Custom_update_channel_api).
 * Usage: php tests/api_test.php
 */

define('BASEPATH', __DIR__);

require dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

class FakeChannelsModel
{
    public $rows = [];
    public $limit = 25;
    private $nextId = 1;

    public function get_by_owner($module, $key)
    {
        foreach ($this->rows as $row) {
            if ($row['owner_module'] === $module && $row['owner_key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    public function save(array $data, $id = 0, ?array $owner = null)
    {
        $row = ['name' => $data['name'], 'type' => $data['type'], 'config' => json_encode($data['config']), 'enabled' => $data['enabled']];

        if ($id > 0) {
            $this->rows[$id] = array_merge($this->rows[$id], $row, ['last_result' => null]);

            return $id;
        }

        if (count($this->rows) >= $this->limit) {
            throw new Exception('Maximum number of update channels reached (' . $this->limit . ').');
        }

        $id              = $this->nextId++;
        $this->rows[$id] = $row + ['id' => $id, 'priority' => $id, 'owner_module' => $owner['module'] ?? null,
            'owner_key' => $owner['key'] ?? null, 'last_result' => '{"cached":true}'];

        return $id;
    }

    public function reveal(array $channel)
    {
        $channel['config'] = json_decode($channel['config'], true);

        return $channel;
    }

    public function delete_by_owner($module)
    {
        $before     = count($this->rows);
        $this->rows = array_filter($this->rows, function ($row) use ($module) {
            return $row['owner_module'] !== $module;
        });

        return $before - count($this->rows);
    }
}

$failures = 0;

function check($label, $condition)
{
    global $failures;
    echo ($condition ? 'PASS  ' : 'FAIL  ') . $label . PHP_EOL;
    if (!$condition) {
        $failures++;
    }
}

$installed = ['install_example' => true];
$model     = new FakeChannelsModel();
$api       = new Custom_update_channel_api($model, function ($module) use (&$installed) {
    return !empty($installed[$module]);
});

$github = ['name' => 'My Module updates', 'type' => 'github', 'owner' => 'example', 'repo' => 'mymodule', 'enabled' => 1];

$first = $api->register('install_example', 'github', $github);
check('register creates the channel', $first === ['success' => true, 'id' => 1, 'created' => true]);
check('channel is owned by the module and key', $model->rows[1]['owner_module'] === 'install_example' && $model->rows[1]['owner_key'] === 'github');

$model->rows[1]['name']    = 'Vendor X';
$model->rows[1]['enabled'] = 0;
$again = $api->register('install_example', 'github', $github + ['repo' => 'other']);
check('register keeps an existing channel unchanged', $again === ['success' => true, 'id' => 1, 'created' => false]
    && $model->rows[1]['name'] === 'Vendor X' && json_decode($model->rows[1]['config'], true)['repo'] === 'mymodule');

$updated = $api->update('install_example', 'github', ['type' => 'github', 'owner' => 'example', 'repo' => 'mymodule-v2', 'name' => 'Ignored', 'enabled' => 1]);
$config  = json_decode($model->rows[1]['config'], true);
check('update changes the settings only', $updated['success'] && $config['repo'] === 'mymodule-v2'
    && $model->rows[1]['name'] === 'Vendor X' && $model->rows[1]['enabled'] === 0 && $model->rows[1]['priority'] === 1);
check('update clears the cached check', $model->rows[1]['last_result'] === null);

$license = $api->register('install_example', 'license', ['name' => 'Licensed', 'type' => 'license',
    'url' => 'https://updates.example.com/mymodule', 'purchase_code' => 'ABCD-1234']);
$api->update('install_example', 'license', ['type' => 'license', 'url' => 'https://mirror.example.com/mymodule', 'purchase_code' => '']);
$licenseConfig = json_decode($model->rows[$license['id']]['config'], true);
check('blank purchase code keeps the saved one', $licenseConfig['purchase_code'] === 'ABCD-1234'
    && $licenseConfig['url'] === 'https://mirror.example.com/mymodule');

$errors = [
    'invalid module name'        => $api->register('bad name', 'github', $github),
    'invalid key'                => $api->register('install_example', 'Bad Key', $github),
    'definition not an array'    => $api->register('install_example', 'github2', 'github'),
    'module not installed'       => $api->register('missing_module', 'github', $github),
    'custom_update cannot own'   => $api->register('custom_update', 'github', $github),
    'unknown type'               => $api->register('install_example', 'other', ['name' => 'X', 'type' => 'ftp']),
    'plain http url'             => $api->register('install_example', 'http', ['name' => 'X', 'type' => 'http', 'url' => 'http://updates.example.com']),
    'update of a deleted channel' => $api->update('install_example', 'deleted', $github),
];
foreach ($errors as $label => $result) {
    check('error returned, not thrown: ' . $label, $result['success'] === false && is_string($result['error']) && $result['error'] !== '');
}
check('update does not recreate a deleted channel', $errors['update of a deleted channel']['error'] === 'Channel not found.' && count($model->rows) === 2);

$model->limit = 2;
$full = $api->register('install_example', 'http', ['name' => 'X', 'type' => 'http', 'url' => 'https://updates.example.com']);
check('channel limit reported as an error', $full === ['success' => false, 'error' => 'Maximum number of update channels reached (2).']);

$installed = [];
check('unregister works after the module is gone', $api->unregister('install_example') === 2 && $model->rows === []);
check('second unregister deletes nothing', $api->unregister('install_example') === 0);
check('unregister ignores invalid names', $api->unregister('../x') === 0 && $api->unregister(null) === 0);

echo $failures === 0 ? PHP_EOL . 'All checks passed.' . PHP_EOL : PHP_EOL . $failures . ' failure(s).' . PHP_EOL;
exit($failures === 0 ? 0 : 1);
