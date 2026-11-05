<?php

defined('BASEPATH') or exit('No direct script access allowed');

use GuzzleHttp\Client;

/**
 * Update source served from a plain HTTPS base URL that exposes "update-manifest.json".
 *
 * Packages are referenced by the manifest either by "asset_name" (resolved as <base>/<asset_name>)
 * or by an absolute "url" that must stay on the same host as the base URL.
 * When a purchase code is configured it is sent as "Authorization: Bearer <code>" together with
 * the "X-Site-Url" header, only to the base URL host and never followed across redirects.
 */
class Custom_update_http_provider implements Custom_update_provider_interface
{
    public const MANIFEST_FILE   = 'update-manifest.json';
    public const MAX_URL_LENGTH  = 255;
    private const MAX_BODY_BYTES = 1048576;

    private $baseUrl;
    private $purchaseCode;
    private $userAgent;
    private $siteUrl;

    /** @var callable|null function ($url, array $headers): array{body: string, status_code: int} */
    private $httpGet;

    public function __construct($baseUrl, $purchaseCode = null, $userAgent = 'Perfex-Custom-Update', $httpGet = null, $siteUrl = '')
    {
        $this->baseUrl      = self::validateBaseUrl($baseUrl);
        $this->purchaseCode = $purchaseCode !== null && trim((string) $purchaseCode) !== '' ? trim((string) $purchaseCode) : null;
        $this->userAgent    = (string) $userAgent;
        $this->httpGet      = $httpGet;
        $this->siteUrl      = (string) $siteUrl;
    }

