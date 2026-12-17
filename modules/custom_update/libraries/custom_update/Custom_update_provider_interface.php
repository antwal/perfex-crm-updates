<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Contract implemented by every update source (channel).
 *
 * The "context" is an opaque array returned by fetchContext() and handed back to the
 * other methods. Resolver code only relies on the keys "manifest" and "latest_release".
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
     * Older releases of the same source, newest first, as contexts ['latest_release' => array, 'manifest' => array].
     * Releases whose manifest is missing or unreadable are skipped. Sources without history return [].
     *
     * @return iterable<array>
     */
    public function fetchHistoryContexts(array $context);

    /**
     * Download a package to $zipFile. Throws Exception on failure.
     */
    public function download($url, $zipFile);
}
