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

function resolve_entries($provider, array $release, array $entries)
{
    return (new Custom_update_resolver($provider))->resolve(
        ['latest_release' => $release, 'manifest' => ['module_packages' => $entries]],
        ['custom_update' => '0.8.9']
    );
}

$entry = ['module' => 'custom_update', 'from_version' => '0.8.9', 'to_version' => '0.9.0'];

$external = resolve_entries($provider, ['assets' => []], [$entry + ['url' => 'https://pub-abc123.r2.dev:8443/package.zip?signature=abc']]);
expect_policy(
    ($external['offers'][0]['download_url'] ?? '') === 'https://pub-abc123.r2.dev:8443/package.zip?signature=abc',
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

$package = resolve_entries($github, $release, [$entry + ['asset_name' => 'custom_update-0.9.0.zip', 'url' => 'https://evil.example/override.zip']]);
expect_policy(
    ($package['offers'][0]['download_url'] ?? '') === 'https://github.com/owner/repo/releases/download/v1/custom_update-0.9.0.zip',
    'GitHub release assets must take precedence over a direct URL when the asset exists.'
);

$fallback = resolve_entries($github, ['assets' => []], [$entry + ['asset_name' => 'missing.zip', 'url' => 'https://github.com/owner/repo/fallback.zip?token=abc']]);
expect_policy(
    ($fallback['offers'][0]['download_url'] ?? '') === 'https://github.com/owner/repo/fallback.zip?token=abc',
    'A validated direct URL must be used when the named GitHub asset is absent.'
);

$missing = resolve_entries($github, ['assets' => []], [$entry + ['asset_name' => 'missing.zip']]);
expect_policy(
    $missing['offers'] === [] && array_column($missing['skipped'], 'reason') === ['download_source'],
    'A named asset missing from the release without a direct URL must be reported as having no download source.'
);

$rejected = resolve_entries($github, [], [$entry + ['url' => 'https://evil.example/module.zip']]);
expect_policy(
    $rejected['offers'] === [] && array_column($rejected['skipped'], 'reason') === ['download_url_policy'],
    'Direct package URLs must be validated during resolution and discard only their entry.'
);

$isolated = resolve_entries($github, $release, [
    ['module' => 'custom_update', 'from_version' => '0.8.9', 'to_version' => '0.9.1', 'url' => 'https://evil.example/module.zip'],
    $entry + ['asset_name' => 'custom_update-0.9.0.zip'],
]);
expect_policy(
    count($isolated['offers']) === 1 && $isolated['offers'][0]['to_version'] === '0.9.0',
    'A rejected URL must not hide the other valid packages of the channel (B17).'
);

echo "Download URL policy checks passed.\n";
