<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Provider-agnostic resolution of the module packages offered by a channel manifest.
 *
 * Only the canonical manifest is accepted: a non-empty "module_packages" list whose entries name their
 * module explicitly. An invalid entry discards only its own package and is reported with a reason code;
 * the whole channel fails only when the manifest itself is unusable.
 */
class Custom_update_resolver
{
    public const SKIP_VERSION_FORMAT       = 'version_format';
    public const SKIP_DOWNLOAD_SOURCE      = 'download_source';
    public const SKIP_DOWNLOAD_URL_POLICY  = 'download_url_policy';
    public const SKIP_ASSET_NAME_INVALID   = 'asset_name_invalid';
    public const SKIP_CHECKSUM_FORMAT      = 'checksum_format';
    public const SKIP_FIELD_TYPE           = 'field_type';
    public const SKIP_REQUIRES_INVALID     = 'requires_invalid';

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

    /**
     * Supported versions have exactly three single-digit components, e.g. 1.2.9 (1.2.10 is not supported).
     *
     * @return string|null The version, or null when it is not in the supported format
     */
    public static function parseVersion($version)
    {
        return is_string($version) && preg_match('/^[0-9]\.[0-9]\.[0-9]$/D', $version) ? $version : null;
    }

    public static function compareVersions($a, $b)
    {
        return version_compare((string) $a, (string) $b);
    }

