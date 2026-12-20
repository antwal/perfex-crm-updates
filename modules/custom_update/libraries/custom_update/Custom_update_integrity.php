<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Integrity checks for downloaded packages.
 *
 * Manifest package entries may carry:
 *  - "sha256":    lowercase hex SHA-256 of the ZIP file;
 *  - "signature": base64 Ed25519 detached signature of the lowercase hex SHA-256 string.
 *
 * Channel options: "require_checksum" (refuse packages without sha256) and "public_key"
 * (base64 Ed25519 public key; when set, a valid signature is mandatory).
 */
class Custom_update_integrity
{
    /**
     * Normalize and validate the integrity options of a channel config.
     *
     * @return array{require_checksum?:int,public_key?:string}
     */
    public static function normalizeOptions(array $input)
    {
        $options = [];

        if (in_array((string) ($input['require_checksum'] ?? ''), ['1', 'true', 'on'], true)) {
            $options['require_checksum'] = 1;
        }

        $key = trim((string) ($input['public_key'] ?? ''));

        if ($key !== '') {
            $raw = base64_decode($key, true);

            if ($raw === false || strlen($raw) !== 32) {
                throw new Custom_update_exception('custom_update_err_public_key_invalid', 'Public key must be a base64 encoded Ed25519 key (32 bytes).');
            }

            $options['public_key']       = $key;
            $options['require_checksum'] = 1;
        }

        return $options;
    }

    /**
     * @param array $package Resolved package (may contain sha256 / signature)
     * @param array $config  Channel config (require_checksum, public_key)
     *
     * @return string verification summary: none|checksum|signature
     *
     * @throws Exception when the file does not match or required data is missing
     */
    public static function verify($zipFile, array $package, array $config)
    {
        $expected  = strtolower(trim((string) ($package['sha256'] ?? '')));
        $signature = trim((string) ($package['signature'] ?? ''));
        $publicKey = trim((string) ($config['public_key'] ?? ''));
        $required  = !empty($config['require_checksum']) || $publicKey !== '';

        if ($expected === '') {
            if ($required) {
                throw new Custom_update_exception('custom_update_err_checksum_required', 'This channel requires a SHA-256 checksum, but the package does not provide one.');
            }

            return 'none';
        }

        if (!preg_match('/^[0-9a-f]{64}$/', $expected)) {
            throw new Custom_update_exception('custom_update_err_checksum_invalid', 'The package checksum is not a valid SHA-256 value.');
        }

        $actual = is_file($zipFile) ? hash_file('sha256', $zipFile) : false;

        if ($actual === false || !hash_equals($expected, $actual)) {
            throw new Custom_update_exception('custom_update_err_checksum_mismatch', 'Package checksum mismatch: the downloaded file is corrupted or has been tampered with.');
        }

        if ($publicKey === '') {
            return 'checksum';
        }

        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            throw new Custom_update_exception('custom_update_err_sodium_missing', 'The PHP sodium extension is required to verify package signatures.');
        }

        $rawSignature = base64_decode($signature, true);
        $rawKey       = base64_decode($publicKey, true);

        if ($signature === '' || $rawSignature === false || strlen($rawSignature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new Custom_update_exception('custom_update_err_signature_required', 'This channel requires a signed package, but the signature is missing or malformed.');
        }

        if ($rawKey === false || strlen($rawKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || !sodium_crypto_sign_verify_detached($rawSignature, $expected, $rawKey)) {
            throw new Custom_update_exception('custom_update_err_signature_failed', 'Package signature verification failed.');
        }

        return 'signature';
    }
}
