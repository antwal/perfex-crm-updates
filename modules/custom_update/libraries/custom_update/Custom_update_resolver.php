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

    /**
     * Top-level manifest keys that described core packages before 0.8.9. They are ignored.
     */
    public const CORE_MANIFEST_KEYS = [
        'core_latest_version',
        'latest_version',
        'core_packages',
        'packages',
        'package',
        'core_history',
        'depends_on',
        'core_patch',
    ];

    public static function manifestHasModule($manifest)
    {
        return is_array($manifest) && (isset($manifest['module_packages']) || isset($manifest['module_package']));
    }

    public static function manifestHasCoreData($manifest)
    {
        if (!is_array($manifest)) {
            return false;
        }

        foreach (self::CORE_MANIFEST_KEYS as $key) {
            if (array_key_exists($key, $manifest)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve the module packages offered by a channel.
     *
     * @param array<string, string|null> $installedModules Module system name => installed version (X.Y.Z)
     *
     * @return array{targets: array, package: array, target: string, target_module: string, modules: array, update_available: bool, core_data_ignored: bool}
     */
    public function resolve(array $context, array $installedModules)
    {
        $manifest = isset($context['manifest']) && is_array($context['manifest']) ? $context['manifest'] : [];

        // Module data may come from an older release of the same channel.
        $moduleContext = $context;
        if (!self::manifestHasModule($manifest) && !empty($context['module_context']['manifest'])) {
            $moduleContext = $context['module_context'];
        }
        $moduleManifest = isset($moduleContext['manifest']) && is_array($moduleContext['manifest']) ? $moduleContext['manifest'] : [];

        $targets = [];
        $modules = [];
        $updateAvailable = false;

        foreach ($installedModules as $moduleName => $currentVersion) {
            $moduleName     = (string) $moduleName;
            $currentDisplay = is_string($currentVersion) ? trim($currentVersion) : '';
            $currentNumeric = self::normalizeVersion($currentDisplay === '' ? null : $currentDisplay);
            $latestDisplay  = $this->resolveModuleLatestVersion($moduleName, $moduleManifest, $currentDisplay);
            $package        = [];

            if (is_int($currentNumeric)) {
                $package = $this->findModulePackageFromManifest($moduleContext, $moduleManifest, $moduleName, $currentNumeric);

                if (empty($package)) {
                    $package = $this->provider->findModulePackageInLatest($context, $moduleName, $currentNumeric);
                }

                if (empty($package)) {
                    $package = $this->provider->findModulePackageInHistory($context, $moduleName, $currentNumeric);
                }
            }

            if (!empty($package)) {
                if (!empty($package['download_url'])) {
                    $this->provider->validateDownloadUrl($package['download_url']);
                }

                $package['module'] = $moduleName;
                if (empty($package['to_version_display']) && is_int($package['to_version'] ?? null)) {
                    $package['to_version_display'] = $latestDisplay !== '' && self::normalizeVersion($latestDisplay) === $package['to_version']
                        ? $latestDisplay
                        : (string) $package['to_version'];
                }
                $latestDisplay = (string) $package['to_version_display'];
                $targets[]     = $package;
            }

            $latestNumeric = self::normalizeVersion($latestDisplay === '' ? null : $latestDisplay);
            $hasNewer      = !empty($package) || (is_int($latestNumeric) && is_int($currentNumeric) && $latestNumeric > $currentNumeric);
            $updateAvailable = $updateAvailable || $hasNewer;

            $note = $package['additional_data'] ?? '';
            if ($note === '' && $moduleName === 'custom_update' && isset($moduleManifest['module_additional_data']) && is_string($moduleManifest['module_additional_data'])) {
                $note = $moduleManifest['module_additional_data'];
            }

            $modules[$moduleName] = [
                'current'    => $currentDisplay,
                'latest'     => $hasNewer ? $latestDisplay : $currentDisplay,
                'has_newer'  => $hasNewer,
                'package'    => $package,
                'note'       => $note,
            ];
        }

        $package = $targets[0] ?? [];

        return [
            'targets'           => $targets,
            'package'           => $package,
            'target'            => empty($package) ? 'none' : 'module',
            'target_module'     => $package['module'] ?? '',
            'modules'           => $modules,
            'update_available'  => $updateAvailable,
            'core_data_ignored' => self::manifestHasCoreData($manifest) || self::manifestHasCoreData($moduleManifest),
        ];
    }

    private function resolveModuleLatestVersion($moduleName, $manifest, $currentModuleVersion)
    {
        // module_latest_version describes the custom_update module only.
        if ($moduleName === 'custom_update' && is_array($manifest) && isset($manifest['module_latest_version'])) {
            $value = trim((string) $manifest['module_latest_version']);
            if ($value !== '') {
                return $value;
            }
        }

        return $currentModuleVersion;
    }

    public static function releaseUrl($release)
    {
        $url = is_array($release) && isset($release['html_url']) ? trim((string) $release['html_url']) : '';

        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    public function findModulePackageFromManifest(array $context, $manifest, $moduleName, $currentModuleVersion)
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
            // Entries without "module" describe the updater itself.
            $entryModule = isset($entry['module']) ? (string) $entry['module'] : 'custom_update';
            if ($entryModule !== (string) $moduleName) {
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

    /**
     * Renders one block per checked module (current version, new version, package and release note),
     * preceded by a notice when the channel manifest also carries ignored core data.
     */
    public static function renderUpdateBlocks(array $resolution)
    {
        $html = '';

        if (!empty($resolution['core_data_ignored'])) {
            $html .= '<div class="alert alert-info mtop10">'
                . html_escape(self::text('custom_update_msg_core_data_ignored', 'This channel also publishes core data, which is ignored.'))
                . '</div>';
        }

        $modules = isset($resolution['modules']) && is_array($resolution['modules']) ? $resolution['modules'] : [];

        foreach ($modules as $moduleName => $module) {
            $title = $moduleName === 'custom_update'
                ? self::text('custom_update_block_module', 'custom_update module')
                : (string) $moduleName;

            $html .= self::renderBlock(
                $title,
                (string) ($module['current'] ?? ''),
                !empty($module['has_newer']) ? (string) ($module['latest'] ?? '') : '',
                !empty($module['has_newer']),
                is_array($module['package'] ?? null) ? $module['package'] : [],
                (string) ($module['note'] ?? '')
            );
        }

        return $html;
    }

    private static function renderBlock($title, $current, $new, $hasNewer, array $package, $note)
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
                $html .= '<p class="mbot0">' . html_escape(self::text('custom_update_no_package_found', 'No compatible package was found for your current version.')) . '</p>';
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
}
