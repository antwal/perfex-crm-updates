<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * ZIP package policy checks (provider-agnostic).
 */
class Custom_update_package_installer
{
    /**
     * A module package may write only inside modules/<module>/ and must ship the module's main file
     * whose "Version:" header equals the version announced by the channel.
     *
     * @param string $zipFile
     * @param string $moduleName      Module system name (folder under modules/)
     * @param string $expectedVersion Version announced by the channel (X.Y.Z)
     */
    public static function validateModulePackage($zipFile, $moduleName, $expectedVersion)
    {
        $moduleName = (string) $moduleName;

        if (!self::isValidModuleName($moduleName)) {
            throw new Exception('Invalid module name: ' . $moduleName);
        }

        $zip = new ZipArchive();

        if ($zip->open($zipFile) !== true) {
            throw new Exception('Failed to open the update package.');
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
                    throw new Exception('Disallowed path found in module package: ' . $path);
                }

                if (substr($path, -1) !== '/' && basename($path) !== '.DS_Store') {
                    $hasFiles = true;
                }

                if ($path === $mainFile) {
                    $mainIndex = $i;
                }
            }

            if (!$hasFiles || $mainIndex === null) {
                throw new Exception('Package does not contain ' . $mainFile . '.');
            }

            $contents = $zip->getFromIndex($mainIndex);
        } finally {
            $zip->close();
        }

        $packageVersion = is_string($contents) ? self::readVersionHeader($contents) : null;
        $expected       = Custom_update_resolver::normalizeVersion((string) $expectedVersion);

        if ($packageVersion === null || !is_int($expected) || Custom_update_resolver::normalizeVersion($packageVersion) !== $expected) {
            throw new Exception(sprintf(
                'Package version %s does not match the manifest version %s.',
                $packageVersion ?? 'unknown',
                (string) $expectedVersion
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
