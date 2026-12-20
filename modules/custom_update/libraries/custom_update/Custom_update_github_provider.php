<?php

defined('BASEPATH') or exit('No direct script access allowed');

use GuzzleHttp\Client;

/**
 * GitHub Releases update source.
 */
class Custom_update_github_provider implements Custom_update_provider_interface
{
    private const GITHUB_API_BASE          = 'https://api.github.com';
    private const GITHUB_RELEASES_PER_PAGE = 4;
    private const MAX_HISTORY_PAGES        = 5;
    public const MANIFEST_FILE             = 'update-manifest.json';

    public const DEFAULT_DOWNLOAD_HOSTS = [
        'github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
    ];

    private $owner;
    private $repo;
    private $userAgent;
    private $allowedDownloadHosts;
    private $manifestCache = [];

    /** @var callable|null function ($url): array{body: string, status_code: int} */
    private $httpGet;

    public function __construct($owner, $repo, $userAgent = Custom_update_provider_interface::USER_AGENT_NAME, $httpGet = null, $allowedDownloadHosts = [])
    {
        $this->owner                = (string) $owner;
        $this->repo                 = (string) $repo;
        $this->userAgent            = (string) $userAgent;
        $this->httpGet              = $httpGet;
        $this->allowedDownloadHosts = self::normalizeAllowedDownloadHosts($allowedDownloadHosts);
    }

