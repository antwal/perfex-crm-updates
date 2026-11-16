<?php

namespace GuzzleHttp {
    class Client
    {
        public static $options = [];
        public static $redirectUrl = '';

        public function __construct(array $options)
        {
            self::$options = $options;
        }

        public function request($method, $url)
        {
            $redirect = self::$options['allow_redirects']['on_redirect'];
            $redirect(null, null, self::$redirectUrl);
            file_put_contents(self::$options['sink'], 'zip');
        }
    }
}

namespace {
    define('BASEPATH', __DIR__);
    require_once dirname(__DIR__) . '/libraries/custom_update/bootstrap.php';

    function check_redirect_policy($condition, $message)
    {
        if (!$condition) {
            throw new \Exception($message);
        }
    }

    function download_with_redirect($provider, $url, $redirectUrl)
    {
        \GuzzleHttp\Client::$redirectUrl = $redirectUrl;
        $file = tempnam(sys_get_temp_dir(), 'custom-update-redirect-');

        try {
            $provider->download($url, $file);

            return ['file' => $file, 'error' => null];
        } catch (\Exception $e) {
            return ['file' => $file, 'error' => $e];
        }
    }

    $provider = new \Custom_update_github_provider(
        'owner',
        'repo',
        'test',
        null,
        'all',
        ['cdn.example.com']
    );

    $allowed = download_with_redirect(
        $provider,
        'https://github.com/owner/repo/package.zip',
        'https://cdn.example.com/object?signature=abc'
    );
    check_redirect_policy(
        $allowed['error'] === null && file_get_contents($allowed['file']) === 'zip',
        'An HTTPS redirect to an allowlisted host should be accepted.'
    );
    check_redirect_policy(
        \GuzzleHttp\Client::$options['allow_redirects']['max'] === 5
            && \GuzzleHttp\Client::$options['allow_redirects']['protocols'] === ['https'],
        'GitHub downloads must limit redirects to five HTTPS hops.'
    );
    unlink($allowed['file']);
    check_redirect_policy(
        (\GuzzleHttp\Client::$options['headers']['User-Agent'] ?? '') === 'test',
        'GitHub downloads must preserve the explicitly configured User-Agent.'
    );

    $blocked = download_with_redirect(
        $provider,
        'https://github.com/owner/repo/package.zip',
        'https://evil.example/package.zip'
    );
    check_redirect_policy($blocked['error'] instanceof \Exception, 'A redirect to a non-allowlisted host should be rejected.');
    check_redirect_policy(!file_exists($blocked['file']), 'A rejected redirect must not leave a package file behind.');
    if (file_exists($blocked['file'])) {
        unlink($blocked['file']);
    }

    $httpSchemeRedirect = download_with_redirect(
        $provider,
        'https://github.com/owner/repo/package.zip',
        'http://cdn.example.com/object.zip'
    );
    check_redirect_policy(
        $httpSchemeRedirect['error'] instanceof \Exception,
        'A redirect to plain HTTP must be rejected.'
    );
    if (file_exists($httpSchemeRedirect['file'])) {
        unlink($httpSchemeRedirect['file']);
    }

    $httpProvider = new \Custom_update_http_provider('https://updates.example.com', null, 'test', null, 'https://private-crm.example/');
    $httpRedirect = download_with_redirect(
        $httpProvider,
        'https://updates.example.com/package.zip',
        'https://evil.example/package.zip'
    );
    check_redirect_policy(
        $httpRedirect['error'] instanceof \Exception,
        'An HTTPS server channel must reject redirects to a different host.'
    );
    check_redirect_policy(
        \GuzzleHttp\Client::$options['allow_redirects']['max'] === 5
            && \GuzzleHttp\Client::$options['allow_redirects']['protocols'] === ['https'],
        'HTTPS server downloads must also limit redirects to five HTTPS hops.'
    );
    check_redirect_policy(
        (\GuzzleHttp\Client::$options['headers']['User-Agent'] ?? '') === 'test'
            && !isset(\GuzzleHttp\Client::$options['headers']['Authorization'])
            && !isset(\GuzzleHttp\Client::$options['headers']['X-Site-Url']),
        'Public downloads must preserve User-Agent without forwarding credentials or site URL.'
    );
    if (file_exists($httpRedirect['file'])) {
        unlink($httpRedirect['file']);
    }

    $defaults = [
        new \Custom_update_github_provider('owner', 'repo'),
        new \Custom_update_http_provider('https://github.com'),
        \Custom_update_channel_factory::createProvider(['type' => 'github', 'config' => ['owner' => 'owner', 'repo' => 'repo']]),
        \Custom_update_channel_factory::createProvider(['type' => 'http', 'config' => ['url' => 'https://github.com']]),
    ];
    foreach ($defaults as $defaultProvider) {
        $download = download_with_redirect($defaultProvider, 'https://github.com/package.zip', 'https://github.com/object.zip');
        try {
            check_redirect_policy($download['error'] === null, 'A default provider must download without changing its optional parameters.');
            check_redirect_policy(
                (\GuzzleHttp\Client::$options['headers']['User-Agent'] ?? '') === 'Custom-Update-Channel',
                'Factory and provider defaults must send the shared User-Agent name without a static version.'
            );
        } finally {
            if (file_exists($download['file'])) {
                unlink($download['file']);
            }
        }
    }

    $licenseProvider = new \Custom_update_http_provider('https://github.com', 'synthetic-code', 'explicit-agent', null, 'https://private-crm.example/');
    $licenseDownload = download_with_redirect($licenseProvider, 'https://github.com/package.zip', 'https://github.com/object.zip');
    try {
        check_redirect_policy($licenseDownload['error'] === null, 'Synthetic purchase-code download should succeed.');
        check_redirect_policy(
            \GuzzleHttp\Client::$options['headers']['User-Agent'] === 'explicit-agent'
                && \GuzzleHttp\Client::$options['headers']['Authorization'] === 'Bearer synthetic-code'
                && \GuzzleHttp\Client::$options['headers']['X-Site-Url'] === 'https://private-crm.example/',
            'Purchase-code downloads must preserve the separate site and authorization headers.'
        );
    } finally {
        if (file_exists($licenseDownload['file'])) {
            unlink($licenseDownload['file']);
        }
    }

    echo "Download redirect policy checks passed.\n";
}
