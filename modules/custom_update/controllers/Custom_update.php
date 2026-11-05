<?php

defined('BASEPATH') or exit('No direct script access allowed');

use app\services\zip\Unzip;
use GuzzleHttp\Client;

class Custom_update extends AdminController
{
    private const GITHUB_API_BASE = 'https://api.github.com';
    private const GITHUB_RELEASES_PER_PAGE = 4;

    public function __construct()
    {
        parent::__construct();

        if (!is_admin()) {
            access_denied('Custom Update');
        }
    }

    public function check_update_info()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('curl')) {
            return $this->jsonError('CURL extension is not enabled.');
        }

        try {
            [$owner, $repo] = $this->getGithubRepositoryInput();
            $this->validateGithubRepositoryInput($owner, $repo);

            $currentVersion       = (int) $this->current_db_version;
            $currentModuleVersion = $this->getCurrentModuleVersion();
            $latestRelease        = $this->requestGithubLatestRelease($owner, $repo);
            $releaseList          = $this->requestGithubReleaseList($owner, $repo, self::GITHUB_RELEASES_PER_PAGE, 1);
            $manifest             = $this->fetchReleaseManifest($latestRelease);
            $resolution           = $this->resolveGithubPackage($owner, $repo, $currentVersion, $currentModuleVersion, $latestRelease, $manifest, $releaseList);

            return $this->jsonSuccess([
                'current_version'        => $currentVersion,
                'current_module_version' => $currentModuleVersion,
                'latest_version'         => $resolution['latest_version'],
                'latest_version_display' => $resolution['latest_version_display'],
                'update_available'       => $resolution['update_available'],
                'apply_available'        => !empty($resolution['package']),
                'package_label'          => $resolution['package']['name'] ?? '',
                'update_target'          => $resolution['target'],
                'additional_data'        => $this->buildGithubAdditionalData($owner, $repo, $resolution, $releaseList, $currentVersion, $currentModuleVersion),
            ]);
        } catch (Exception $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    public function apply_remote_update()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('zip')) {
            return $this->jsonError('ZIP extension is not enabled.');
        }

        try {
            if (!extension_loaded('curl')) {
                throw new Exception('CURL extension is not enabled.');
            }

            [$owner, $repo] = $this->getGithubRepositoryInput();
            $this->validateGithubRepositoryInput($owner, $repo);

            $this->checkWritePermissions();

            $currentVersion       = (int) $this->current_db_version;
            $currentModuleVersion = $this->getCurrentModuleVersion();
            $latestRelease        = $this->requestGithubLatestRelease($owner, $repo);
            $releaseList          = $this->requestGithubReleaseList($owner, $repo, self::GITHUB_RELEASES_PER_PAGE, 1);
            $manifest             = $this->fetchReleaseManifest($latestRelease);
            $resolution           = $this->resolveGithubPackage($owner, $repo, $currentVersion, $currentModuleVersion, $latestRelease, $manifest, $releaseList);

            if (empty($resolution['package']) || empty($resolution['package']['download_url'])) {
                return $this->jsonError('No compatible update package was found for your current version.');
            }

            hooks()->do_action('before_perform_update', $resolution['latest_version']);

            $tmpDir = $this->getWritableTempDir();
            $zipFile = rtrim($tmpDir, '/') . '/custom-update-' . uniqid() . '-' . $resolution['latest_version'] . '.zip';

            $this->downloadGithubPackage($resolution['package']['download_url'], $zipFile);
            $this->validateZipForCoreFilesOnly($zipFile);

            $unzip = new Unzip();
            $unzip->throwExceptionOnInvalidFileName(true);
            $unzip->extract($zipFile, FCPATH);

            if (file_exists($zipFile)) {
                @unlink($zipFile);
            }

            $this->postUpdateFinalize();

            $packageName = isset($resolution['package']['name']) ? $resolution['package']['name'] : basename($resolution['package']['download_url']);

            $targetLabel = $resolution['target'] === 'module' ? 'module' : 'core';

            return $this->jsonSuccess([
                'message'      => 'Custom ' . $targetLabel . ' update package "' . html_escape($packageName) . '" extracted successfully.',
                'reload'       => true,
                'redirect_url' => admin_url() . '?custom_update_refresh=' . time(),
            ]);
        } catch (Exception $e) {
            return $this->jsonError($e->getMessage());
        }
    }

    public function apply_uploaded_zip()
    {
        $this->ensureCanManageSettings();

        if (!extension_loaded('zip')) {
            return $this->jsonError('ZIP extension is not enabled.');
        }

        if (!isset($_FILES['custom_update_zip'])) {
            return $this->jsonError('No ZIP file was uploaded.');
        }

        if (_perfex_upload_error($_FILES['custom_update_zip']['error'])) {
            return $this->jsonError(_perfex_upload_error($_FILES['custom_update_zip']['error']));
        }

        $originalName = (string) $_FILES['custom_update_zip']['name'];
        $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($extension !== 'zip') {
            return $this->jsonError('Only ZIP files are allowed.');
        }

        $tmpZipPath = rtrim($this->getWritableTempDir(), '/') . '/custom-update-' . uniqid() . '.zip';

        if (!move_uploaded_file($_FILES['custom_update_zip']['tmp_name'], $tmpZipPath)) {
            return $this->jsonError('Failed to move uploaded ZIP file.');
        }

        try {
            $this->checkWritePermissions();
            $this->validateZipForCoreFilesOnly($tmpZipPath);

            $unzip = new Unzip();
            $unzip->throwExceptionOnInvalidFileName(true);
            $unzip->extract($tmpZipPath, FCPATH);

            $this->postUpdateFinalize();

            return $this->jsonSuccess([
                'message'      => 'ZIP package extracted successfully.',
                'reload'       => true,
                'redirect_url' => admin_url() . '?custom_update_refresh=' . time(),
            ]);
        } catch (Exception $e) {
            return $this->jsonError($e->getMessage());
        } finally {
            if (file_exists($tmpZipPath)) {
                @unlink($tmpZipPath);
            }
        }
    }

    private function getGithubRepositoryInput()
    {
        $owner = trim((string) $this->input->post('github_owner', false));
        $repo  = trim((string) $this->input->post('github_repo', false));

        if ($owner === '') {
            $owner = trim((string) get_option('custom_update_github_owner'));
        }

        if ($repo === '') {
            $repo = trim((string) get_option('custom_update_github_repo'));
        }

        return [$owner, $repo];
    }

    private function validateGithubRepositoryInput($owner, $repo)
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

    private function requestGithubLatestRelease($owner, $repo)
    {
        $url = self::GITHUB_API_BASE . '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/releases/latest';

        $payload = $this->requestGithubJson($url);

        if (!is_array($payload) || !isset($payload['tag_name'])) {
            throw new Exception('Invalid GitHub latest release response.');
        }

        return $payload;
    }

    private function requestGithubReleaseList($owner, $repo, $perPage, $page)
    {
        $url = self::GITHUB_API_BASE . '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/releases?per_page=' . (int) $perPage . '&page=' . (int) $page;

        $payload = $this->requestGithubJson($url);

        if (!is_array($payload)) {
            throw new Exception('Invalid GitHub releases list response.');
        }

        return $payload;
    }

    private function requestGithubReleaseByTag($owner, $repo, $tag)
    {
        $url = self::GITHUB_API_BASE . '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/releases/tags/' . rawurlencode($tag);

        $payload = $this->requestGithubJson($url);

        if (!is_array($payload) || !isset($payload['tag_name'])) {
            throw new Exception('Invalid GitHub release by tag response.');
        }

        return $payload;
    }

    private function requestGithubJson($url)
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
        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT      => 'Perfex-Custom-Update/' . $this->current_db_version . ' (' . site_url() . ')',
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

    private function resolveGithubPackage($owner, $repo, $currentVersion, $currentModuleVersion, $latestRelease, $manifest, $releaseList)
    {
        $latestVersion         = $this->resolveLatestVersion($latestRelease, $manifest);
        $moduleLatestVersion   = $this->resolveModuleLatestVersion($manifest, $currentModuleVersion);
        $moduleLatestNumeric   = $this->normalizeVersion($moduleLatestVersion);
        $currentModuleNumeric  = $this->normalizeVersion($currentModuleVersion);
        $package              = [];
        $corePackage          = [];
        $modulePackage        = [];
        $dependency           = [];
        $target               = 'none';

        if ($latestVersion > $currentVersion) {
            $corePackage = $this->findPackageFromManifest($manifest, $latestRelease, $currentVersion, $latestVersion);

            if (empty($corePackage)) {
                $corePackage = $this->findPackageFromReleaseAssets($latestRelease, $currentVersion, $latestVersion);
            }

            if (empty($corePackage)) {
                [$corePackage, $dependency] = $this->resolvePackageFromManifestDependency($owner, $repo, $manifest, $currentVersion, $latestVersion);
            }

            if (empty($corePackage)) {
                $corePackage = $this->findPackageFromReleaseList($releaseList, $currentVersion, $latestVersion);
            }
        }

        if (is_int($currentModuleNumeric)) {
            $modulePackage = $this->findModulePackageFromManifest($manifest, $latestRelease, $currentModuleNumeric);

            if (empty($modulePackage)) {
                $modulePackage = $this->findModulePackageFromReleaseAssets($latestRelease, $currentModuleNumeric);
            }

            if (empty($modulePackage)) {
                $modulePackage = $this->findModulePackageFromReleaseList($releaseList, $currentModuleNumeric);
            }

            if (!empty($modulePackage) && isset($modulePackage['to_version'])) {
                $moduleLatestVersion = $modulePackage['to_version_display'] ?? $moduleLatestVersion;
                $moduleLatestNumeric = $modulePackage['to_version'];
            }
        }

        if (!empty($corePackage)) {
            $package = $corePackage;
            $target  = 'core';
        } elseif (!empty($modulePackage)) {
            $package = $modulePackage;
            $target  = 'module';
        }

        $moduleUpdateAvailable = !empty($modulePackage);
        if (!$moduleUpdateAvailable && is_int($moduleLatestNumeric) && is_int($currentModuleNumeric)) {
            $moduleUpdateAvailable = $moduleLatestNumeric > $currentModuleNumeric;
        }

        $coreUpdateAvailable = $latestVersion > $currentVersion;

        $latestVersionDisplay = wordwrap((string) $latestVersion, 1, '.', true);
        if ($target === 'module' && is_string($moduleLatestVersion) && $moduleLatestVersion !== '') {
            $latestVersionDisplay .= ' / module ' . $moduleLatestVersion;
        }

        return [
            'latest_version'         => $latestVersion,
            'latest_version_display' => $latestVersionDisplay,
            'core_package'           => $corePackage,
            'module_package'         => $modulePackage,
            'package'                => $package,
            'target'                 => $target,
            'update_available'       => $coreUpdateAvailable || $moduleUpdateAvailable,
            'dependency'             => $dependency,
            'manifest'               => is_array($manifest) ? $manifest : [],
            'module_latest_version'  => $moduleLatestVersion,
        ];
    }

    private function resolveLatestVersion($latestRelease, $manifest)
    {
        if (is_array($manifest) && isset($manifest['latest_version'])) {
            $manifestLatest = $this->normalizeVersion($manifest['latest_version']);
            if (is_int($manifestLatest)) {
                return $manifestLatest;
            }
        }

        if (is_array($latestRelease) && isset($latestRelease['tag_name'])) {
            $tagVersion = $this->normalizeVersion($latestRelease['tag_name']);
            if (is_int($tagVersion)) {
                return $tagVersion;
            }
        }

        throw new Exception('Unable to determine latest version from GitHub release data.');
    }

    private function resolveModuleLatestVersion($manifest, $currentModuleVersion)
    {
        if (is_array($manifest) && isset($manifest['module_latest_version'])) {
            $value = trim((string) $manifest['module_latest_version']);
            if ($value !== '') {
                return $value;
            }
        }

        if (is_string($currentModuleVersion) && trim($currentModuleVersion) !== '') {
            return trim($currentModuleVersion);
        }

        return '';
    }

    private function findModulePackageFromManifest($manifest, $latestRelease, $currentModuleVersion)
    {
        if (!is_array($manifest)) {
            return [];
        }

        $entries = [];

        if (isset($manifest['module_package']) && is_array($manifest['module_package'])) {
            $entries[] = $manifest['module_package'];
        }

        if (isset($manifest['module_packages']) && is_array($manifest['module_packages'])) {
            foreach ($manifest['module_packages'] as $packageEntry) {
                if (is_array($packageEntry)) {
                    $entries[] = $packageEntry;
                }
            }
        }

        foreach ($entries as $entry) {
            $fromVersion = isset($entry['from_version']) ? $this->normalizeVersion($entry['from_version']) : null;
            $toVersion   = isset($entry['to_version']) ? $this->normalizeVersion($entry['to_version']) : null;
            $assetName   = isset($entry['asset_name']) ? trim((string) $entry['asset_name']) : '';
            $downloadUrl = isset($entry['url']) ? trim((string) $entry['url']) : '';

            if ($downloadUrl === '' && isset($entry['download_url'])) {
                $downloadUrl = trim((string) $entry['download_url']);
            }

            if (!is_int($toVersion)) {
                continue;
            }

            if (is_int($fromVersion) && $fromVersion !== $currentModuleVersion) {
                continue;
            }

            if ($toVersion <= $currentModuleVersion) {
                continue;
            }

            if ($downloadUrl === '' && $assetName !== '') {
                $downloadUrl = $this->findAssetDownloadUrlByName($latestRelease, $assetName);
            }

            if ($downloadUrl === '') {
                continue;
            }

            return [
                'download_url'       => $downloadUrl,
                'name'               => $assetName !== '' ? $assetName : basename(parse_url($downloadUrl, PHP_URL_PATH)),
                'from_version'       => $fromVersion,
                'to_version'         => $toVersion,
                'from_version_display' => isset($entry['from_version']) ? (string) $entry['from_version'] : '',
                'to_version_display'   => isset($entry['to_version']) ? (string) $entry['to_version'] : '',
            ];
        }

        return [];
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

    private function findPackageFromManifest($manifest, $latestRelease, $currentVersion, $latestVersion)
    {
        if (!is_array($manifest)) {
            return [];
        }

        $entries = [];

        if (isset($manifest['package']) && is_array($manifest['package'])) {
            $entries[] = $manifest['package'];
        }

        if (isset($manifest['packages']) && is_array($manifest['packages'])) {
            foreach ($manifest['packages'] as $packageEntry) {
                if (is_array($packageEntry)) {
                    $entries[] = $packageEntry;
                }
            }
        }

        foreach ($entries as $entry) {
            $fromVersion = isset($entry['from_version']) ? $this->normalizeVersion($entry['from_version']) : null;
            $toVersion   = isset($entry['to_version']) ? $this->normalizeVersion($entry['to_version']) : $latestVersion;
            $assetName   = isset($entry['asset_name']) ? trim((string) $entry['asset_name']) : '';
            $downloadUrl = isset($entry['url']) ? trim((string) $entry['url']) : '';

            if ($downloadUrl === '' && isset($entry['download_url'])) {
                $downloadUrl = trim((string) $entry['download_url']);
            }

            if (!is_int($toVersion)) {
                continue;
            }

            if (is_int($fromVersion) && $fromVersion !== $currentVersion) {
                continue;
            }

            if ($currentVersion >= $toVersion) {
                continue;
            }

            if ($downloadUrl === '' && $assetName !== '') {
                $downloadUrl = $this->findAssetDownloadUrlByName($latestRelease, $assetName);
            }

            if ($downloadUrl === '') {
                continue;
            }

            return [
                'download_url' => $downloadUrl,
                'name'         => $assetName !== '' ? $assetName : basename(parse_url($downloadUrl, PHP_URL_PATH)),
                'from_version' => $fromVersion,
                'to_version'   => $toVersion,
            ];
        }

        return [];
    }

    private function resolvePackageFromManifestDependency($owner, $repo, $manifest, $currentVersion, $latestVersion)
    {
        if (!is_array($manifest) || !isset($manifest['depends_on'])) {
            return [[], []];
        }

        $dependency = $manifest['depends_on'];
        $info       = [];

        if (is_array($dependency)) {
            $info = $dependency;
        } else {
            $normalized = $this->normalizeVersion($dependency);
            if (is_int($normalized)) {
                $info['version'] = $normalized;
            }
        }

        $packageUrl = '';
        if (isset($info['url'])) {
            $packageUrl = trim((string) $info['url']);
        } elseif (isset($info['download_url'])) {
            $packageUrl = trim((string) $info['download_url']);
        }

        if ($packageUrl !== '') {
            return [[
                'download_url' => $packageUrl,
                'name'         => basename(parse_url($packageUrl, PHP_URL_PATH)),
                'from_version' => $currentVersion,
                'to_version'   => isset($info['version']) ? $this->normalizeVersion($info['version']) : null,
            ], $info];
        }

        if (isset($info['release_tag'])) {
            $release = $this->requestGithubReleaseByTag($owner, $repo, (string) $info['release_tag']);
            $package = $this->findPackageFromReleaseAssets($release, $currentVersion, $latestVersion);
            return [$package, $info];
        }

        if (isset($info['tag'])) {
            $release = $this->requestGithubReleaseByTag($owner, $repo, (string) $info['tag']);
            $package = $this->findPackageFromReleaseAssets($release, $currentVersion, $latestVersion);
            return [$package, $info];
        }

        $page    = isset($info['page']) ? max(1, (int) $info['page']) : 1;
        $perPage = isset($info['per_page']) ? max(1, min(100, (int) $info['per_page'])) : 10;

        $releaseList = $this->requestGithubReleaseList($owner, $repo, $perPage, $page);
        $package     = $this->findPackageFromReleaseList($releaseList, $currentVersion, $latestVersion);

        return [$package, $info];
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

        $fromVersion = $this->normalizeVersion($matches[1] ?? null);
        $toVersion   = $this->normalizeVersion($matches[2] ?? null);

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

    private function normalizeVersion($version)
    {
        if ($version === null) {
            return null;
        }

        if (is_int($version) || is_float($version) || (is_string($version) && is_numeric($version))) {
            return (int) $version;
        }

        if (!is_string($version)) {
            return null;
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', $version);
        if ($digitsOnly === '') {
            return null;
        }

        return (int) $digitsOnly;
    }

    private function getCurrentModuleVersion()
    {
        if (isset($this->app_modules) && defined('CUSTOM_UPDATE_MODULE_NAME')) {
            $module = $this->app_modules->get(CUSTOM_UPDATE_MODULE_NAME);
            if (is_array($module) && isset($module['headers']['version'])) {
                $version = trim((string) $module['headers']['version']);
                if ($version !== '') {
                    return $version;
                }
            }
        }

        $moduleInitFile = dirname(__DIR__) . '/custom_update.php';
        if (!file_exists($moduleInitFile)) {
            return null;
        }

        $contents = file_get_contents($moduleInitFile);
        if ($contents === false) {
            return null;
        }

        if (preg_match('/^Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$/mi', $contents, $matches)) {
            return trim((string) $matches[1]);
        }

        return null;
    }

    private function buildGithubAdditionalData($owner, $repo, $resolution, $releaseList, $currentVersion, $currentModuleVersion)
    {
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

    private function downloadGithubPackage($url, $zipFile)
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

    private function validateZipForCoreFilesOnly($zipFile)
    {
        $zip = new ZipArchive();

        if ($zip->open($zipFile) !== true) {
            throw new Exception('Failed to open uploaded ZIP package.');
        }

        $allowedModules = uninstallable_modules();
        $allowedFiles   = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);

            if (!$entry || !isset($entry['name'])) {
                continue;
            }

            $path = str_replace('\\', '/', $entry['name']);

            if ($path === '' || strpos($path, '__MACOSX/') === 0 || basename($path) === '.DS_Store') {
                continue;
            }

            if (!$this->isValidZipPath($path)) {
                $zip->close();
                throw new Exception('Invalid path found in ZIP: ' . $path);
            }

            $path = rtrim($path, '/');
            if ($path === '') {
                continue;
            }

            if ($this->isAllowedCorePath($path, $allowedModules)) {
                $allowedFiles++;
                continue;
            }

            $zip->close();
            throw new Exception('Disallowed path found in ZIP: ' . $path . '. Allowed roots are application/, assets/, system/, pipe.php, default core modules, and modules/custom_update only.');
        }

        $zip->close();

        if ($allowedFiles === 0) {
            throw new Exception('ZIP does not contain any allowed core files.');
        }
    }

    private function isValidZipPath($path)
    {
        if (strncmp($path, '/', 1) === 0 || strpos($path, ':') !== false) {
            return false;
        }

        $parts = explode('/', $path);
        foreach ($parts as $part) {
            if ($part === '..') {
                return false;
            }
        }

        return true;
    }

    private function isAllowedCorePath($path, $allowedModules)
    {
        if ($path === 'pipe.php') {
            return true;
        }

        if (in_array($path, ['application', 'assets', 'system', 'modules'], true)) {
            return true;
        }

        if (strpos($path, 'application/') === 0 || strpos($path, 'assets/') === 0 || strpos($path, 'system/') === 0) {
            return true;
        }

        if (strpos($path, 'modules/') === 0) {
            $parts = explode('/', $path);
            if (count($parts) < 2) {
                return false;
            }

            if ($parts[1] === 'custom_update') {
                return true;
            }

            return in_array($parts[1], $allowedModules, true);
        }

        return false;
    }

    private function getWritableTempDir()
    {
        $tmpDir = get_temp_dir();

        if (!$tmpDir || !is_writable($tmpDir)) {
            $tmpDir = app_temp_dir();
        }

        if (!is_writable($tmpDir)) {
            throw new Exception('Temporary directory not writable: ' . $tmpDir);
        }

        return $tmpDir;
    }

    private function ensureCanManageSettings()
    {
        if (staff_cant('edit', 'settings')) {
            if ($this->input->is_ajax_request()) {
                ajax_access_denied();
            }

            access_denied('settings');
        }
    }

    private function checkWritePermissions()
    {
        $eMessage = 'The application could not write data into <strong>' . FCPATH;
        $eMessage .= '</strong> folder. Please give your web server user (<strong>' . get_current_user();
        $eMessage .= '</strong>) write permissions in <code>' . FCPATH . '</code> folder:<br/><br/>';
        $eMessage .= '<pre style="background: #f0f0f0;padding: 15px;width: 50%;  margin-top:0px; border-radius: 4px;">sudo chgrp ' . get_current_user() . ' ';
        $eMessage .= FCPATH . '<br/>sudo chmod ug+rwx ' . FCPATH . '</pre>';

        $directoryIterator = new RecursiveDirectoryIterator(FCPATH);

        foreach (new RecursiveIteratorIterator($directoryIterator) as $file) {
            if ($file->isFile() && !$file->isWritable() && strpos($file->getPathName(), '.git') === false) {
                throw new Exception($eMessage);
            }
        }
    }

    private function postUpdateFinalize()
    {
        clearstatcache(true);

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function jsonSuccess($payload = [])
    {
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array_merge(['success' => true], $payload)));
    }

    private function jsonError($message, $status = 400)
    {
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode([
                'success' => false,
                'message' => $message,
            ]));
    }
}