    public static function validateRepositoryInput($owner, $repo)
    {
        if ($owner === '' || $repo === '') {
            throw new Custom_update_exception('custom_update_err_github_repository_required', 'GitHub owner and repository are required.');
        }

        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $owner)) {
            throw new Custom_update_exception('custom_update_err_github_owner_invalid', 'GitHub owner contains invalid characters.');
        }

        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $repo)) {
            throw new Custom_update_exception('custom_update_err_github_repository_invalid', 'GitHub repository contains invalid characters.');
        }
    }

    public static function normalizeAllowedDownloadHosts($hosts)
    {
        $values = is_array($hosts) ? $hosts : preg_split('/[,\r\n]+/', (string) $hosts);
        $normalized = self::DEFAULT_DOWNLOAD_HOSTS;

        foreach ($values as $value) {
            if (!is_string($value) && !is_numeric($value)) {
                throw new Custom_update_exception('custom_update_err_download_hosts_invalid', 'Allowed download hosts must be host names, optionally followed by a port.');
            }

            $value = strtolower(trim((string) $value));
            if ($value === '') {
                continue;
            }

            $host = $value;
            $port = null;
            if (preg_match('/^(.+):([0-9]+)$/', $value, $matches)) {
                $host = $matches[1];
                $port = (int) $matches[2];
                if ($port < 1 || $port > 65535) {
                    throw new Custom_update_exception('custom_update_err_download_host_port_invalid', 'Allowed download host port is invalid.');
                }
            }

            $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
            if (strlen($host) > 253 || !preg_match('/^' . $label . '(?:\.' . $label . ')*$/', $host)) {
                throw new Custom_update_exception('custom_update_err_download_host_wildcard', 'Allowed download host is invalid: use exact host names without wildcards.');
            }

            $entry = $host . ($port === null ? '' : ':' . $port);
            if (!in_array($entry, $normalized, true)) {
                $normalized[] = $entry;
            }
        }

        return $normalized;
    }

    public function fetchContext()
    {
        $latestRelease = $this->requestLatestRelease();
        $releaseList   = $this->requestReleaseList(self::GITHUB_RELEASES_PER_PAGE, 1);
        $manifest      = $this->fetchReleaseManifest($latestRelease);

        if ($manifest === null) {
            throw new Custom_update_exception('custom_update_err_github_manifest_missing', 'The latest release does not include %s.', [self::MANIFEST_FILE]);
        }

        return [
            'latest_release' => $latestRelease,
            'release_list'   => $releaseList,
            'manifest'       => $manifest,
        ];
    }

    public function fetchHistoryContexts(array $context)
    {
        $releases = $context['release_list'] ?? [];
        $page     = 1;

        do {
            foreach ($releases as $release) {
                if ($this->isSkippableRelease($release, $context)) {
                    continue;
                }

                try {
                    $manifest = $this->fetchReleaseManifest($release);
                } catch (Exception $e) {
                    // An unreadable manifest in an older release only skips that release.
                    continue;
                }

                if ($manifest !== null) {
                    yield ['latest_release' => $release, 'manifest' => $manifest];
                }
            }

            if (count($releases) < self::GITHUB_RELEASES_PER_PAGE || $page >= self::MAX_HISTORY_PAGES) {
                break;
            }

            $releases = $this->requestReleaseList(self::GITHUB_RELEASES_PER_PAGE, ++$page);
        } while (!empty($releases));
    }

    private function isSkippableRelease($release, array $context)
    {
        if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
            return true;
        }

        return isset($release['tag_name'], $context['latest_release']['tag_name'])
            && $release['tag_name'] === $context['latest_release']['tag_name'];
    }

    public function findAssetUrlByName(array $context, $assetName)
    {
        return $this->findAssetDownloadUrlByName($context['latest_release'] ?? null, $assetName);
    }

    public function resolveManifestDownloadUrl(array $context, $assetName, $downloadUrl)
    {
        $assetName = trim((string) $assetName);
        $downloadUrl = trim((string) $downloadUrl);

        if ($assetName !== '') {
            $assetUrl = $this->findAssetUrlByName($context, $assetName);
            if ($assetUrl !== '') {
                $this->validateDownloadUrl($assetUrl);

                return $assetUrl;
            }
        }

        if ($downloadUrl !== '') {
            $this->validateDownloadUrl($downloadUrl);

            return $downloadUrl;
        }

        return '';
    }

    public function validateDownloadUrl($url)
    {
        $url = (string) $url;
        $parts = parse_url($url);

        if (
            $parts === false
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new Custom_update_exception('custom_update_err_download_url_not_https', 'Package download URL must be an https URL without credentials.');
        }

        $host = strtolower($parts['host']);
        if (isset($parts['port'])) {
            $port = (int) $parts['port'];
            if ($port < 1 || $port > 65535) {
                throw new Custom_update_exception('custom_update_err_download_url_port_invalid', 'Package download URL port is invalid.');
            }
            $host .= ':' . $port;
        }

        if (!in_array($host, $this->allowedDownloadHosts, true)) {
            throw new Custom_update_exception('custom_update_err_download_host_not_allowed', 'Package download host is not allowed for this channel.');
        }
    }

    public function download($url, $zipFile)
    {
        $this->validateDownloadUrl($url);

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
            'headers'         => [
                'Accept' => 'application/octet-stream',
                'User-Agent' => $this->userAgent,
            ],
        ]);

        try {
            $client->request('GET', $url);
        } catch (Exception $e) {
            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }

            throw new Custom_update_exception('custom_update_err_github_download_failed', 'Unable to download GitHub package: %s', [$e]);
        }

        if (!file_exists($zipFile) || filesize($zipFile) === 0) {
            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }
            throw new Custom_update_exception('custom_update_err_package_empty', 'Downloaded package is empty.');
        }
    }

    /**
     * The GitHub API base URL. A test server can be targeted by defining
     * CUSTOM_UPDATE_GITHUB_API_BASE in the CRM configuration file (not configurable from the UI).
     */
    private function apiBase()
    {
        if (defined('CUSTOM_UPDATE_GITHUB_API_BASE') && preg_match('#^https?://[^\s/]+(/[^\s]*)?$#', (string) CUSTOM_UPDATE_GITHUB_API_BASE)) {
            return rtrim((string) CUSTOM_UPDATE_GITHUB_API_BASE, '/');
        }

        return self::GITHUB_API_BASE;
    }

    private function repoApiUrl()
    {
        return $this->apiBase() . '/repos/' . rawurlencode($this->owner) . '/' . rawurlencode($this->repo);
    }

    private function requestLatestRelease()
    {
        $payload = $this->requestJson($this->repoApiUrl() . '/releases/latest');

        if (!is_array($payload) || !isset($payload['tag_name'])) {
            throw new Custom_update_exception('custom_update_err_github_latest_invalid', 'Invalid GitHub latest release response.');
        }

        return $payload;
    }

    private function requestReleaseList($perPage, $page)
    {
        $payload = $this->requestJson($this->repoApiUrl() . '/releases?per_page=' . (int) $perPage . '&page=' . (int) $page);

        if (!is_array($payload)) {
            throw new Custom_update_exception('custom_update_err_github_releases_invalid', 'Invalid GitHub releases list response.');
        }

        return $payload;
    }

    private function requestJson($url)
    {
        $response = $this->requestHttpResponse($url);
        $decoded  = json_decode($response['body'], true);

        if (!is_array($decoded)) {
            throw new Custom_update_exception('custom_update_err_github_json_invalid', 'GitHub API returned invalid JSON.');
        }

        return $decoded;
    }

    private function requestHttpResponse($url)
    {
        if (is_callable($this->httpGet)) {
            return call_user_func($this->httpGet, $url);
        }

        $curl = curl_init();
        if (!defined('CURLOPT_REDIR_PROTOCOLS') || !defined('CURLPROTO_HTTPS')) {
            curl_close($curl);
            throw new Custom_update_exception('custom_update_err_curl_redirects_unsupported', 'cURL does not support HTTPS-only GitHub redirects.');
        }

        $configured = curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_URL            => $url,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
            ],
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        ]);

        if (!$configured) {
            $message = curl_error($curl);
            curl_close($curl);
            throw new Custom_update_exception('custom_update_err_curl_redirects_failed', 'Unable to configure HTTPS-only GitHub redirects: %s', [$message]);
        }

        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if ($body === false) {
            $message = curl_error($curl);
            $errno   = curl_errno($curl);
            curl_close($curl);
            throw new Custom_update_exception('custom_update_err_github_request_failed', 'GitHub API request failed: %1$s (code %2$s).', [$message, $errno]);
        }

        curl_close($curl);

        if ($code >= 400) {
            $error  = new Custom_update_exception('custom_update_err_github_http', 'GitHub API returned HTTP %s.', [$code]);
            $parsed = json_decode($body, true);
            if (is_array($parsed) && isset($parsed['message']) && is_string($parsed['message'])) {
                $error = new Custom_update_exception('custom_update_err_github_api', 'GitHub API error: %1$s (HTTP %2$s).', [$parsed['message'], $code]);
            }

            if ($code === 403 || $code === 429) {
                $error = new Custom_update_exception('custom_update_err_github_rate_limit', '%s Rate limit may have been reached.', [$error]);
            }

            throw $error;
        }

        return ['body' => $body, 'status_code' => $code];
    }

    /**
     * @return array|null The decoded update-manifest.json asset of the release, or null when it has none
     *
     * @throws Exception When the manifest cannot be downloaded or is not a JSON object
     */
    private function fetchReleaseManifest($release)
    {
        if (!is_array($release) || !isset($release['assets']) || !is_array($release['assets'])) {
            return null;
        }

        $manifestAssetUrl = '';

        foreach ($release['assets'] as $asset) {
            if (is_array($asset) && isset($asset['name'], $asset['browser_download_url']) && (string) $asset['name'] === self::MANIFEST_FILE) {
                $manifestAssetUrl = (string) $asset['browser_download_url'];
                break;
            }
        }

        if ($manifestAssetUrl === '') {
            return null;
        }

        if (isset($this->manifestCache[$manifestAssetUrl])) {
            return $this->manifestCache[$manifestAssetUrl];
        }

        $manifestResponse = $this->requestHttpResponse($manifestAssetUrl);
        $manifest         = json_decode($manifestResponse['body'], true);

        if (!is_array($manifest) || !(json_decode($manifestResponse['body']) instanceof stdClass)) {
            throw new Custom_update_exception('custom_update_err_github_manifest_not_object', 'The release %s is not a valid JSON object.', [self::MANIFEST_FILE]);
        }

        return $this->manifestCache[$manifestAssetUrl] = $manifest;
    }

    private function findAssetDownloadUrlByName($release, $assetName)
    {
        if (!is_array($release) || !isset($release['assets']) || !is_array($release['assets'])) {
            return '';
        }

        foreach ($release['assets'] as $asset) {
            if (!is_array($asset) || !isset($asset['name'], $asset['browser_download_url'])) {
                continue;
            }

            if ((string) $asset['name'] === $assetName) {
                return (string) $asset['browser_download_url'];
            }
        }

        return '';
    }
}
