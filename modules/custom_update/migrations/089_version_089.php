<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Migration_Version_089
{
    /**
     * Core updates are no longer supported: drop the GitHub channel scope, disable core-only
     * channels and clear cached check results that may describe core packages.
     *
     * Failures throw before Perfex records the new module version, because the migration
     * runner ignores the return value of up().
     */
    public function up()
    {
        require_once dirname(__DIR__) . '/libraries/custom_update/Custom_update_schema.php';

        $CI = get_instance();
        Custom_update_schema::ensure($CI);

        $table    = Custom_update_schema::channelsTable();
        $channels = $CI->db->select('id, config')->get($table)->result_array();

        foreach ($channels as $channel) {
            $update = [
                'last_status'     => null,
                'last_message'    => null,
                'last_result'     => null,
                'last_checked_at' => null,
            ];

            $config = json_decode((string) $channel['config'], true);

            if (is_array($config) && array_key_exists('scope', $config)) {
                if ($config['scope'] === 'core') {
                    $update['enabled'] = 0;
                }

                unset($config['scope']);
                $update['config'] = json_encode($config);
            }

            if (!$CI->db->where('id', (int) $channel['id'])->update($table, $update)) {
                throw new Exception('custom_update 0.8.9 migration failed to update channel #' . (int) $channel['id'] . '.');
            }
        }
    }

    public function down()
    {
    }
}