    public static function isValidModuleName($name)
    {
        return is_string($name) && preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $name) === 1;
    }

    /**
     * Normalizes the installed-module inventory.
     *
     * @param array<string, string|array> $installedModules Name => version, or name => [version, active, incomplete]
     *
     * @return array<string, array{version: string, active: bool, incomplete: bool}>
     */
    public static function normalizeInventory(array $installedModules)
    {
        $inventory = [];

        foreach ($installedModules as $name => $module) {
            $module = is_array($module) ? $module : ['version' => $module];
            $inventory[(string) $name] = [
                'version'    => is_string($module['version'] ?? null) ? trim($module['version']) : '',
                'active'     => array_key_exists('active', $module) ? (bool) $module['active'] : true,
                'incomplete' => !empty($module['incomplete']),
            ];
        }

        ksort($inventory, SORT_STRING);

        return $inventory;
    }

    /**
     * @return string Empty when the manifest is usable, otherwise the reason it is not
     */
    public static function manifestError($manifest)
    {
        $problem = self::manifestProblem($manifest);

        return $problem === null ? '' : $problem->getMessage();
    }

    /**
     * @return Custom_update_exception|null Null when the manifest is usable
     */
    private static function manifestProblem($manifest)
    {
        if (!is_array($manifest)) {
            return new Custom_update_exception('custom_update_err_manifest_not_object', 'The channel manifest is not a JSON object.');
        }

        $packages = $manifest['module_packages'] ?? null;

        if (!is_array($packages) || $packages === [] || array_keys($packages) !== range(0, count($packages) - 1)) {
            return new Custom_update_exception('custom_update_err_manifest_packages_invalid', 'The channel manifest is not valid: "module_packages" is missing, empty or not a list.');
        }

        return null;
    }

    /**
     * Resolves every applicable package offered by the channel for the installed modules.
     *
     * @param array $installedModules See normalizeInventory()
     *
     * @throws Exception When the channel manifest is unusable
     *
     * @return array{offers: array, skipped: array, unattributed: int, update_available: bool}
     */
    public function resolve(array $context, array $installedModules)
    {
        $inventory = self::normalizeInventory($installedModules);
        $manifest  = $context['manifest'] ?? null;
        $problem   = self::manifestProblem($manifest);

        if ($problem !== null) {
            throw $problem;
        }

        $result  = $this->evaluateManifest($context, $manifest, $inventory, null);
        $offers  = $result['offers'];
        $offered = array_fill_keys(array_column($offers, 'module'), true);
        $missing = [];

        foreach ($inventory as $name => $module) {
            if (!isset($offered[$name]) && self::parseVersion($module['version']) !== null) {
                $missing[$name] = true;
            }
        }

        // Older releases of the same channel are searched only for modules without an offer in the latest one.
        if ($missing) {
            foreach ($this->provider->fetchHistoryContexts($context) as $historyContext) {
                if (self::manifestError($historyContext['manifest'] ?? null) !== '') {
                    continue;
                }

                $history = $this->evaluateManifest($historyContext, $historyContext['manifest'], $inventory, $missing);

                foreach ($history['offers'] as $offer) {
                    $offers[] = $offer;
                }

                foreach (array_unique(array_column($history['offers'], 'module')) as $name) {
                    unset($missing[$name]);
                }

                if (!$missing) {
                    break;
                }
            }
        }

        $offers = self::applyBlocking($offers, $inventory);

        return [
            'offers'           => $offers,
            'skipped'          => $result['skipped'],
            'unattributed'     => $result['unattributed'],
            'update_available' => count(array_filter($offers, function ($offer) {
                return !$offer['blocked'];
            })) > 0,
        ];
    }

    /**
     * Classifies every entry of one canonical manifest.
     *
     * @param array<string, bool>|null $onlyModules Restricts offers to these modules; diagnostics are then not collected
     */
    public function evaluateManifest(array $context, array $manifest, array $inventory, $onlyModules)
    {
        $offers       = [];
        $skipped      = [];
        $unattributed = 0;

        foreach ($manifest['module_packages'] as $entry) {
            $module = is_array($entry) ? ($entry['module'] ?? null) : null;

            if (!self::isValidModuleName($module)) {
                $unattributed++;
                continue;
            }

            if (!isset($inventory[$module]) || ($onlyModules !== null && !isset($onlyModules[$module]))) {
                continue;
            }

            $outcome = $this->evaluateEntry($context, $entry, $module, $inventory[$module]['version']);

            if (isset($outcome['offer'])) {
                $offers[] = $outcome['offer'];
            } elseif (isset($outcome['skip']) && $onlyModules === null) {
                $skipped[] = $outcome['skip'];
            }
        }

        return ['offers' => $offers, 'skipped' => $skipped, 'unattributed' => $onlyModules === null ? $unattributed : 0];
    }

    /**
     * @return array{offer?: array, skip?: array} Empty when the entry does not apply to the installed version
     */
    private function evaluateEntry(array $context, array $entry, $module, $installed)
    {
        $installed = self::parseVersion($installed);

        if ($installed === null) {
            return [];
        }

        $hasFrom = array_key_exists('from_version', $entry);
        $from    = $hasFrom ? self::parseVersion($entry['from_version']) : null;
        $to      = self::parseVersion($entry['to_version'] ?? null);
        $skip    = function ($reason) use ($module, $entry) {
            return ['skip' => [
                'module'       => $module,
                'from_version' => self::displayVersion($entry['from_version'] ?? null),
                'to_version'   => self::displayVersion($entry['to_version'] ?? null),
                'reason'       => $reason,
            ]];
        };

        if ($hasFrom && $from === null) {
            return $skip(self::SKIP_VERSION_FORMAT);
        }

        if ($hasFrom && $from !== $installed) {
            return [];
        }

        if ($to === null) {
            return $skip(self::SKIP_VERSION_FORMAT);
        }

        if (self::compareVersions($to, $installed) <= 0) {
            return [];
        }

        foreach (['additional_data', 'signature', 'url', 'download_url'] as $key) {
            if (array_key_exists($key, $entry) && !is_string($entry[$key])) {
                return $skip(self::SKIP_FIELD_TYPE);
            }
        }

        if (array_key_exists('sha256', $entry) && (!is_string($entry['sha256']) || !preg_match('/^[A-Fa-f0-9]{64}$/D', trim($entry['sha256'])))) {
            return $skip(self::SKIP_CHECKSUM_FORMAT);
        }

        $requires = [];
        if (array_key_exists('requires', $entry)) {
            if (!is_array($entry['requires']) || ($entry['requires'] !== [] && array_keys($entry['requires']) === range(0, count($entry['requires']) - 1))) {
                return $skip(self::SKIP_FIELD_TYPE);
            }

            $requires = self::normalizeRequires($entry['requires'], $module);
            if ($requires === null) {
                return $skip(self::SKIP_REQUIRES_INVALID);
            }
        }

        $assetName = '';
        if (array_key_exists('asset_name', $entry)) {
            $assetName = is_string($entry['asset_name']) ? trim($entry['asset_name']) : null;
            if ($assetName === null || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $assetName)) {
                return $skip(self::SKIP_ASSET_NAME_INVALID);
            }
        }

        $directUrl = trim((string) ($entry['url'] ?? ''));
        if ($directUrl === '') {
            $directUrl = trim((string) ($entry['download_url'] ?? ''));
        }

        if ($assetName === '' && $directUrl === '') {
            return $skip(self::SKIP_DOWNLOAD_SOURCE);
        }

        try {
            $downloadUrl = $this->provider->resolveManifestDownloadUrl($context, $assetName, $directUrl);
        } catch (Exception $e) {
            return $skip(self::SKIP_DOWNLOAD_URL_POLICY);
        }

        if ($downloadUrl === '') {
            return $skip(self::SKIP_DOWNLOAD_SOURCE);
        }

        return ['offer' => [
            'module'       => $module,
            'from_version' => $installed,
            'to_version'   => $to,
            'name'         => $assetName !== '' ? $assetName : basename((string) parse_url($downloadUrl, PHP_URL_PATH)),
            'download_url' => $downloadUrl,
            'release_url'  => self::releaseUrl($context['latest_release'] ?? null),
            'requires'     => $requires,
        ] + self::integrityFields($entry)];
    }

    /**
     * @return array<string, array{min_version: string, max_version_exclusive: string|null}>|null Null when malformed
     */
    public static function normalizeRequires(array $requires, $module)
    {
        $normalized = [];

        foreach ($requires as $name => $range) {
            $name = (string) $name;

            if (!self::isValidModuleName($name) || $name === $module || !is_array($range)) {
                return null;
            }

            $min = self::parseVersion($range['min_version'] ?? null);
            $max = array_key_exists('max_version_exclusive', $range) ? self::parseVersion($range['max_version_exclusive']) : null;

            if ($min === null || (array_key_exists('max_version_exclusive', $range) && ($max === null || self::compareVersions($max, $min) <= 0))) {
                return null;
            }

            $normalized[$name] = ['min_version' => $min, 'max_version_exclusive' => $max];
        }

        return $normalized;
    }

    /**
     * Marks offers blocked by an incomplete update (D4b) or by unmet module requirements (D4a),
     * evaluated against the installed versions only.
     */
    public static function applyBlocking(array $offers, array $inventory)
    {
        $inventory = self::normalizeInventory($inventory);

        foreach ($offers as &$offer) {
            $reasons  = [];
            $warnings = [];

            if (!empty($inventory[$offer['module']]['incomplete'])) {
                $reasons[] = ['code' => 'incomplete', 'module' => $offer['module']];
            }

            foreach ($offer['requires'] ?? [] as $name => $range) {
                $reason = ['module' => $name, 'min_version' => $range['min_version'], 'max_version_exclusive' => $range['max_version_exclusive']];
                $dependency = $inventory[$name] ?? null;
                $installed  = $dependency !== null ? self::parseVersion($dependency['version']) : null;

                if ($dependency === null || $installed === null) {
                    $reasons[] = ['code' => 'requires_missing', 'installed' => ''] + $reason;
                } elseif ($dependency['incomplete']) {
                    $reasons[] = ['code' => 'requires_incomplete', 'installed' => $installed] + $reason;
                } elseif (self::compareVersions($installed, $range['min_version']) < 0
                    || ($range['max_version_exclusive'] !== null && self::compareVersions($installed, $range['max_version_exclusive']) >= 0)) {
                    $reasons[] = ['code' => 'requires_version', 'installed' => $installed] + $reason;
                } elseif (!$dependency['active']) {
                    $warnings[] = ['code' => 'requires_inactive', 'module' => $name];
                }
            }

            $offer['active']   = $inventory[$offer['module']]['active'] ?? true;
            $offer['blocked']  = $reasons !== [];
            $offer['reasons']  = $reasons;
            $offer['warnings'] = $warnings;
        }
        unset($offer);

        return $offers;
    }

    /**
     * The offer identified by module and versions, or null when the channel no longer offers it.
     */
    public static function findOffer(array $offers, $module, $fromVersion, $toVersion)
    {
        foreach ($offers as $offer) {
            if ($offer['module'] === $module && $offer['from_version'] === $fromVersion && $offer['to_version'] === $toVersion) {
                return $offer;
            }
        }

        return null;
    }

    public static function releaseUrl($release)
    {
        $url = is_array($release) && isset($release['html_url']) ? trim((string) $release['html_url']) : '';

        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    /**
     * Short, safe representation of a manifest version for diagnostics.
     */
    private static function displayVersion($value)
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }

        $value = trim((string) $value);

        return strlen($value) > 20 ? substr($value, 0, 20) . '…' : $value;
    }

    /**
     * Renders a module release note: plain text, or a small Markdown subset (headings, lists, inline styles).
     */
    public static function renderReleaseNote($note)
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
     * Integrity fields and release note declared by a manifest entry (only present keys are returned).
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