    /**
     * @return string Normalized base URL without trailing slash
     */
    public static function validateBaseUrl($url)
    {
        $url = trim((string) $url);

        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH) {
            throw new Exception('Server URL is required (max ' . self::MAX_URL_LENGTH . ' characters).');
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['host']) || strtolower($parts['scheme'] ?? '') !== 'https') {
            throw new Exception('Server URL must be a valid https:// URL.');
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new Exception('Server URL must not contain credentials, query string or fragment.');
        }

        if (preg_match('/[\s\x00-\x1f]/', $url)) {
            throw new Exception('Server URL contains invalid characters.');
        }

        return rtrim($url, '/');
    }

    public static function validatePurchaseCode($code)
    {
        $code = trim((string) $code);

        if ($code === '' || strlen($code) > 128 || !preg_match('/^[A-Za-z0-9._-]+$/', $code)) {
            throw new Exception('Purchase code is invalid (letters, digits, "-", "_" and "." only, max 128 characters).');
        }

        return $code;
    }

    public function fetchContext()
    {
        $response = $this->request($this->baseUrl . '/' . self::MANIFEST_FILE);
        $manifest = json_decode($response['body'], true);

        if (!is_array($manifest)) {
            throw new Exception('The server returned an invalid ' . self::MANIFEST_FILE . '.');
        }

        return ['manifest' => $manifest];
    }

    public function getLatestVersionHint(array $context)
    {
        $manifest = $context['manifest'] ?? [];

        return isset($manifest['latest_version']) ? (string) $manifest['latest_version'] : null;
    }

    public function findAssetUrlByName(array $context, $assetName)
    {
        $assetName = trim((string) $assetName);

        if ($assetName === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $assetName)) {
            return '';
        }

        return $this->baseUrl . '/' . $assetName;
    }

    public function findCorePackageInLatest(array $context, $currentVersion, $latestVersion)
    {
        return [];
    }

    public function findCorePackageInHistory(array $context, $currentVersion, $latestVersion)
    {
        return [];
    }

    public function resolveDependencyPackage(array $dependency, $currentVersion, $latestVersion)
    {
        return [];
    }

    public function findModulePackageInLatest(array $context, $currentModuleVersion)
    {
        return [];
    }

    public function findModulePackageInHistory(array $context, $currentModuleVersion)
    {
        return [];
    }

    public function describe(array $context, array $resolution, $currentVersion, $currentModuleVersion)
    {
        $html  = '<div class="alert alert-info">';
        $html .= '<p class="bold mbot10">Server: ' . html_escape($this->baseUrl) . '</p>';
        $html .= '<p class="mbot5"><strong>Current core version:</strong> ' . html_escape(wordwrap((string) $currentVersion, 1, '.', true)) . '</p>';

        if (is_string($currentModuleVersion) && trim($currentModuleVersion) !== '') {
            $html .= '<p class="mbot5"><strong>Current custom_update version:</strong> ' . html_escape($currentModuleVersion) . '</p>';
        }

        if (!empty($resolution['module_latest_version']) && is_string($resolution['module_latest_version'])) {
            $html .= '<p class="mbot5"><strong>Latest custom_update version:</strong> ' . html_escape($resolution['module_latest_version']) . '</p>';
        }

        $html .= '</div>';

        if (!empty($resolution['package'])) {
            $packageName = isset($resolution['package']['name']) ? (string) $resolution['package']['name'] : basename(parse_url($resolution['package']['download_url'], PHP_URL_PATH));
            $targetLabel = ($resolution['target'] ?? '') === 'module' ? 'custom_update module' : 'core';
            $html       .= '<div class="alert alert-success mtop10"><strong>Compatible ' . html_escape($targetLabel) . ' package:</strong> ' . html_escape($packageName) . '</div>';
        } elseif (!empty($resolution['update_available'])) {
            $html .= '<div class="alert alert-warning mtop10">A newer version exists, but the server manifest lists no compatible package for your current version.</div>';
        }

        if (isset($resolution['manifest']['additional_data']) && is_string($resolution['manifest']['additional_data']) && trim($resolution['manifest']['additional_data']) !== '') {
            $html .= '<div class="alert alert-info mtop10">' . nl2br(html_escape($resolution['manifest']['additional_data'])) . '</div>';
        }

        return $html;
    }

    public function download($url, $zipFile)
    {
        $this->assertSameHost($url);

        $headers = ['Accept' => 'application/octet-stream', 'User-Agent' => $this->userAgent];

        foreach ($this->authHeaders() as $name => $value) {
            $headers[$name] = $value;
        }

        $client = new Client([
            'verify'          => true,
            'allow_redirects' => ['max' => 5, 'protocols' => ['https']],
            'sink'            => $zipFile,
            'timeout'         => 300,
            'headers'         => $headers,
        ]);

        try {
            $client->request('GET', $url);
        } catch (Exception $e) {
            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }

            $code = method_exists($e, 'getCode') ? (int) $e->getCode() : 0;
            if ($code === 401 || $code === 403) {
                throw new Exception('The server rejected the request (HTTP ' . $code . '). Check the purchase code.');
            }

            throw new Exception('Unable to download package: ' . $e->getMessage());
        }

        if (!file_exists($zipFile) || filesize($zipFile) === 0) {
            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }
            throw new Exception('Downloaded package is empty.');
        }
    }

    private function authHeaders()
    {
        if ($this->purchaseCode === null) {
            return [];
        }

        $headers = ['Authorization' => 'Bearer ' . $this->purchaseCode];

        if ($this->siteUrl !== '') {
            $headers['X-Site-Url'] = $this->siteUrl;
        }

        return $headers;
    }

    private function assertSameHost($url)
    {
        $target = parse_url((string) $url);
        $base   = parse_url($this->baseUrl);

        if (
            $target === false
            || strtolower($target['scheme'] ?? '') !== 'https'
            || strtolower($target['host'] ?? '') !== strtolower($base['host'])
            || (int) ($target['port'] ?? 443) !== (int) ($base['port'] ?? 443)
        ) {
            throw new Exception('Package download URL must be an https URL on the configured server.');
        }
    }

    private function request($url)
    {
        $headers = $this->authHeaders();

        if (is_callable($this->httpGet)) {
            $response = call_user_func($this->httpGet, $url, $headers);
        } else {
            $response = $this->curlGet($url, $headers);
        }

        $code = (int) $response['status_code'];

        if ($code === 401 || $code === 403) {
            throw new Exception('The server rejected the request (HTTP ' . $code . '). Check the purchase code.');
        }

        if ($code >= 400) {
            throw new Exception('The server returned HTTP ' . $code . '.');
        }

        if (strlen($response['body']) > self::MAX_BODY_BYTES) {
            throw new Exception('The server response is too large.');
        }

        return $response;
    }

    private function curlGet($url, array $headers)
    {
        $httpHeaders = ['Accept: application/json'];

        foreach ($headers as $name => $value) {
            $httpHeaders[] = $name . ': ' . $value;
        }

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_URL            => $url,
            CURLOPT_HTTPHEADER     => $httpHeaders,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if ($body === false) {
            $message = curl_error($curl);
            $errno   = curl_errno($curl);
            curl_close($curl);
            throw new Exception('Server request failed: ' . $message . ' (code ' . $errno . ').');
        }

        curl_close($curl);

        return ['body' => $body, 'status_code' => $code];
    }
}
