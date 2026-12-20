<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * ZIP package policy checks (provider-agnostic).
 */
class Custom_update_package_installer
{
    /**
     * A module package may write only inside modules/<module>/ and must ship the module's main file
     * whose "Version:" header equals the version announced by the channel. When that file declares
     * "Requires at least", the running Perfex CRM version must satisfy it.
     *
     * @param string      $zipFile
     * @param string      $moduleName      Module system name (folder under modules/)
     * @param string      $expectedVersion Version announced by the channel (X.Y.Z)
     * @param string|null $perfexVersion   Running Perfex CRM version (X.Y.Z); null skips the minimum check
     */
    public static function validateModulePackage($zipFile, $moduleName, $expectedVersion, $perfexVersion = null)
    {
        $moduleName = (string) $moduleName;

        if (!self::isValidModuleName($moduleName)) {
            throw new Custom_update_exception('custom_update_err_module_name_invalid', 'Invalid module name: %s', [$moduleName]);
        }

        $zip = new ZipArchive();

        if ($zip->open($zipFile) !== true) {
            throw new Custom_update_exception('custom_update_err_package_open_failed', 'Failed to open the update package.');
        }

        $mainFile = 'modules/' . $moduleName . '/' . $moduleName . '.php';
        $hasFiles = false;
        $mainIndex = null;

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);

                if (!$entry || !isset($entry['name'])) {
                    continue;
                }

                $path = str_replace('\\', '/', $entry['name']);

                // Perfex's Unzip skips __MACOSX/ but extracts everything else, .DS_Store included.
                if ($path === '' || strpos($path, '__MACOSX/') === 0) {
                    continue;
                }

                if (!self::isValidZipPath($path) || !self::isAllowedModulePath(rtrim($path, '/'), $moduleName)) {
                    throw new Custom_update_exception('custom_update_err_package_path_disallowed', 'Disallowed path found in module package: %s', [$path]);
                }

                if (substr($path, -1) !== '/' && basename($path) !== '.DS_Store') {
                    $hasFiles = true;
                }

                if ($path === $mainFile) {
                    $mainIndex = $i;
                }
            }

            if (!$hasFiles || $mainIndex === null) {
                throw new Custom_update_exception('custom_update_err_package_main_file_missing', 'Package does not contain %s.', [$mainFile]);
            }

            $contents = $zip->getFromIndex($mainIndex);
        } finally {
            $zip->close();
        }

        $packageVersion = is_string($contents) ? self::readVersionHeader($contents) : null;
        $expected       = Custom_update_resolver::parseVersion((string) $expectedVersion);

        if ($packageVersion === null || $expected === null || $packageVersion !== $expected) {
            throw new Custom_update_exception(
                'custom_update_err_package_version_mismatch',
                'Package version %1$s does not match the manifest version %2$s.',
                [$packageVersion ?? 'unknown', (string) $expectedVersion]
            );
        }

        if ($perfexVersion !== null) {
            self::checkMinimumPerfexVersion((string) $contents, $moduleName, (string) $perfexVersion);
        }
    }

    /**
     * Optional "Requires at least" header, read like Perfex does: X.Y.Z or X.Y.* (any revision of the series).
     * A missing header means no constraint; any other value blocks the installation.
     */
    public static function checkMinimumPerfexVersion($contents, $moduleName, $perfexVersion)
    {
        if (!preg_match('/Requires at least:(.*)$/mi', (string) $contents, $matches)) {
            return;
        }

        $required = trim($matches[1]);

        if (!preg_match('/^[0-9]+\.[0-9]+\.(?:[0-9]+|\*)$/D', $required)) {
            throw new Exception(sprintf(
                Custom_update_resolver::text('custom_update_msg_requires_perfex_invalid', 'The package of %1$s declares an invalid "Requires at least" header: %2$s. Use X.Y.Z or X.Y.*.'),
                $moduleName,
                $required
            ));
        }

        if (!version_compare((string) $perfexVersion, $required, '>=')) {
            throw new Exception(sprintf(
                Custom_update_resolver::text('custom_update_msg_requires_perfex', '%1$s requires Perfex CRM %2$s or later; detected version: %3$s.'),
                $moduleName,
                $required,
                $perfexVersion
            ));
        }
    }

    public static function isValidModuleName($moduleName)
    {
        return is_string($moduleName) && preg_match('/^[A-Za-z0-9_-]+$/', $moduleName) === 1;
    }

    /**
     * Only modules/, modules/<module> and entries below modules/<module>/ are allowed.
     */
    public static function isAllowedModulePath($path, $moduleName)
    {
        if ($path === 'modules' || $path === 'modules/' . $moduleName) {
            return true;
        }

        return strpos($path, 'modules/' . $moduleName . '/') === 0;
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

    /**
     * Same header format as Custom_update_module_migration::readInstalledFilesVersion().
     */
    public static function readVersionHeader($contents)
    {
        return preg_match('/^Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$/mi', (string) $contents, $matches) ? $matches[1] : null;
    }
}
