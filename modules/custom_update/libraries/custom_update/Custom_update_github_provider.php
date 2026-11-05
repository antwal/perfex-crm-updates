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

    private $owner;
    private $repo;
    private $userAgent;

    /** @var callable|null function ($url): array{body: string, status_code: int} */
    private $httpGet;

    public function __construct($owner, $repo, $userAgent = 'Perfex-Custom-Update', $httpGet = null)
    {
        $this->owner     = (string) $owner;
        $this->repo      = (string) $repo;
        $this->userAgent = (string) $userAgent;
        $this->httpGet   = $httpGet;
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

    public function fetchContext()
    {
        $latestRelease = $this->requestLatestRelease();
        $releaseList   = $this->requestReleaseList(self::GITHUB_RELEASES_PER_PAGE, 1);
        $manifest      = $this->fetchReleaseManifest($latestRelease);

        return [
            'latest_release' => $latestRelease,
            'release_list'   => $releaseList,
            'manifest'       => $manifest,
        ];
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

    public function findCorePackageInLatest(array $context, $currentVersion, $latestVersion)
    {
        return $this->findPackageFromReleaseAssets($context['latest_release'] ?? null, $currentVersion, $latestVersion);
    }

    public function findCorePackageInHistory(array $context, $currentVersion, $latestVersion)
    {
        return $this->findPackageFromReleaseList($context['release_list'] ?? null, $currentVersion, $latestVersion);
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
        return $this->findModulePackageFromReleaseList($context['release_list'] ?? null, $currentModuleVersion);
    }

    public function describe(array $context, array $resolution, $currentVersion, $currentModuleVersion)
    {
        $owner       = $this->owner;
        $repo        = $this->repo;
        $releaseList = $context['release_list'] ?? [];

        $html = '<div class="alert alert-info">';
        $html .= '<p class="bold mbot10">GitHub repository: ' . html_escape($owner . '/' . $repo) . '</p>';
        $html .= '<p class="mbot5"><strong>Current core version:</strong> ' . html_escape(wordwrap((string) $currentVersion, 1, '.', true)) . '</p>';

        if (is_string($currentModuleVersion) && trim($currentModuleVersion) !== '') {
            $html .= '<p class="mbot5"><strong>Current custom_update version:</strong> ' . html_escape($currentModuleVersion) . '</p>';
        }

        if (isset($resolution['module_latest_version']) && is_string($resolution['module_latest_version']) && trim($resolution['module_latest_version']) !== '') {
            $html .= '<p class="mbot5"><strong>Latest custom_update version:</strong> ' . html_escape($resolution['module_latest_version']) . '</p>';
        }

        $html .= '<ul class="mbot0">';

        if (is_array($releaseList)) {
            foreach ($releaseList as $release) {
                if (!is_array($release)) {
                    continue;
                }

                $name = isset($release['name']) && is_string($release['name']) && trim($release['name']) !== ''
                    ? (string) $release['name']
                    : (string) ($release['tag_name'] ?? '');
                $tag  = (string) ($release['tag_name'] ?? '');
                $url  = isset($release['html_url']) ? (string) $release['html_url'] : '';

                if ($tag === '') {
                    continue;
                }

                $label = html_escape($name . ' (' . $tag . ')');
                if ($url !== '') {
                    $html .= '<li><a href="' . html_escape($url) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a></li>';
                } else {
                    $html .= '<li>' . $label . '</li>';
                }
            }
        }

        $html .= '</ul>';
        $html .= '</div>';

        if (!empty($resolution['package'])) {
            $packageName = isset($resolution['package']['name']) ? (string) $resolution['package']['name'] : basename(parse_url($resolution['package']['download_url'], PHP_URL_PATH));
            $html       .= '<div class="alert alert-success mtop10">';
            $targetLabel = $resolution['target'] === 'module' ? 'custom_update module' : 'core';
            $html       .= '<strong>Compatible ' . html_escape($targetLabel) . ' package:</strong> ' . html_escape($packageName);
            $html       .= '</div>';
        } elseif (!empty($resolution['update_available'])) {
            $html .= '<div class="alert alert-warning mtop10">';
            $html .= 'A newer release exists, but no compatible package was found for your current version. ';

            if (!empty($resolution['dependency'])) {
                $dependencyData = json_encode($resolution['dependency']);
                if (is_string($dependencyData)) {
                    $html .= 'Dependency hint: <code>' . html_escape($dependencyData) . '</code>';
                }
            }

            $html .= '</div>';
        }

        if (isset($resolution['manifest']['additional_data']) && is_string($resolution['manifest']['additional_data']) && trim($resolution['manifest']['additional_data']) !== '') {
            $html .= '<div class="alert alert-info mtop10">' . nl2br(html_escape($resolution['manifest']['additional_data'])) . '</div>';
        }

        return $html;
    }

    public function download($url, $zipFile)
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new Exception('Package download URL is invalid.');
        }

        $client = new Client([
            'verify'          => true,
            'allow_redirects' => true,
            'sink'            => $zipFile,
            'timeout'         => 300,
            'headers'         => [
                'Accept' => 'application/octet-stream',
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

    private function repoApiUrl()
    {
        return self::GITHUB_API_BASE . '/repos/' . rawurlencode($this->owner) . '/' . rawurlencode($this->repo);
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

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_URL            => $url,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
            ],
            CURLOPT_FOLLOWLOCATION => true,
        ]);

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

        $manifestResponse = $this->requestHttpResponse($manifestAssetUrl);
        $manifest         = json_decode($manifestResponse['body'], true);

        if (!is_array($manifest)) {
            throw new Exception('Release manifest exists but is not valid JSON.');
        }

        return $manifest;
    }

    private function findModulePackageFromReleaseList($releaseList, $currentModuleVersion)
    {
        if (!is_array($releaseList)) {
            return [];
        }

        $candidates = [];

        foreach ($releaseList as $release) {
            if (!is_array($release)) {
                continue;
            }

            $candidate = $this->findModulePackageFromReleaseAssets($release, $currentModuleVersion);

            if (!empty($candidate)) {
                $candidates[] = $candidate;
            }
        }

        if (empty($candidates)) {
            return [];
        }

        usort($candidates, function ($a, $b) {
            return $a['to_version'] <=> $b['to_version'];
        });

        return $candidates[0];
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
