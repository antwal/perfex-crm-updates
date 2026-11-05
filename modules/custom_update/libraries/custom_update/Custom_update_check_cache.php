<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Validity rules for the check result cached on each channel row.
 */
class Custom_update_check_cache
{
    public const MAX_PAYLOAD_BYTES = 60000;

    /**
     * @return array|null The cached payload when fresh and matching the installed versions, otherwise null
     */
    public static function get(array $channel, $currentVersion, $currentModuleVersion, $ttl, $now = null)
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
            || (int) ($cached['current_version'] ?? -1) !== (int) $currentVersion
            || (string) ($cached['current_module_version'] ?? '') !== (string) $currentModuleVersion
        ) {
            return null;
        }

        return $cached;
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
