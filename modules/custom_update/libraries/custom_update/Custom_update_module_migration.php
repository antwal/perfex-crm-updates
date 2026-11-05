<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Runs the custom_update database migrations right after the module files were replaced.
 *
 * Perfex caches the module headers at the start of the request, so the stock App_module_migration would still
 * see the previous version. This class reads the Version header from the freshly extracted init file instead.
 * It must only be loaded when App_module_migration is available (not from bootstrap.php).
 */
class Custom_update_module_migration extends App_module_migration
{
    protected function set_current_module_version()
    {
        $version = self::readInstalledFilesVersion($this->module_name);

        if ($version !== null) {
            $this->_migration_version = str_replace('.', '', $version);
        }
    }

    /**
     * @return string|null Version header (X.Y.Z) of the module files currently on disk
     */
    public static function readInstalledFilesVersion($moduleName)
    {
        $initFile = APP_MODULES_PATH . $moduleName . '/' . $moduleName . '.php';

        if (!is_file($initFile)) {
            return null;
        }

        $contents = file_get_contents($initFile);

        if ($contents !== false && preg_match('/^Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$/mi', $contents, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * @return true|string True when the database is up to date, an error message otherwise
     */
    public static function upgrade($moduleName)
    {
        $migration = new self($moduleName);

        if ($migration->to_latest() === false) {
            return $migration->error_string();
        }

        return true;
    }
}
