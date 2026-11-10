<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * ZIP package policy checks (provider-agnostic).
 */
class Custom_update_package_installer
{
    /**
     * @param string[] $allowedModules Module folder names the package may write to.
     * @param bool     $allowCustomUpdate Whether modules/custom_update may be written (false for manual uploads).
     */
    public static function validateZipForCoreFilesOnly($zipFile, array $allowedModules, $allowCustomUpdate = true)
    {
        $zip = new ZipArchive();

        if ($zip->open($zipFile) !== true) {
            throw new Exception('Failed to open uploaded ZIP package.');
        }

        $allowedFiles = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);

            if (!$entry || !isset($entry['name'])) {
                continue;
            }

            $path = str_replace('\\', '/', $entry['name']);

            if ($path === '' || strpos($path, '__MACOSX/') === 0 || basename($path) === '.DS_Store') {
                continue;
            }

            if (!self::isValidZipPath($path)) {
                $zip->close();
                throw new Exception('Invalid path found in ZIP: ' . $path);
            }

            $path = rtrim($path, '/');
            if ($path === '') {
                continue;
            }

            if (self::isAllowedCorePath($path, $allowedModules, $allowCustomUpdate)) {
                $allowedFiles++;
                continue;
            }

            $zip->close();
            throw new Exception('Disallowed path found in ZIP: ' . $path . '. Allowed roots are application/, assets/, system/, pipe.php, and the allowed module folders only.');
        }

        $zip->close();

        if ($allowedFiles === 0) {
            throw new Exception('ZIP does not contain any allowed core files.');
        }
    }

    public static function isValidZipPath($path)
    {
        if (strncmp($path, '/', 1) === 0 || strpos($path, ':') !== false) {
            return false;
        }

        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '..') {
                return false;
            }
        }

        return true;
    }

    public static function isAllowedCorePath($path, array $allowedModules, $allowCustomUpdate = true)
    {
        if ($path === 'pipe.php') {
            return true;
        }

        if (in_array($path, ['application', 'assets', 'system', 'modules'], true)) {
            return true;
        }

        if (strpos($path, 'application/') === 0 || strpos($path, 'assets/') === 0 || strpos($path, 'system/') === 0) {
            return true;
        }

        if (strpos($path, 'modules/') === 0) {
            $parts = explode('/', $path);
            if (count($parts) < 2) {
                return false;
            }

            if ($parts[1] === 'custom_update') {
                return (bool) $allowCustomUpdate;
            }

            return in_array($parts[1], $allowedModules, true);
        }

        return false;
    }
}
