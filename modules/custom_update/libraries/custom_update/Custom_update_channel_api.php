<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Public API that lets other modules add preconfigured update channels of the built-in types.
 *
 * Modules only add, update or remove their own channel rows: checks, downloads, integrity checks
 * and installation always stay in custom_update. Every method returns a value and never throws,
 * so a mistake in another module cannot break Perfex.
 */
class Custom_update_channel_api
{
    public const VERSION = 1;

    private const MODULE_PATTERN = '/^[A-Za-z0-9_-]{1,100}$/';
    private const KEY_PATTERN    = '/^[a-z0-9_-]{1,100}$/';

    private $model;
    private $isInstalled;

    /**
     * @param object   $model       Custom_update_channels_model (get_by_owner, save, reveal, delete_by_owner)
     * @param callable $isInstalled fn(string $module): bool, reading the Perfex modules table
     */
    public function __construct($model, callable $isInstalled)
    {
        $this->model       = $model;
        $this->isInstalled = $isInstalled;
    }

    /**
     * Create the channel of $module identified by $key unless it already exists.
     *
     * @return array{success:bool,id?:int,created?:bool,error?:string}
     */
    public function register($module, $key, $definition)
    {
        try {
            $this->assertOwner($module, $key, $definition);

            $existing = $this->model->get_by_owner($module, $key);
            if ($existing) {
                return ['success' => true, 'id' => (int) $existing['id'], 'created' => false];
            }

            $data = Custom_update_channel_factory::normalizeInput($definition);
            $id   = $this->model->save($data, 0, ['module' => $module, 'key' => $key]);

            return ['success' => true, 'id' => (int) $id, 'created' => true];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Change the type and settings of an existing channel of $module. The name, enabled state and
     * priority chosen by the administrator are kept; a deleted channel is not recreated.
     *
     * @return array{success:bool,id?:int,created?:bool,error?:string}
     */
    public function update($module, $key, $definition)
    {
        try {
            $this->assertOwner($module, $key, $definition);

            $existing = $this->model->get_by_owner($module, $key);
            if (!$existing) {
                return ['success' => false, 'error' => 'Channel not found.'];
            }

            $type           = (string) ($definition['type'] ?? '');
            $existingConfig = $type === $existing['type'] ? $this->model->reveal($existing)['config'] : [];

            $input            = $definition;
            $input['name']    = $existing['name'];
            $input['enabled'] = (string) (int) $existing['enabled'];

            $data = Custom_update_channel_factory::normalizeInput($input, $existingConfig);
            $this->model->save($data, (int) $existing['id']);

            return ['success' => true, 'id' => (int) $existing['id'], 'created' => false];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Delete every channel of $module. The module may already be uninstalled.
     *
     * @return array{success:bool,deleted?:int,error?:string}
     */
    public function unregister($module)
    {
        if (!is_string($module) || !preg_match(self::MODULE_PATTERN, $module)) {
            return ['success' => false, 'error' => 'Invalid module name.'];
        }

        try {
            return ['success' => true, 'deleted' => (int) $this->model->delete_by_owner($module)];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function assertOwner($module, $key, $definition)
    {
        if (!is_string($module) || !preg_match(self::MODULE_PATTERN, $module)) {
            throw new Exception('Invalid module name.');
        }

        if ($module === 'custom_update') {
            throw new Exception('custom_update cannot own API channels.');
        }

        if (!is_string($key) || !preg_match(self::KEY_PATTERN, $key)) {
            throw new Exception('Invalid channel key: use 1-100 lowercase letters, digits, "_" or "-".');
        }

        if (!is_array($definition)) {
            throw new Exception('The channel definition must be an array.');
        }

        if (!call_user_func($this->isInstalled, $module)) {
            throw new Exception('Module ' . $module . ' is not installed.');
        }
    }
}
