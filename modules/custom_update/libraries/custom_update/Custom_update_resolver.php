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

    /**
     * Translated UI text; falls back to the English default outside Perfex (CLI tests).
     */
    public static function text($key, $default)
    {
        if (!function_exists('_l')) {
            return $default;
        }

        $value = _l($key);

        return $value === $key || $value === '' ? $default : $value;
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

    public static function manifestHasCore($manifest)
    {
        return is_array($manifest)
            && (isset($manifest['core_packages']) || isset($manifest['packages']) || isset($manifest['package']) || isset($manifest['core_latest_version']));
    }

    public static function manifestHasModule($manifest)
    {
        return is_array($manifest) && (isset($manifest['module_packages']) || isset($manifest['module_package']));
    }

    public function resolve(array $context, $currentVersion, $currentModuleVersion)
    {
        $manifest = isset($context['manifest']) && is_array($context['manifest']) ? $context['manifest'] : [];
        $scope    = (string) ($context['scope'] ?? 'all');

        // Core and module data may come from different releases of the same channel.
        $coreContext = $context;
        if (!self::manifestHasCore($manifest) && !empty($context['core_context']['manifest'])) {
            $coreContext = $context['core_context'] + ['scope' => $scope];
        }
        $coreManifest = isset($coreContext['manifest']) && is_array($coreContext['manifest']) ? $coreContext['manifest'] : [];

        $moduleContext = $context;
        if (!self::manifestHasModule($manifest) && !empty($context['module_context']['manifest'])) {
            $moduleContext = $context['module_context'] + ['scope' => $scope];
        }
        $moduleManifest = isset($moduleContext['manifest']) && is_array($moduleContext['manifest']) ? $moduleContext['manifest'] : [];

        if ($scope === 'modules') {
            $latestVersion = (int) $currentVersion;
        } else {
            $latestVersion = $this->resolveLatestVersion($coreContext, $coreManifest, $currentVersion);
        }

        $moduleLatestVersion   = $scope === 'core' ? $this->resolveModuleLatestVersion([], $currentModuleVersion) : $this->resolveModuleLatestVersion($moduleManifest, $currentModuleVersion);
        $moduleLatestNumeric   = self::normalizeVersion($moduleLatestVersion);
        $currentModuleNumeric  = $scope === 'core' ? null : self::normalizeVersion($currentModuleVersion);
        $package               = [];
        $corePackage           = [];
        $modulePackage         = [];
        $dependency            = [];
        $target                = 'none';

        if ($latestVersion > $currentVersion) {
            $corePackage = $this->findPackageFromManifest($coreContext, $coreManifest, $currentVersion, $latestVersion);

            if (empty($corePackage) && !array_key_exists('core_packages', $coreManifest)) {
                $corePackage = $this->provider->findCorePackageInLatest($coreContext, $currentVersion, $latestVersion);
            }

            if (empty($corePackage)) {
                [$corePackage, $dependency] = $this->resolvePackageFromManifestDependency($coreManifest, $currentVersion, $latestVersion);
            }

            if (empty($corePackage)) {
                $corePackage = $this->provider->findCorePackageInHistory($context, $currentVersion, $latestVersion);
            }
        }

        if (is_int($currentModuleNumeric)) {
            $modulePackage = $this->findModulePackageFromManifest($moduleContext, $moduleManifest, $currentModuleNumeric);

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

        foreach ([$corePackage, $modulePackage] as $resolvedPackage) {
            if (!empty($resolvedPackage['download_url'])) {
                $this->provider->validateDownloadUrl($resolvedPackage['download_url']);
            }
        }

        $requiredModule = null;
        if ($scope === 'all' && !empty($coreManifest['core_packages']) && !empty($coreManifest['module_packages'])) {
            $requiredModule = self::normalizeVersion($coreManifest['module_latest_version'] ?? null);
            if (!is_int($requiredModule)) {
                throw new Exception('A core and module manifest requires a valid module_latest_version.');
            }
        }
        $moduleRequired = !empty($corePackage) && $requiredModule !== null
            && (!is_int($currentModuleNumeric) || $currentModuleNumeric < $requiredModule);

        if ($moduleRequired && !empty($modulePackage)) {
            $package = $modulePackage;
            $target  = 'module';
        } elseif (!$moduleRequired && !empty($corePackage)) {
            $package = $corePackage;
            $target  = 'core';
        } elseif (!$moduleRequired && !empty($modulePackage)) {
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

        $result = [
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
            'scope'                  => $scope,
        ];
        if ($requiredModule !== null && !empty($corePackage)) {
            $result['required_module_version'] = (string) $coreManifest['module_latest_version'];
            $result['module_dependency_pending'] = $moduleRequired;
        }

        return $result;
    }

    private function resolveLatestVersion(array $context, $manifest, $currentVersion)
    {
        if (!empty($context['empty_http_manifest']) && $manifest === []) {
            return (int) $currentVersion;
        }

        if (is_array($manifest) && (isset($manifest['core_latest_version']) || isset($manifest['latest_version']))) {
            $manifestLatest = self::normalizeVersion($manifest['core_latest_version'] ?? $manifest['latest_version']);
            if (is_int($manifestLatest)) {
                return $manifestLatest;
            }
        }

        if (isset($manifest['module_packages']) && !isset($manifest['core_packages'])) {
            return (int) $currentVersion;
        }

        $hint = $this->provider->getLatestVersionHint($context);
        if ($hint !== null) {
            $tagVersion = self::normalizeVersion($hint);
            if (is_int($tagVersion)) {
                return $tagVersion;
            }
        }

        throw new Exception('Unable to determine the latest version from the update channel data.');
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

    public static function releaseUrl($release)
    {
        $url = is_array($release) && isset($release['html_url']) ? trim((string) $release['html_url']) : '';

        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    public function findModulePackageFromManifest(array $context, $manifest, $currentModuleVersion)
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
            // Only the updater module itself is handled; entries for other modules are ignored.
            if (isset($entry['module']) && (string) $entry['module'] !== 'custom_update') {
                continue;
            }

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

            if (array_key_exists('from_version', $entry) && (!is_int($fromVersion) || $fromVersion !== $currentModuleVersion)) {
                continue;
            }

            if ($toVersion <= $currentModuleVersion) {
                continue;
            }

            $downloadUrl = $this->provider->resolveManifestDownloadUrl($context, $assetName, $downloadUrl);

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
                'release_url'          => self::releaseUrl($context['latest_release'] ?? null),
            ] + self::integrityFields($entry);
        }

        return [];
    }

    public function findPackageFromManifest(array $context, $manifest, $currentVersion, $latestVersion)
    {
        if (!is_array($manifest)) {
            return [];
        }

        $entries = [];

        if (isset($manifest['package']) && is_array($manifest['package'])) {
            $entries[] = $manifest['package'];
        }

        $coreEntries = $manifest['core_packages'] ?? ($manifest['packages'] ?? []);
        if (is_array($coreEntries)) {
            foreach ($coreEntries as $packageEntry) {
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

            if (array_key_exists('from_version', $entry) && (!is_int($fromVersion) || $fromVersion !== $currentVersion)) {
                continue;
            }

            if ($currentVersion >= $toVersion || $toVersion > $latestVersion) {
                continue;
            }

            $downloadUrl = $this->provider->resolveManifestDownloadUrl($context, $assetName, $downloadUrl);

            if ($downloadUrl === '') {
                continue;
            }

            return [
                'download_url' => $downloadUrl,
                'name'         => $assetName !== '' ? $assetName : basename(parse_url($downloadUrl, PHP_URL_PATH)),
                'from_version' => $fromVersion,
                'to_version'   => $toVersion,
                'release_url'  => self::releaseUrl($context['latest_release'] ?? null),
            ] + self::integrityFields($entry);
        }

        return [];
    }

    /**
     * Renders separate blocks for the core and the custom_update module (current version, new version,
     * package and release note), followed by a priority notice when both have a pending package.
     */
    public static function renderUpdateBlocks(array $resolution, $currentVersion, $currentModuleVersion)
    {
        $manifest      = isset($resolution['manifest']) && is_array($resolution['manifest']) ? $resolution['manifest'] : [];
        $corePackage   = !empty($resolution['core_package']) && is_array($resolution['core_package']) ? $resolution['core_package'] : [];
        $modulePackage = !empty($resolution['module_package']) && is_array($resolution['module_package']) ? $resolution['module_package'] : [];

        $latestCore   = isset($resolution['latest_version']) ? (int) $resolution['latest_version'] : 0;
        $coreNew      = !empty($corePackage['to_version']) ? (int) $corePackage['to_version'] : $latestCore;
        $coreHasNewer = $coreNew > (int) $currentVersion;

        $moduleCurrent = is_string($currentModuleVersion) ? trim($currentModuleVersion) : '';
        $moduleNew     = '';

        if (!empty($modulePackage['to_version_display'])) {
            $moduleNew = (string) $modulePackage['to_version_display'];
        } elseif (!empty($resolution['module_latest_version']) && is_string($resolution['module_latest_version'])) {
            $moduleNew = trim($resolution['module_latest_version']);
        }

        $moduleCurrentNum = self::normalizeVersion($moduleCurrent);
        $moduleNewNum     = self::normalizeVersion($moduleNew);
        $moduleHasNewer   = !empty($modulePackage) || (is_int($moduleCurrentNum) && is_int($moduleNewNum) && $moduleNewNum > $moduleCurrentNum);

        $scope = isset($resolution['scope']) ? (string) $resolution['scope'] : 'all';
        $html  = '';

        if ($scope !== 'modules') {
            $html .= self::renderBlock(
            self::text('custom_update_block_core', 'Core'),
            wordwrap((string) $currentVersion, 1, '.', true),
            $coreHasNewer ? wordwrap((string) $coreNew, 1, '.', true) : '',
            $coreHasNewer,
            $corePackage,
            $corePackage['additional_data'] ?? (isset($manifest['additional_data']) && is_string($manifest['additional_data']) ? $manifest['additional_data'] : ''),
            !empty($resolution['dependency']) ? $resolution['dependency'] : null
            );
        }

        if ($scope !== 'core') {
            $html .= self::renderBlock(
            self::text('custom_update_block_module', 'custom_update module'),
            $moduleCurrent,
            $moduleHasNewer ? $moduleNew : '',
            $moduleHasNewer,
            $modulePackage,
            $modulePackage['additional_data'] ?? (isset($manifest['module_additional_data']) && is_string($manifest['module_additional_data']) ? $manifest['module_additional_data'] : ''),
            null
            );
        }

        if (!empty($resolution['required_module_version'])) {
            $html .= '<div class="alert alert-warning mtop10"><strong>' . html_escape(self::text('custom_update_dependency_label', 'Dependency:')) . '</strong> '
                . html_escape(sprintf(self::text('custom_update_dependency_required', 'core requires custom_update %s or newer.'), $resolution['required_module_version'])) . ' ';
            if (!empty($resolution['module_dependency_pending'])) {
                $html .= html_escape(!empty($modulePackage)
                    ? self::text('custom_update_dependency_update_module', 'Update the module first, then check again.')
                    : self::text('custom_update_dependency_no_module', 'No compatible module package is available.'));
            } else {
                $html .= html_escape(self::text('custom_update_dependency_satisfied', 'The installed module satisfies this requirement.'));
            }
            $html .= '</div>';
        } elseif ($scope === 'all' && !empty($corePackage) && !empty($modulePackage)) {
            $html .= '<div class="alert alert-warning mtop10"><strong>' . html_escape(self::text('custom_update_priority_label', 'Priority:')) . '</strong> '
                . html_escape(self::text('custom_update_priority_text', 'the core update is applied first. Check for updates again after it completes to apply the custom_update module update.')) . '</div>';
        }

        return $html;
    }

    private static function renderBlock($title, $current, $new, $hasNewer, array $package, $note, $dependency)
    {
        $releaseUrl = $hasNewer && !empty($package['release_url']) ? (string) $package['release_url'] : '';
        $class = !$hasNewer ? 'alert-success' : (!empty($package) ? 'alert-info' : 'alert-warning');

        $html  = '<div class="alert ' . $class . ' mtop10">';
        $html .= '<p class="bold mbot10">' . html_escape($title) . '</p>';
        $html .= '<p class="mbot5"><strong>' . html_escape(self::text('custom_update_current_version', 'Current version:')) . '</strong> ' . html_escape($current !== '' ? $current : self::text('custom_update_unknown', 'unknown')) . '</p>';

        if (!$hasNewer) {
            $html .= '<p class="mbot0">' . html_escape(self::text('custom_update_msg_latest', 'You are already using the latest version.')) . '</p>';
        } else {
            $html .= '<p class="mbot5"><strong>' . html_escape(self::text('custom_update_new_version', 'New version:')) . '</strong> '
                . ($releaseUrl !== ''
                    ? '<a href="' . html_escape($releaseUrl) . '" target="_blank" rel="noopener noreferrer">' . html_escape($new) . '</a>'
                    : html_escape($new))
                . '</p>';

            if (!empty($package)) {
                $name  = isset($package['name']) ? (string) $package['name'] : basename((string) parse_url((string) ($package['download_url'] ?? ''), PHP_URL_PATH));
                $html .= '<p class="mbot5"><strong>' . html_escape(self::text('custom_update_package', 'Package:')) . '</strong> ' . html_escape($name) . '</p>';

                if (trim((string) $note) !== '') {
                    $html .= '<div class="mbot0"><strong>' . html_escape(self::text('custom_update_notes', 'Notes:')) . '</strong>' . self::renderReleaseNote($note) . '</div>';
                }
            } else {
                $html .= '<p class="mbot0">' . html_escape(self::text('custom_update_no_package_found', 'No compatible package was found for your current version.'));

                if (is_array($dependency)) {
                    $encoded = json_encode($dependency);
                    if (is_string($encoded)) {
                        $html .= ' ' . html_escape(self::text('custom_update_dependency_hint', 'Dependency hint:')) . ' <code>' . html_escape($encoded) . '</code>';
                    }
                }

                $html .= '</p>';
            }
        }

        return $html . '</div>';
    }

    private static function renderReleaseNote($note)
    {
        $note = trim((string) $note);
        if ($note === '') {
            return '';
        }

        if (!preg_match('/(^|\n)(#{1,6}\s|[-*]\s)|\*\*|`|(?<!\*)\*[^*\n]+\*(?!\*)/', $note)) {
            return nl2br(html_escape($note));
        }

        $html = '';
        $paragraph = [];
        $listOpen = false;
        $flushParagraph = function () use (&$paragraph, &$html) {
            if ($paragraph) {
                $html .= '<p>' . self::formatReleaseNoteInline(implode(' ', $paragraph)) . '</p>';
                $paragraph = [];
            }
        };
        $closeList = function () use (&$listOpen, &$html) {
            if ($listOpen) {
                $html .= '</ul>';
                $listOpen = false;
            }
        };

        foreach (preg_split('/\r\n|\r|\n/', $note) as $line) {
            $line = trim($line);
            if ($line === '') {
                $flushParagraph();
                $closeList();
                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.+)$/', $line, $heading)) {
                $flushParagraph();
                $closeList();
                $level = min(6, strlen($heading[1]) + 1);
                $html .= '<h' . $level . '>' . self::formatReleaseNoteInline($heading[2]) . '</h' . $level . '>';
                continue;
            }

            if (preg_match('/^[-*]\s+(.+)$/', $line, $item)) {
                $flushParagraph();
                if (!$listOpen) {
                    $html .= '<ul>';
                    $listOpen = true;
                }
                $html .= '<li>' . self::formatReleaseNoteInline($item[1]) . '</li>';
                continue;
            }

            $closeList();
            $paragraph[] = $line;
        }

        $flushParagraph();
        $closeList();
        return $html;
    }

    private static function formatReleaseNoteInline($text)
    {
        $text = html_escape($text);
        $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
        $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        return preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $text);
    }

    /**
     * Integrity fields declared by a manifest entry (only present keys are returned).
     */
    private static function integrityFields(array $entry)
    {
        $fields = [];

        foreach (['sha256', 'signature', 'additional_data'] as $key) {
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
            $this->provider->validateDownloadUrl($packageUrl);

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
