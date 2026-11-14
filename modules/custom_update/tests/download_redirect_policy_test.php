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

    $httpProvider = new \Custom_update_http_provider('https://updates.example.com', null, 'test');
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
    if (file_exists($httpRedirect['file'])) {
        unlink($httpRedirect['file']);
    }

    echo "Download redirect policy checks passed.\n";
}
