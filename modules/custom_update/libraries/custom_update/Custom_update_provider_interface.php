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

    /**
     * Fallback lookup of a package for $moduleName in the latest source release (no manifest entry).
     */
    public function findModulePackageInLatest(array $context, $moduleName, $currentModuleVersion);

    /**
     * Fallback lookup of a package for $moduleName in older source releases.
     */
    public function findModulePackageInHistory(array $context, $moduleName, $currentModuleVersion);

    /**
     * HTML shown below the remote update controls.
     */
    public function describe(array $context, array $resolution);

    /**
     * Download a package to $zipFile. Throws Exception on failure.
     */
    public function download($url, $zipFile);
}
