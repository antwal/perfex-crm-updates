<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Validity rules for the check result cached on each channel row.
 */
class Custom_update_check_cache
{
    public const MAX_PAYLOAD_BYTES = 60000;

    /**
     * @param array $installedModules Installed-module inventory (see Custom_update_resolver::normalizeInventory())
     *
     * @return array|null The cached payload when fresh and matching the installed modules, otherwise null
     */
    public static function get(array $channel, array $installedModules, $ttl, $now = null)
    {
        $now = $now ?? time();

        if (empty($channel['last_result']) || empty($channel['last_checked_at']) || ($channel['last_status'] ?? '') === 'error') {
            return null;
        }

        $checkedAt = strtotime($channel['last_checked_at']);

        if ($checkedAt === false || ($now - $checkedAt) > $ttl || $checkedAt > $now + 60) {
            return null;
        }

        $cached = json_decode($channel['last_result'], true);

        if (
            !is_array($cached)
            || !isset($cached['installed_modules'])
            || !is_array($cached['installed_modules'])
            || !isset($cached['offers'])
            || !is_array($cached['offers'])
            || self::fingerprint($cached['installed_modules']) !== self::fingerprint($installedModules)
        ) {
            return null;
        }

        return $cached;
    }

    /**
     * Order-independent representation of the inventory: the map order alone never invalidates the cache.
     */
    public static function fingerprint(array $installedModules)
    {
        return json_encode(Custom_update_resolver::normalizeInventory($installedModules));
    }

    /**
     * @return array|null The payload when small enough to be stored
     */
    public static function prepare(array $result)
    {
        $json = json_encode($result);

        return is_string($json) && strlen($json) <= self::MAX_PAYLOAD_BYTES ? $result : null;
    }
}
