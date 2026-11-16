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

    public const SCOPES = ['core', 'modules'];
    public const DEFAULT_DOWNLOAD_HOSTS = [
        'github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
    ];

    private $owner;
    private $repo;
    private $userAgent;
    private $scope;
    private $allowedDownloadHosts;
    private $manifestCache = [];

    /** @var callable|null function ($url): array{body: string, status_code: int} */
    private $httpGet;

    public function __construct($owner, $repo, $userAgent = Custom_update_provider_interface::USER_AGENT_NAME, $httpGet = null, $scope = 'all', $allowedDownloadHosts = [])
    {
        $this->scope                = in_array($scope, self::SCOPES, true) ? (string) $scope : 'all';
        $this->owner                = (string) $owner;
        $this->repo                 = (string) $repo;
        $this->userAgent            = (string) $userAgent;
        $this->httpGet              = $httpGet;
        $this->allowedDownloadHosts = self::normalizeAllowedDownloadHosts($allowedDownloadHosts);
    }

    public static function validateRepositoryInput($owner, $repo)
    {
        if ($owner === '' || $repo === '') {
            throw new Exception('GitHub owner and repository are required.');
        }

        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $owner)) {
            throw new Exception('GitHub owner contains invalid characters.');
        }

        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $repo)) {
            throw new Exception('GitHub repository contains invalid characters.');
        }
    }

    public static function normalizeAllowedDownloadHosts($hosts)
    {
        $values = is_array($hosts) ? $hosts : preg_split('/[,\r\n]+/', (string) $hosts);
        $normalized = self::DEFAULT_DOWNLOAD_HOSTS;

        foreach ($values as $value) {
            if (!is_string($value) && !is_numeric($value)) {
                throw new Exception('Allowed download hosts must be host names, optionally followed by a port.');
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
                    throw new Exception('Allowed download host port is invalid.');
                }
            }

            $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
            if (strlen($host) > 253 || !preg_match('/^' . $label . '(?:\.' . $label . ')*$/', $host)) {
                throw new Exception('Allowed download host is invalid: use exact host names without wildcards.');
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

        $context = [
            'latest_release' => $latestRelease,
            'release_list'   => $releaseList,
            'manifest'       => $manifest,
            'scope'          => $this->scope,
        ];

        // A release that only carries one kind of package must not hide the other kind.
        if (!empty($manifest) && $this->scope !== 'modules' && !Custom_update_resolver::manifestHasCore($manifest)) {
            $context['core_context'] = $this->findReleaseContext($context, [Custom_update_resolver::class, 'manifestHasCore']);
        }

        if (!empty($manifest) && $this->scope !== 'core' && !Custom_update_resolver::manifestHasModule($manifest)) {
            $context['module_context'] = $this->findReleaseContext($context, [Custom_update_resolver::class, 'manifestHasModule']);
        }

        return $context;
    }

    /**
     * Newest older release whose manifest satisfies the predicate, as a resolver context.
     */
    private function findReleaseContext(array $context, callable $predicate)
    {
        $releases = $context['release_list'] ?? [];
        $page     = 1;

        do {
            foreach ($releases as $release) {
                if ($this->isSkippableRelease($release, $context)) {
                    continue;
                }

                $manifest = $this->fetchReleaseManifest($release);

                if (!empty($manifest) && $predicate($manifest)) {
                    return ['latest_release' => $release, 'manifest' => $manifest];
                }
            }

            if (count($releases) < self::GITHUB_RELEASES_PER_PAGE || $page >= self::MAX_HISTORY_PAGES) {
                break;
            }

            $releases = $this->requestReleaseList(self::GITHUB_RELEASES_PER_PAGE, ++$page);
        } while (!empty($releases));

        return null;
    }

    private function isSkippableRelease($release, array $context)
    {
        if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
            return true;
        }

        return isset($release['tag_name'], $context['latest_release']['tag_name'])
            && $release['tag_name'] === $context['latest_release']['tag_name'];
    }

    public function getLatestVersionHint(array $context)
    {
        $latestRelease = $context['latest_release'] ?? null;

        if (is_array($latestRelease) && isset($latestRelease['tag_name'])) {
            return $latestRelease['tag_name'];
        }

        return null;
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
            throw new Exception('Package download URL must be an https URL without credentials.');
        }

        $host = strtolower($parts['host']);
        if (isset($parts['port'])) {
            $port = (int) $parts['port'];
            if ($port < 1 || $port > 65535) {
                throw new Exception('Package download URL port is invalid.');
            }
            $host .= ':' . $port;
        }

        if (!in_array($host, $this->allowedDownloadHosts, true)) {
            throw new Exception('Package download host is not allowed for this channel.');
        }
    }

    public function findCorePackageInLatest(array $context, $currentVersion, $latestVersion)
    {
        return $this->findPackageFromReleaseAssets($context['latest_release'] ?? null, $currentVersion, $latestVersion);
    }

    public function findCorePackageInHistory(array $context, $currentVersion, $latestVersion)
    {
        $releases = $context['release_list'] ?? [];
        $page = 1;
        $resolver = new Custom_update_resolver($this);
        do {
            foreach ($releases as $release) {
                if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
                    continue;
                }
                $isLatest = isset($release['tag_name'], $context['latest_release']['tag_name'])
                    && $release['tag_name'] === $context['latest_release']['tag_name'];
                if ($isLatest) {
                    continue;
                }
                $manifest = $this->fetchReleaseManifest($release);
                $releaseContext = ['latest_release' => $release];
                $package = $resolver->findPackageFromManifest($releaseContext, $manifest, $currentVersion, $latestVersion);
                if (!empty($package)) {
                    if (!isset($package['additional_data']) && isset($manifest['additional_data']) && is_string($manifest['additional_data'])) {
                        $package['additional_data'] = $manifest['additional_data'];
                    }
                    return $package;
                }
                if (empty($manifest)) {
                    $package = $this->findPackageFromReleaseAssets($release, $currentVersion, $latestVersion);
                    if (!empty($package)) {
                        return $package;
                    }
                }
            }
            if (count($releases) < self::GITHUB_RELEASES_PER_PAGE) {
                break;
            }
            $releases = $this->requestReleaseList(self::GITHUB_RELEASES_PER_PAGE, ++$page);
        } while (!empty($releases));

        return [];
    }

    public function resolveDependencyPackage(array $dependency, $currentVersion, $latestVersion)
    {
        if (isset($dependency['release_tag'])) {
            $release = $this->requestReleaseByTag((string) $dependency['release_tag']);

            return $this->findPackageFromReleaseAssets($release, $currentVersion, $latestVersion);
        }

        if (isset($dependency['tag'])) {
            $release = $this->requestReleaseByTag((string) $dependency['tag']);

            return $this->findPackageFromReleaseAssets($release, $currentVersion, $latestVersion);
        }

        $page    = isset($dependency['page']) ? max(1, (int) $dependency['page']) : 1;
        $perPage = isset($dependency['per_page']) ? max(1, min(100, (int) $dependency['per_page'])) : 10;

        $releaseList = $this->requestReleaseList($perPage, $page);

        return $this->findPackageFromReleaseList($releaseList, $currentVersion, $latestVersion);
    }

    public function findModulePackageInLatest(array $context, $currentModuleVersion)
    {
        return $this->findModulePackageFromReleaseAssets($context['latest_release'] ?? null, $currentModuleVersion);
    }

    public function findModulePackageInHistory(array $context, $currentModuleVersion)
    {
        $releases = $context['release_list'] ?? [];
        $page     = 1;
        $resolver = new Custom_update_resolver($this);

        do {
            foreach ($releases as $release) {
                if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
                    continue;
                }

                $manifest = $this->fetchReleaseManifest($release);
                $package  = empty($manifest)
                    ? $this->findModulePackageFromReleaseAssets($release, $currentModuleVersion)
                    : $resolver->findModulePackageFromManifest(['latest_release' => $release], $manifest, $currentModuleVersion);

                if (!empty($package)) {
                    return $package;
                }
            }

            if (count($releases) < self::GITHUB_RELEASES_PER_PAGE || $page >= self::MAX_HISTORY_PAGES) {
                break;
            }

            $releases = $this->requestReleaseList(self::GITHUB_RELEASES_PER_PAGE, ++$page);
        } while (!empty($releases));

        return [];
    }

    public function describe(array $context, array $resolution, $currentVersion, $currentModuleVersion)
    {
        $html = '';

        $html .= Custom_update_resolver::renderUpdateBlocks($resolution, $currentVersion, $currentModuleVersion);

        return $html;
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

            throw new Exception('Unable to download GitHub package: ' . $e->getMessage());
        }

        if (!file_exists($zipFile) || filesize($zipFile) === 0) {
            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }
            throw new Exception('Downloaded package is empty.');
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
            throw new Exception('Invalid GitHub latest release response.');
        }

        return $payload;
    }

    private function requestReleaseList($perPage, $page)
    {
        $payload = $this->requestJson($this->repoApiUrl() . '/releases?per_page=' . (int) $perPage . '&page=' . (int) $page);

        if (!is_array($payload)) {
            throw new Exception('Invalid GitHub releases list response.');
        }

        return $payload;
    }

    private function requestReleaseByTag($tag)
    {
        $payload = $this->requestJson($this->repoApiUrl() . '/releases/tags/' . rawurlencode($tag));

        if (!is_array($payload) || !isset($payload['tag_name'])) {
            throw new Exception('Invalid GitHub release by tag response.');
        }

        return $payload;
    }

    private function requestJson($url)
    {
        $response = $this->requestHttpResponse($url);
        $decoded  = json_decode($response['body'], true);

        if (!is_array($decoded)) {
            throw new Exception('GitHub API returned invalid JSON.');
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
            throw new Exception('cURL does not support HTTPS-only GitHub redirects.');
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
            throw new Exception('Unable to configure HTTPS-only GitHub redirects: ' . $message);
        }

        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if ($body === false) {
            $message = curl_error($curl);
            $errno   = curl_errno($curl);
            curl_close($curl);
            throw new Exception('GitHub API request failed: ' . $message . ' (code ' . $errno . ').');
        }

        curl_close($curl);

        if ($code >= 400) {
            $message = 'GitHub API returned HTTP ' . $code . '.';
            $parsed  = json_decode($body, true);
            if (is_array($parsed) && isset($parsed['message']) && is_string($parsed['message'])) {
                $message = 'GitHub API error: ' . $parsed['message'] . ' (HTTP ' . $code . ').';
            }

            if ($code === 403 || $code === 429) {
                $message .= ' Rate limit may have been reached.';
            }

            throw new Exception($message);
        }

        return ['body' => $body, 'status_code' => $code];
    }

    private function fetchReleaseManifest($release)
    {
        if (!is_array($release) || !isset($release['assets']) || !is_array($release['assets'])) {
            return [];
        }

        $candidateNames = [
            'update-manifest.json',
            'perfex-update-manifest.json',
            'custom-update-manifest.json',
            'manifest.json',
        ];

        $manifestAssetUrl = '';

        foreach ($release['assets'] as $asset) {
            if (!is_array($asset) || !isset($asset['name'], $asset['browser_download_url'])) {
                continue;
            }

            $assetName = strtolower((string) $asset['name']);
            if (in_array($assetName, $candidateNames, true)) {
                $manifestAssetUrl = (string) $asset['browser_download_url'];
                break;
            }
        }

        if ($manifestAssetUrl === '') {
            return [];
        }

        if (isset($this->manifestCache[$manifestAssetUrl])) {
            return $this->manifestCache[$manifestAssetUrl];
        }

        $manifestResponse = $this->requestHttpResponse($manifestAssetUrl);
        $manifest         = json_decode($manifestResponse['body'], true);

        if (!is_array($manifest)) {
            throw new Exception('Release manifest exists but is not valid JSON.');
        }

        return $this->manifestCache[$manifestAssetUrl] = $manifest;
    }

    private function findModulePackageFromReleaseAssets($release, $currentModuleVersion)
    {
        if (!is_array($release) || !isset($release['assets']) || !is_array($release['assets'])) {
            return [];
        }

        $candidates = [];

        foreach ($release['assets'] as $asset) {
            if (!is_array($asset) || !isset($asset['name'], $asset['browser_download_url'])) {
                continue;
            }

            $assetName = (string) $asset['name'];
            if (strtolower(pathinfo($assetName, PATHINFO_EXTENSION)) !== 'zip') {
                continue;
            }

            if (stripos($assetName, 'custom_update') === false) {
                continue;
            }

            $range = $this->parsePackageRangeFromAssetName($assetName);
            if (empty($range)) {
                continue;
            }

            if (isset($range['from_version']) && is_int($range['from_version']) && $range['from_version'] !== $currentModuleVersion) {
                continue;
            }

            if (!isset($range['to_version']) || !is_int($range['to_version'])) {
                continue;
            }

            if ($range['to_version'] <= $currentModuleVersion) {
                continue;
            }

            $candidates[] = [
                'download_url' => (string) $asset['browser_download_url'],
                'name'         => $assetName,
                'from_version' => $range['from_version'],
                'to_version'   => $range['to_version'],
                'release_url'  => Custom_update_resolver::releaseUrl($release),
            ];
        }

        if (empty($candidates)) {
            return [];
        }

        usort($candidates, function ($a, $b) {
            return $a['to_version'] <=> $b['to_version'];
        });

        return $candidates[0];
    }

    private function findPackageFromReleaseList($releaseList, $currentVersion, $latestVersion)
    {
        if (!is_array($releaseList)) {
            return [];
        }

        $candidates = [];

        foreach ($releaseList as $release) {
            if (!is_array($release)) {
                continue;
            }

            $candidate = $this->findPackageFromReleaseAssets($release, $currentVersion, $latestVersion);

            if (!empty($candidate)) {
                $candidates[] = $candidate;
            }
        }

        if (empty($candidates)) {
            return [];
        }

        usort($candidates, function ($a, $b) {
            $aTo = isset($a['to_version']) && is_int($a['to_version']) ? $a['to_version'] : PHP_INT_MAX;
            $bTo = isset($b['to_version']) && is_int($b['to_version']) ? $b['to_version'] : PHP_INT_MAX;
            return $aTo <=> $bTo;
        });

        return $candidates[0];
    }

    private function findPackageFromReleaseAssets($release, $currentVersion, $latestVersion)
    {
        if (!is_array($release) || !isset($release['assets']) || !is_array($release['assets'])) {
            return [];
        }

        $candidates = [];

        foreach ($release['assets'] as $asset) {
            if (!is_array($asset) || !isset($asset['name'], $asset['browser_download_url'])) {
                continue;
            }

            $assetName = (string) $asset['name'];
            if (strtolower(pathinfo($assetName, PATHINFO_EXTENSION)) !== 'zip') {
                continue;
            }

            if (stripos($assetName, 'custom_update') !== false) {
                continue;
            }

            $range = $this->parsePackageRangeFromAssetName($assetName);
            if (empty($range)) {
                continue;
            }

            if (isset($range['from_version']) && is_int($range['from_version']) && $range['from_version'] !== $currentVersion) {
                continue;
            }

            if (!isset($range['to_version']) || !is_int($range['to_version'])) {
                continue;
            }

            if ($range['to_version'] <= $currentVersion || $range['to_version'] > $latestVersion) {
                continue;
            }

            $candidates[] = [
                'download_url' => (string) $asset['browser_download_url'],
                'name'         => $assetName,
                'from_version' => $range['from_version'],
                'to_version'   => $range['to_version'],
                'release_url'  => Custom_update_resolver::releaseUrl($release),
            ];
        }

        if (empty($candidates)) {
            return [];
        }

        usort($candidates, function ($a, $b) {
            return $a['to_version'] <=> $b['to_version'];
        });

        return $candidates[0];
    }

    private function parsePackageRangeFromAssetName($assetName)
    {
        $matches = [];
        if (!preg_match('/from[-_]?v?([0-9]+(?:\.[0-9]+)*)[-_]?to[-_]?v?([0-9]+(?:\.[0-9]+)*)/i', $assetName, $matches)) {
            return [];
        }

        $fromVersion = Custom_update_resolver::normalizeVersion($matches[1] ?? null);
        $toVersion   = Custom_update_resolver::normalizeVersion($matches[2] ?? null);

        if (!is_int($toVersion)) {
            return [];
        }

        return [
            'from_version' => $fromVersion,
            'to_version'   => $toVersion,
        ];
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
