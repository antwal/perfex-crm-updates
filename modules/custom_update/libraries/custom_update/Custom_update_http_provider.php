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

    public function __construct($baseUrl, $purchaseCode = null, $userAgent = Custom_update_provider_interface::USER_AGENT_NAME, $httpGet = null, $siteUrl = '')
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
            throw new Custom_update_exception('custom_update_err_server_url_required', 'Server URL is required (max %s characters).', [self::MAX_URL_LENGTH]);
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['host']) || strtolower($parts['scheme'] ?? '') !== 'https') {
            throw new Custom_update_exception('custom_update_err_server_url_not_https', 'Server URL must be a valid https:// URL.');
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new Custom_update_exception('custom_update_err_server_url_parts', 'Server URL must not contain credentials, query string or fragment.');
        }

        if (preg_match('/[\s\x00-\x1f]/', $url)) {
            throw new Custom_update_exception('custom_update_err_server_url_characters', 'Server URL contains invalid characters.');
        }

        return rtrim($url, '/');
    }

    public static function validatePurchaseCode($code)
    {
        $code = trim((string) $code);

        if ($code === '' || strlen($code) > 128 || !preg_match('/^[A-Za-z0-9._-]+$/', $code)) {
            throw new Custom_update_exception('custom_update_err_purchase_code_invalid', 'Purchase code is invalid (letters, digits, "-", "_" and "." only, max 128 characters).');
        }

        return $code;
    }

    public function fetchContext()
    {
        $response = $this->request($this->baseUrl . '/' . self::MANIFEST_FILE);
        $manifest = json_decode($response['body'], true);

        // The manifest must be a JSON object; lists and scalars are rejected.
        if (!is_array($manifest) || !(json_decode($response['body']) instanceof stdClass)) {
            throw new Custom_update_exception('custom_update_err_server_manifest_invalid', 'The server returned an invalid %s.', [self::MANIFEST_FILE]);
        }

        return ['manifest' => $manifest];
    }

    public function findAssetUrlByName(array $context, $assetName)
    {
        $assetName = trim((string) $assetName);

        if ($assetName === '' || !preg_match('/^[A-Za-z0-9._-]+$/', $assetName)) {
            return '';
        }

        return $this->baseUrl . '/' . $assetName;
    }

    public function resolveManifestDownloadUrl(array $context, $assetName, $downloadUrl)
    {
        $downloadUrl = trim((string) $downloadUrl);

        if ($downloadUrl !== '') {
            $this->validateDownloadUrl($downloadUrl);

            return $downloadUrl;
        }

        $assetUrl = $this->findAssetUrlByName($context, $assetName);
        if ($assetUrl !== '') {
            $this->validateDownloadUrl($assetUrl);
        }

        return $assetUrl;
    }

    public function fetchHistoryContexts(array $context)
    {
        return [];
    }

    public function download($url, $zipFile)
    {
        $this->validateDownloadUrl($url);

        $headers = ['Accept' => 'application/octet-stream', 'User-Agent' => $this->userAgent];

        foreach ($this->authHeaders() as $name => $value) {
            $headers[$name] = $value;
        }

        $client = new Client([
            'verify'          => true,
            'allow_redirects' => [
                'max'       => 5,
                'protocols' => ['https'],
                'on_redirect' => function ($request, $response, $uri) {
                    $this->validateDownloadUrl((string) $uri);
                },
            ],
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
                throw new Custom_update_exception('custom_update_err_server_rejected', 'The server rejected the request (HTTP %s). Check the purchase code.', [$code]);
            }

            throw new Custom_update_exception('custom_update_err_download_failed', 'Unable to download package: %s', [$e]);
        }

        if (!file_exists($zipFile) || filesize($zipFile) === 0) {
            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }
            throw new Custom_update_exception('custom_update_err_package_empty', 'Downloaded package is empty.');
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

    public function validateDownloadUrl($url)
    {
        $target = parse_url((string) $url);
        $base   = parse_url($this->baseUrl);

        if (
            $target === false
            || filter_var((string) $url, FILTER_VALIDATE_URL) === false
            || strtolower($target['scheme'] ?? '') !== 'https'
            || strtolower($target['host'] ?? '') !== strtolower($base['host'])
            || (int) ($target['port'] ?? 443) !== (int) ($base['port'] ?? 443)
            || isset($target['user'])
            || isset($target['pass'])
        ) {
            throw new Custom_update_exception('custom_update_err_download_url_not_server', 'Package download URL must be an https URL on the configured server.');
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
            throw new Custom_update_exception('custom_update_err_server_rejected', 'The server rejected the request (HTTP %s). Check the purchase code.', [$code]);
        }

        if ($code >= 400) {
            throw new Custom_update_exception('custom_update_err_server_http', 'The server returned HTTP %s.', [$code]);
        }

        if (strlen($response['body']) > self::MAX_BODY_BYTES) {
            throw new Custom_update_exception('custom_update_err_server_response_too_large', 'The server response is too large.');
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
            throw new Custom_update_exception('custom_update_err_server_request_failed', 'Server request failed: %1$s (code %2$s).', [$message, $errno]);
        }

        curl_close($curl);

        return ['body' => $body, 'status_code' => $code];
    }
}
