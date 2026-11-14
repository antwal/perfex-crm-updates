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
$externalPackage = $externalResolver->findPackageFromManifest(
    ['latest_release' => ['assets' => []]],
    [
        'core_latest_version' => 2,
        'core_packages' => [[
            'from_version' => 1,
            'to_version'   => 2,
            'url'          => 'https://pub-abc123.r2.dev:8443/package.zip?signature=abc',
        ]],
    ],
    1,
    2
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
        'name'                 => 'core.zip',
        'browser_download_url' => 'https://github.com/owner/repo/releases/download/v1/core.zip',
    ]],
];
$resolver = new Custom_update_resolver($github);
$package = $resolver->findPackageFromManifest(
    ['latest_release' => $release],
    [
        'core_latest_version' => 2,
        'core_packages' => [[
            'from_version' => 1,
            'to_version'   => 2,
            'asset_name'   => 'core.zip',
            'url'          => 'https://evil.example/override.zip',
        ]],
    ],
    1,
    2
);
expect_policy(
    $package['download_url'] === 'https://github.com/owner/repo/releases/download/v1/core.zip',
    'GitHub release assets must take precedence over a direct URL when the asset exists.'
);

$fallback = $resolver->findPackageFromManifest(
    ['latest_release' => ['assets' => []]],
    [
        'core_latest_version' => 2,
        'core_packages' => [[
            'from_version' => 1,
            'to_version'   => 2,
            'asset_name'   => 'missing.zip',
            'url'          => 'https://github.com/owner/repo/fallback.zip?token=abc',
        ]],
    ],
    1,
    2
);
expect_policy(
    $fallback['download_url'] === 'https://github.com/owner/repo/fallback.zip?token=abc',
    'A validated direct URL must be used when the named GitHub asset is absent.'
);

expect_rejected_url(
    function () use ($resolver) {
        $resolver->findPackageFromManifest(
            ['latest_release' => []],
            [
                'core_latest_version' => 2,
                'core_packages' => [[
                    'from_version' => 1,
                    'to_version'   => 2,
                    'url'          => 'https://evil.example/package.zip',
                ]],
            ],
            1,
            2
        );
    },
    'Direct package URLs must be validated during resolution.'
);

expect_rejected_url(
    function () use ($resolver) {
        $resolver->resolve(
            ['latest_release' => [], 'manifest' => [
                'latest_version' => 2,
                'depends_on' => [
                    'version' => 2,
                    'url'     => 'https://evil.example/dependency.zip',
                ],
            ]],
            1,
            '0.8.3'
        );
    },
    'depends_on.url must be validated during resolution.'
);

echo "Download URL policy checks passed.\n";
