<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Contract implemented by every update source (channel).
 *
 * The "context" is an opaque array returned by fetchContext() and handed back to the
 * other methods. Resolver code only relies on the key "manifest" (array).
 */
interface Custom_update_provider_interface
{
    public const USER_AGENT_NAME = 'Custom-Update-Channel';

    /**
     * Fetch everything needed to resolve packages. Must return at least ['manifest' => array].
     */
    public function fetchContext();

    /**
     * Raw version hint of the latest source release (e.g. a tag name), or null.
     */
    public function getLatestVersionHint(array $context);

    /**
     * Resolve a package asset name to a download URL, or '' when unknown.
     */
    public function findAssetUrlByName(array $context, $assetName);

    /**
     * Resolve a manifest asset name or direct URL according to the provider's source policy.
     */
    public function resolveManifestDownloadUrl(array $context, $assetName, $downloadUrl);

    /**
     * Validate a package URL for this provider. Throws Exception when it violates the channel policy.
     */
    public function validateDownloadUrl($url);

    public function findCorePackageInLatest(array $context, $currentVersion, $latestVersion);

    public function findCorePackageInHistory(array $context, $currentVersion, $latestVersion);

    /**
     * Resolve a manifest "depends_on" entry that has no direct download URL.
     */
    public function resolveDependencyPackage(array $dependency, $currentVersion, $latestVersion);

    public function findModulePackageInLatest(array $context, $currentModuleVersion);

    public function findModulePackageInHistory(array $context, $currentModuleVersion);

    /**
     * HTML shown below the remote update controls.
     */
    public function describe(array $context, array $resolution, $currentVersion, $currentModuleVersion);

    /**
     * Download a package to $zipFile. Throws Exception on failure.
     */
    public function download($url, $zipFile);
}
