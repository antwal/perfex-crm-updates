<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Provider-agnostic package resolution (manifest parsing and fallback ordering).
 */
class Custom_update_resolver
{
    /** @var Custom_update_provider_interface */
    private $provider;

    public function __construct(Custom_update_provider_interface $provider)
    {
        $this->provider = $provider;
    }

    public static function normalizeVersion($version)
    {
        if ($version === null) {
            return null;
        }

        if (is_int($version) || is_float($version) || (is_string($version) && is_numeric($version))) {
            return (int) $version;
        }

        if (!is_string($version)) {
            return null;
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', $version);
        if ($digitsOnly === '') {
            return null;
        }

        return (int) $digitsOnly;
    }

    public function resolve(array $context, $currentVersion, $currentModuleVersion)
    {
        $manifest = isset($context['manifest']) && is_array($context['manifest']) ? $context['manifest'] : [];

        $latestVersion         = $this->resolveLatestVersion($context, $manifest);
        $moduleLatestVersion   = $this->resolveModuleLatestVersion($manifest, $currentModuleVersion);
        $moduleLatestNumeric   = self::normalizeVersion($moduleLatestVersion);
        $currentModuleNumeric  = self::normalizeVersion($currentModuleVersion);
        $package               = [];
        $corePackage           = [];
        $modulePackage         = [];
        $dependency            = [];
        $target                = 'none';

        if ($latestVersion > $currentVersion) {
            $corePackage = $this->findPackageFromManifest($context, $manifest, $currentVersion, $latestVersion);

            if (empty($corePackage)) {
                $corePackage = $this->provider->findCorePackageInLatest($context, $currentVersion, $latestVersion);
            }

            if (empty($corePackage)) {
                [$corePackage, $dependency] = $this->resolvePackageFromManifestDependency($manifest, $currentVersion, $latestVersion);
            }

            if (empty($corePackage)) {
                $corePackage = $this->provider->findCorePackageInHistory($context, $currentVersion, $latestVersion);
            }
        }

        if (is_int($currentModuleNumeric)) {
            $modulePackage = $this->findModulePackageFromManifest($context, $manifest, $currentModuleNumeric);

            if (empty($modulePackage)) {
                $modulePackage = $this->provider->findModulePackageInLatest($context, $currentModuleNumeric);
            }

            if (empty($modulePackage)) {
                $modulePackage = $this->provider->findModulePackageInHistory($context, $currentModuleNumeric);
            }

            if (!empty($modulePackage) && isset($modulePackage['to_version'])) {
                $moduleLatestVersion = $modulePackage['to_version_display'] ?? $moduleLatestVersion;
                $moduleLatestNumeric = $modulePackage['to_version'];
            }
        }

        if (!empty($corePackage)) {
            $package = $corePackage;
            $target  = 'core';
        } elseif (!empty($modulePackage)) {
            $package = $modulePackage;
            $target  = 'module';
        }

        $moduleUpdateAvailable = !empty($modulePackage);
        if (!$moduleUpdateAvailable && is_int($moduleLatestNumeric) && is_int($currentModuleNumeric)) {
            $moduleUpdateAvailable = $moduleLatestNumeric > $currentModuleNumeric;
        }

        $coreUpdateAvailable = $latestVersion > $currentVersion;

        $latestVersionDisplay = wordwrap((string) $latestVersion, 1, '.', true);
        if ($target === 'module' && is_string($moduleLatestVersion) && $moduleLatestVersion !== '') {
            $latestVersionDisplay .= ' / module ' . $moduleLatestVersion;
        }

        return [
            'latest_version'         => $latestVersion,
            'latest_version_display' => $latestVersionDisplay,
            'core_package'           => $corePackage,
            'module_package'         => $modulePackage,
            'package'                => $package,
            'target'                 => $target,
            'update_available'       => $coreUpdateAvailable || $moduleUpdateAvailable,
            'dependency'             => $dependency,
            'manifest'               => $manifest,
            'module_latest_version'  => $moduleLatestVersion,
        ];
    }

    private function resolveLatestVersion(array $context, $manifest)
    {
        if (is_array($manifest) && isset($manifest['latest_version'])) {
            $manifestLatest = self::normalizeVersion($manifest['latest_version']);
            if (is_int($manifestLatest)) {
                return $manifestLatest;
            }
        }

        $hint = $this->provider->getLatestVersionHint($context);
        if ($hint !== null) {
            $tagVersion = self::normalizeVersion($hint);
            if (is_int($tagVersion)) {
                return $tagVersion;
            }
        }

        throw new Exception('Unable to determine latest version from GitHub release data.');
    }

    private function resolveModuleLatestVersion($manifest, $currentModuleVersion)
    {
        if (is_array($manifest) && isset($manifest['module_latest_version'])) {
            $value = trim((string) $manifest['module_latest_version']);
            if ($value !== '') {
                return $value;
            }
        }

        if (is_string($currentModuleVersion) && trim($currentModuleVersion) !== '') {
            return trim($currentModuleVersion);
        }

        return '';
    }

    private function findModulePackageFromManifest(array $context, $manifest, $currentModuleVersion)
    {
        if (!is_array($manifest)) {
            return [];
        }

        $entries = [];

        if (isset($manifest['module_package']) && is_array($manifest['module_package'])) {
            $entries[] = $manifest['module_package'];
        }

        if (isset($manifest['module_packages']) && is_array($manifest['module_packages'])) {
            foreach ($manifest['module_packages'] as $packageEntry) {
                if (is_array($packageEntry)) {
                    $entries[] = $packageEntry;
                }
            }
        }

        foreach ($entries as $entry) {
            $fromVersion = isset($entry['from_version']) ? self::normalizeVersion($entry['from_version']) : null;
            $toVersion   = isset($entry['to_version']) ? self::normalizeVersion($entry['to_version']) : null;
            $assetName   = isset($entry['asset_name']) ? trim((string) $entry['asset_name']) : '';
            $downloadUrl = isset($entry['url']) ? trim((string) $entry['url']) : '';

            if ($downloadUrl === '' && isset($entry['download_url'])) {
                $downloadUrl = trim((string) $entry['download_url']);
            }

            if (!is_int($toVersion)) {
                continue;
            }

            if (is_int($fromVersion) && $fromVersion !== $currentModuleVersion) {
                continue;
            }

            if ($toVersion <= $currentModuleVersion) {
                continue;
            }

            if ($downloadUrl === '' && $assetName !== '') {
                $downloadUrl = $this->provider->findAssetUrlByName($context, $assetName);
            }

            if ($downloadUrl === '') {
                continue;
            }

            return [
                'download_url'         => $downloadUrl,
                'name'                 => $assetName !== '' ? $assetName : basename(parse_url($downloadUrl, PHP_URL_PATH)),
                'from_version'         => $fromVersion,
                'to_version'           => $toVersion,
                'from_version_display' => isset($entry['from_version']) ? (string) $entry['from_version'] : '',
                'to_version_display'   => isset($entry['to_version']) ? (string) $entry['to_version'] : '',
            ] + self::integrityFields($entry);
        }

        return [];
    }

    private function findPackageFromManifest(array $context, $manifest, $currentVersion, $latestVersion)
    {
        if (!is_array($manifest)) {
            return [];
        }

        $entries = [];

        if (isset($manifest['package']) && is_array($manifest['package'])) {
            $entries[] = $manifest['package'];
        }

        if (isset($manifest['packages']) && is_array($manifest['packages'])) {
            foreach ($manifest['packages'] as $packageEntry) {
                if (is_array($packageEntry)) {
                    $entries[] = $packageEntry;
                }
            }
        }

        foreach ($entries as $entry) {
            $fromVersion = isset($entry['from_version']) ? self::normalizeVersion($entry['from_version']) : null;
            $toVersion   = isset($entry['to_version']) ? self::normalizeVersion($entry['to_version']) : $latestVersion;
            $assetName   = isset($entry['asset_name']) ? trim((string) $entry['asset_name']) : '';
            $downloadUrl = isset($entry['url']) ? trim((string) $entry['url']) : '';

            if ($downloadUrl === '' && isset($entry['download_url'])) {
                $downloadUrl = trim((string) $entry['download_url']);
            }

            if (!is_int($toVersion)) {
                continue;
            }

            if (is_int($fromVersion) && $fromVersion !== $currentVersion) {
                continue;
            }

            if ($currentVersion >= $toVersion) {
                continue;
            }

            if ($downloadUrl === '' && $assetName !== '') {
                $downloadUrl = $this->provider->findAssetUrlByName($context, $assetName);
            }

            if ($downloadUrl === '') {
                continue;
            }

            return [
                'download_url' => $downloadUrl,
                'name'         => $assetName !== '' ? $assetName : basename(parse_url($downloadUrl, PHP_URL_PATH)),
                'from_version' => $fromVersion,
                'to_version'   => $toVersion,
            ] + self::integrityFields($entry);
        }

        return [];
    }

    /**
     * HTML note for the package that is about to be applied: "additional_data" for the core,
     * "module_additional_data" for the custom_update module. Returns an empty string when no note exists.
     */
    public static function releaseNoteHtml(array $resolution)
    {
        if (empty($resolution['package'])) {
            return '';
        }

        $manifest = isset($resolution['manifest']) && is_array($resolution['manifest']) ? $resolution['manifest'] : [];
        $isModule = ($resolution['target'] ?? '') === 'module';
        $key      = $isModule ? 'module_additional_data' : 'additional_data';
        $note     = isset($manifest[$key]) && is_string($manifest[$key]) ? trim($manifest[$key]) : '';

        if ($note === '') {
            return '';
        }

        $package = $resolution['package'];
        $title   = $isModule ? 'custom_update module update' : 'Core update';
        $from    = isset($package['from_version']) && $package['from_version'] !== null ? (string) $package['from_version'] : '';
        $to      = isset($package['to_version']) ? (string) $package['to_version'] : '';

        if ($from !== '' && $to !== '') {
            $title .= ': ' . ($isModule ? wordwrap(str_pad($from, 3, '0', STR_PAD_LEFT), 1, '.', true) . ' → ' . wordwrap(str_pad($to, 3, '0', STR_PAD_LEFT), 1, '.', true) : wordwrap($from, 1, '.', true) . ' → ' . wordwrap($to, 1, '.', true));
        }

        return '<div class="alert alert-info mtop10"><p class="bold mbot5">' . html_escape($title) . '</p>' . nl2br(html_escape($note)) . '</div>';
    }

    /**
     * Integrity fields declared by a manifest entry (only present keys are returned).
     */
    private static function integrityFields(array $entry)
    {
        $fields = [];

        foreach (['sha256', 'signature'] as $key) {
            if (isset($entry[$key]) && is_string($entry[$key]) && trim($entry[$key]) !== '') {
                $fields[$key] = trim($entry[$key]);
            }
        }

        return $fields;
    }

    private function resolvePackageFromManifestDependency($manifest, $currentVersion, $latestVersion)
    {
        if (!is_array($manifest) || !isset($manifest['depends_on'])) {
            return [[], []];
        }

        $dependency = $manifest['depends_on'];
        $info       = [];

        if (is_array($dependency)) {
            $info = $dependency;
        } else {
            $normalized = self::normalizeVersion($dependency);
            if (is_int($normalized)) {
                $info['version'] = $normalized;
            }
        }

        $packageUrl = '';
        if (isset($info['url'])) {
            $packageUrl = trim((string) $info['url']);
        } elseif (isset($info['download_url'])) {
            $packageUrl = trim((string) $info['download_url']);
        }

        if ($packageUrl !== '') {
            return [[
                'download_url' => $packageUrl,
                'name'         => basename(parse_url($packageUrl, PHP_URL_PATH)),
                'from_version' => $currentVersion,
                'to_version'   => isset($info['version']) ? self::normalizeVersion($info['version']) : null,
            ], $info];
        }

        return [$this->provider->resolveDependencyPackage($info, $currentVersion, $latestVersion), $info];
    }
}
