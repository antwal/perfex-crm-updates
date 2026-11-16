<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Validation and provider creation for update channels (provider-agnostic, no framework dependency).
 */
class Custom_update_channel_factory
{
    public const TYPE_GITHUB = 'github';
    public const TYPE_HTTP   = 'http';
    public const TYPE_LICENSE = 'license';

    public const MAX_NAME_LENGTH = 100;

    /**
     * @return array<string,string> type => label language key
     */
    public static function types()
    {
        return [
            self::TYPE_GITHUB  => 'custom_update_channel_type_github',
            self::TYPE_HTTP    => 'custom_update_channel_type_http',
            self::TYPE_LICENSE => 'custom_update_channel_type_license',
        ];
    }

    /**
     * Validate raw input and return a normalized channel definition.
     *
     * @return array{name:string,type:string,config:array,enabled:int}
     */
    public static function normalizeInput(array $input, array $existingConfig = [])
    {
        $name = trim((string) ($input['name'] ?? ''));
        $type = trim((string) ($input['type'] ?? self::TYPE_GITHUB));

        if ($name === '') {
            throw new Exception('Channel name is required.');
        }

        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new Exception('Channel name is too long (max ' . self::MAX_NAME_LENGTH . ' characters).');
        }

        if (!array_key_exists($type, self::types())) {
            throw new Exception('Unsupported channel type.');
        }

        $enabled = 1;
        if (array_key_exists('enabled', $input)) {
            $enabled = in_array((string) $input['enabled'], ['1', 'true', 'on'], true) ? 1 : 0;
        }

        return [
            'name'    => $name,
            'type'    => $type,
            'config'  => self::normalizeConfig($type, $input, $existingConfig) + Custom_update_integrity::normalizeOptions($input),
            'enabled' => $enabled,
        ];
    }

    private static function normalizeConfig($type, array $input, array $existingConfig = [])
    {
        if ($type === self::TYPE_GITHUB) {
            $owner = trim((string) ($input['owner'] ?? ''));
            $repo  = trim((string) ($input['repo'] ?? ''));

            Custom_update_github_provider::validateRepositoryInput($owner, $repo);

            $config = [
                'owner' => $owner,
                'repo'  => $repo,
                'allowed_download_hosts' => Custom_update_github_provider::normalizeAllowedDownloadHosts(
                    $input['allowed_download_hosts'] ?? ($existingConfig['allowed_download_hosts'] ?? [])
                ),
            ];
            $scope  = trim((string) ($input['scope'] ?? ''));

            if ($scope !== '' && $scope !== 'all') {
                if (!in_array($scope, Custom_update_github_provider::SCOPES, true)) {
                    throw new Exception('Scope must be core or modules.');
                }

                $config['scope'] = $scope;
            }

            return $config;
        }

        if ($type === self::TYPE_HTTP || $type === self::TYPE_LICENSE) {
            $config = ['url' => Custom_update_http_provider::validateBaseUrl($input['url'] ?? '')];

            if ($type === self::TYPE_LICENSE) {
                $code = trim((string) ($input['purchase_code'] ?? ''));

                // A blank code on edit keeps the stored one.
                if ($code === '' && !empty($existingConfig['purchase_code'])) {
                    $code = (string) $existingConfig['purchase_code'];
                }

                $config['purchase_code'] = Custom_update_http_provider::validatePurchaseCode($code);
            }

            return $config;
        }

        throw new Exception('Unsupported channel type.');
    }

    public static function decodeConfig($config)
    {
        if (is_array($config)) {
            return $config;
        }

        $decoded = json_decode((string) $config, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Short human readable source (e.g. "owner/repo").
     */
    public static function sourceLabel($type, $config)
    {
        $config = self::decodeConfig($config);

        if ($type === self::TYPE_GITHUB) {
            $label = trim(($config['owner'] ?? '') . '/' . ($config['repo'] ?? ''), '/');

            return empty($config['scope']) ? $label : $label . ' (' . $config['scope'] . ')';
        }

        if ($type === self::TYPE_HTTP || $type === self::TYPE_LICENSE) {
            return (string) ($config['url'] ?? '');
        }

        return '';
    }

    /**
     * @param array $channel Channel row (type, config)
     *
     * @return Custom_update_provider_interface
     */
    public static function createProvider(array $channel, $userAgent = Custom_update_provider_interface::USER_AGENT_NAME, $siteUrl = '')
    {
        $type   = (string) ($channel['type'] ?? '');
        $config = self::decodeConfig($channel['config'] ?? []);

        if ($type === self::TYPE_GITHUB) {
            $owner = trim((string) ($config['owner'] ?? ''));
            $repo  = trim((string) ($config['repo'] ?? ''));

            Custom_update_github_provider::validateRepositoryInput($owner, $repo);

            return new Custom_update_github_provider(
                $owner,
                $repo,
                $userAgent,
                null,
                (string) ($config['scope'] ?? 'all'),
                $config['allowed_download_hosts'] ?? []
            );
        }

        if ($type === self::TYPE_HTTP || $type === self::TYPE_LICENSE) {
            $code = null;

            if ($type === self::TYPE_LICENSE) {
                $code = Custom_update_http_provider::validatePurchaseCode($config['purchase_code'] ?? '');
            }

            return new Custom_update_http_provider($config['url'] ?? '', $code, $userAgent, null, $siteUrl);
        }

        throw new Exception('Unsupported channel type.');
    }
}
