<?php

defined('BASEPATH') or exit('No direct script access allowed');

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

class Custom_update_channels_model extends App_Model
{
    public const MAX_CHANNELS = 25;

    private static $schemaChecked = false;

    public function __construct()
    {
        parent::__construct();

        if (!self::$schemaChecked) {
            Custom_update_schema::ensure(get_instance());
            self::$schemaChecked = true;
        }
    }

    private function table()
    {
        return Custom_update_schema::channelsTable();
    }

    /**
     * Return the channel with its secrets decrypted (only for building providers / merging edits).
     */
    public function reveal(array $channel)
    {
        $config = Custom_update_channel_factory::decodeConfig($channel['config']);

        if (isset($config['purchase_code'])) {
            $plain = $this->encryption->decrypt(base64_decode((string) $config['purchase_code'], true) ?: '');

            if ($plain === false || $plain === '') {
                throw new Custom_update_exception('custom_update_err_purchase_code_decrypt', 'Unable to decrypt the stored purchase code. Please re-enter it.');
            }

            $config['purchase_code'] = $plain;
        }

        $channel['config'] = $config;

        return $channel;
    }

    private function protectConfig(array $config)
    {
        if (isset($config['purchase_code'])) {
            $encrypted = $this->encryption->encrypt((string) $config['purchase_code']);

            if ($encrypted === false) {
                throw new Custom_update_exception('custom_update_err_purchase_code_encrypt', 'Unable to encrypt the purchase code.');
            }

            $config['purchase_code'] = base64_encode($encrypted);
        }

        return $config;
    }

    public function get_all()
    {
        return $this->db
            ->order_by('priority', 'ASC')
            ->order_by('id', 'ASC')
            ->get($this->table())
            ->result_array();
    }

    public function get($id)
    {
        $row = $this->db->where('id', (int) $id)->get($this->table())->row_array();

        return $row ?: null;
    }

    public function get_default()
    {
        $row = $this->db
            ->where('enabled', 1)
            ->order_by('priority', 'ASC')
            ->order_by('id', 'ASC')
            ->limit(1)
            ->get($this->table())
            ->row_array();

        return $row ?: null;
    }

    /**
     * Channel registered by another module through the custom_update API.
     */
    public function get_by_owner($module, $key)
    {
        $row = $this->db
            ->where('owner_module', (string) $module)
            ->where('owner_key', (string) $key)
            ->get($this->table())
            ->row_array();

        return $row ?: null;
    }

    /**
     * @return int number of deleted channels
     */
    public function delete_by_owner($module)
    {
        $deleted = $this->db->where('owner_module', (string) $module)->delete($this->table());
        if ($deleted === false) {
            throw new RuntimeException('Unable to delete module update channels.');
        }

        return (int) $this->db->affected_rows();
    }

    /**
     * @param array{name:string,type:string,config:array,enabled:int} $data  Normalized channel definition
     * @param array{module:string,key:string}|null                    $owner Owner of a new channel added by a module
     *
     * @return int channel id
     */
    public function save(array $data, $id = 0, ?array $owner = null)
    {
        $row = [
            'name'    => $data['name'],
            'type'    => $data['type'],
            'config'  => json_encode($this->protectConfig($data['config'])),
            'enabled' => (int) $data['enabled'],
        ];

        if ((int) $id > 0) {
            // A cached check was computed with the previous settings (URL, hosts, integrity options).
            $row += [
                'last_status'     => null,
                'last_message'    => null,
                'last_result'     => null,
                'last_checked_at' => null,
            ];

            $this->db->where('id', (int) $id)->update($this->table(), $row);

            return (int) $id;
        }

        // Applies to the settings page and to channels added by other modules alike.
        if ((int) $this->db->count_all_results($this->table()) >= self::MAX_CHANNELS) {
            throw new Custom_update_exception('custom_update_err_channels_limit', 'Maximum number of update channels reached (%s).', [self::MAX_CHANNELS]);
        }

        if ($owner !== null) {
            $row['owner_module'] = (string) $owner['module'];
            $row['owner_key']    = (string) $owner['key'];
        }

        $max = $this->db->select_max('priority', 'max_priority')->get($this->table())->row_array();

        $row['priority']   = (int) ($max['max_priority'] ?? 0) + 1;
        $row['created_at'] = date('Y-m-d H:i:s');

        $this->db->insert($this->table(), $row);

        return (int) $this->db->insert_id();
    }

    public function delete($id)
    {
        $this->db->where('id', (int) $id)->delete($this->table());

        return $this->db->affected_rows() > 0;
    }

    public function set_enabled($id, $enabled)
    {
        $this->db->where('id', (int) $id)->update($this->table(), ['enabled' => $enabled ? 1 : 0]);
    }

    /**
     * Move a channel one position up or down and renumber priorities sequentially.
     */
    public function move($id, $direction)
    {
        $ids      = array_map('intval', array_column($this->get_all(), 'id'));
        $position = array_search((int) $id, $ids, true);

        if ($position === false) {
            return false;
        }

        $target = $direction === 'up' ? $position - 1 : $position + 1;

        if ($target < 0 || $target >= count($ids)) {
            return true;
        }

        [$ids[$position], $ids[$target]] = [$ids[$target], $ids[$position]];

        foreach ($ids as $index => $channelId) {
            $this->db->where('id', $channelId)->update($this->table(), ['priority' => $index + 1]);
        }

        return true;
    }

    /**
     * @param string      $status  update_available|up_to_date|no_package|error
     * @param string|null $message Error detail
     * @param array|null  $result  Cached check payload (null clears it)
     */
    public function record_check($id, $status, $message = null, $result = null)
    {
        $this->db->where('id', (int) $id)->update($this->table(), [
            'last_checked_at' => date('Y-m-d H:i:s'),
            'last_status'     => $status,
            'last_message'    => $message === null ? null : mb_substr((string) $message, 0, 255),
            'last_result'     => $result === null ? null : json_encode($result),
        ]);
    }
}
