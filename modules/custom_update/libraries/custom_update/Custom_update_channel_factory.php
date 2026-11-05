<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Validation and provider creation for update channels (provider-agnostic, no framework dependency).
 */
class Custom_update_channel_factory
{
    public const TYPE_GITHUB = 'github';

    public const MAX_NAME_LENGTH = 100;

    /**
     * @return array<string,string> type => label language key
     */
    public static function types()
    {
        return [
            self::TYPE_GITHUB => 'custom_update_channel_type_github',
        ];
    }

    /**
     * Validate raw input and return a normalized channel definition.
     *
     * @return array{name:string,type:string,config:array,enabled:int}
     */
    public static function normalizeInput(array $input)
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
            'config'  => self::normalizeConfig($type, $input),
            'enabled' => $enabled,
        ];
    }

    private static function normalizeConfig($type, array $input)
    {
        if ($type === self::TYPE_GITHUB) {
            $owner = trim((string) ($input['owner'] ?? ''));
            $repo  = trim((string) ($input['repo'] ?? ''));

            Custom_update_github_provider::validateRepositoryInput($owner, $repo);

            return ['owner' => $owner, 'repo' => $repo];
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
            return trim(($config['owner'] ?? '') . '/' . ($config['repo'] ?? ''), '/');
        }

        return '';
    }

    /**
     * @param array $channel Channel row (type, config)
     *
     * @return Custom_update_provider_interface
     */
    public static function createProvider(array $channel, $userAgent = 'Perfex-Custom-Update')
    {
        $type   = (string) ($channel['type'] ?? '');
        $config = self::decodeConfig($channel['config'] ?? []);

        if ($type === self::TYPE_GITHUB) {
            $owner = trim((string) ($config['owner'] ?? ''));
            $repo  = trim((string) ($config['repo'] ?? ''));

            Custom_update_github_provider::validateRepositoryInput($owner, $repo);

            return new Custom_update_github_provider($owner, $repo, $userAgent);
        }

        throw new Exception('Unsupported channel type.');
    }
}
