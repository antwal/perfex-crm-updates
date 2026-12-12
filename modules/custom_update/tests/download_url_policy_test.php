<?php

define('BASEPATH', __DIR__);

function expect_policy($condition, $message)
{
    if (!$condition) {
        throw new Exception($message);
    }
}

function expect_rejected_url(callable $callback, $message)
{
    try {
        $callback();
    } catch (Exception $e) {
        return;
    }

    throw new Exception($message);
}

require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

$channel = Custom_update_channel_factory::normalizeInput([
    'name'                   => 'R2 updates',
    'type'                   => 'github',
    'owner'                  => 'owner',
    'repo'                   => 'repo',
    'allowed_download_hosts' => "Pub-abc123.r2.dev:8443,\nCDN.Example.com",
]);

expect_policy(
    $channel['config']['allowed_download_hosts'] === [
        'github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
        'pub-abc123.r2.dev:8443',
        'cdn.example.com',
    ],
    'GitHub channel hosts must be normalized, unique, and include the defaults.'
);

$provider = Custom_update_channel_factory::createProvider([
    'type'   => 'github',
    'config' => json_encode($channel['config']),
]);

$defaultProvider = new Custom_update_github_provider('owner', 'repo', 'test');
$defaultProvider->validateDownloadUrl('https://release-assets.githubusercontent.com/download/package.zip');

$provider->validateDownloadUrl('https://GITHUB.COM/owner/repo/package.zip?token=abc');
$provider->validateDownloadUrl('https://pub-abc123.r2.dev:8443/package.zip?signature=abc');

expect_rejected_url(
    function () use ($provider) {
        $provider->validateDownloadUrl('http://github.com/package.zip');
    },
    'HTTP package URLs must be rejected.'
);
expect_rejected_url(
    function () use ($provider) {
        $provider->validateDownloadUrl('https://evil.example/package.zip');
    },
    'Unlisted download hosts must be rejected.'
);
expect_rejected_url(
    function () use ($provider) {
        $provider->validateDownloadUrl('https://user:pass@github.com/package.zip');
    },
    'Download URL credentials must be rejected.'
);
expect_rejected_url(
    function () use ($provider) {
        $provider->validateDownloadUrl('https://pub-abc123.r2.dev:443/package.zip');
    },
    'Explicit ports must be listed as host:port.'
);
expect_rejected_url(
    function () use ($provider) {
        $provider->validateDownloadUrl('https://pub-abc123.r2.dev:9443/package.zip');
    },
    'Unlisted ports must be rejected.'
);

$portChannel = Custom_update_channel_factory::normalizeInput([
    'name'                   => 'Explicit HTTPS port',
    'type'                   => 'github',
    'owner'                  => 'owner',
    'repo'                   => 'repo',
    'allowed_download_hosts' => 'example.com:443',
]);
$portProvider = Custom_update_channel_factory::createProvider([
    'type'   => 'github',
    'config' => json_encode($portChannel['config']),
]);
$portProvider->validateDownloadUrl('https://example.com:443/package.zip');

$externalResolver = new Custom_update_resolver($provider);
$externalPackage = $externalResolver->findModulePackageFromManifest(
    ['latest_release' => ['assets' => []]],
    [
        'module_latest_version' => '0.9.0',
        'module_packages' => [[
            'from_version' => '0.8.9',
            'to_version'   => '0.9.0',
            'url'          => 'https://pub-abc123.r2.dev:8443/package.zip?signature=abc',
        ]],
    ],
    'custom_update',
    89
);
expect_policy(
    $externalPackage['download_url'] === 'https://pub-abc123.r2.dev:8443/package.zip?signature=abc',
    'An exact allowlisted external host and signed query string must be accepted.'
);

expect_rejected_url(
    function () use ($portChannel) {
        Custom_update_channel_factory::normalizeInput([
            'name'                   => 'Wildcard',
            'type'                   => 'github',
            'owner'                  => 'owner',
            'repo'                   => 'repo',
            'allowed_download_hosts' => '*.example.com',
        ]);
    },
    'Wildcard hosts must be rejected.'
);

$github = new Custom_update_github_provider('owner', 'repo', 'test');
$release = [
    'assets' => [[
        'name'                 => 'custom_update-0.9.0.zip',
        'browser_download_url' => 'https://github.com/owner/repo/releases/download/v1/custom_update-0.9.0.zip',
    ]],
];
$resolver = new Custom_update_resolver($github);
$package = $resolver->findModulePackageFromManifest(
    ['latest_release' => $release],
    [
        'module_latest_version' => '0.9.0',
        'module_packages' => [[
            'from_version' => '0.8.9',
            'to_version'   => '0.9.0',
            'asset_name'   => 'custom_update-0.9.0.zip',
            'url'          => 'https://evil.example/override.zip',
        ]],
    ],
    'custom_update',
    89
);
expect_policy(
    $package['download_url'] === 'https://github.com/owner/repo/releases/download/v1/custom_update-0.9.0.zip',
    'GitHub release assets must take precedence over a direct URL when the asset exists.'
);

$fallback = $resolver->findModulePackageFromManifest(
    ['latest_release' => ['assets' => []]],
    [
        'module_latest_version' => '0.9.0',
        'module_packages' => [[
            'from_version' => '0.8.9',
            'to_version'   => '0.9.0',
            'asset_name'   => 'missing.zip',
            'url'          => 'https://github.com/owner/repo/fallback.zip?token=abc',
        ]],
    ],
    'custom_update',
    89
);
expect_policy(
    $fallback['download_url'] === 'https://github.com/owner/repo/fallback.zip?token=abc',
    'A validated direct URL must be used when the named GitHub asset is absent.'
);

expect_rejected_url(
    function () use ($resolver) {
        $resolver->findModulePackageFromManifest(
            ['latest_release' => []],
            [
                'module_latest_version' => '0.9.0',
                'module_packages' => [[
                    'from_version' => '0.8.9',
                    'to_version'   => '0.9.0',
                    'url'          => 'https://evil.example/package.zip',
                ]],
            ],
            'custom_update',
            89
        );
    },
    'Direct package URLs must be validated during resolution.'
);

expect_rejected_url(
    function () use ($resolver) {
        $resolver->resolve(
            ['latest_release' => [], 'manifest' => [
                'module_latest_version' => '0.9.0',
                'module_packages' => [[
                    'from_version' => '0.8.9',
                    'to_version'   => '0.9.0',
                    'url'          => 'https://evil.example/module.zip',
                ]],
            ]],
            ['custom_update' => '0.8.9']
        );
    },
    'Module package URLs must be validated during resolution.'
);

echo "Download URL policy checks passed.\n";
