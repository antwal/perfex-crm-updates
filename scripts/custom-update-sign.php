<?php

/**
 * Ed25519 helper for custom_update package signatures.
 *
 *   php scripts/custom-update-sign.php keygen <secret-key-file>   writes the secret key (chmod 600), prints the public key
 *   php scripts/custom-update-sign.php sign <secret-key-file> <package.zip>   prints the base64 signature of the package SHA-256 hex
 *
 * Never commit the secret key file.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$command = $argv[1] ?? '';

if ($command === 'keygen' && isset($argv[2])) {
    if (file_exists($argv[2])) {
        fwrite(STDERR, "Refusing to overwrite {$argv[2]}\n");
        exit(1);
    }

    $pair = sodium_crypto_sign_keypair();
    file_put_contents($argv[2], base64_encode(sodium_crypto_sign_secretkey($pair)) . "\n");
    chmod($argv[2], 0600);
    echo base64_encode(sodium_crypto_sign_publickey($pair)) . "\n";
    exit(0);
}

if ($command === 'sign' && isset($argv[2], $argv[3])) {
    $secret = base64_decode(trim((string) @file_get_contents($argv[2])), true);

    if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES || !is_file($argv[3])) {
        fwrite(STDERR, "Invalid secret key file or package path\n");
        exit(1);
    }

    echo base64_encode(sodium_crypto_sign_detached(hash_file('sha256', $argv[3]), $secret)) . "\n";
    exit(0);
}

fwrite(STDERR, "Usage: keygen <secret-key-file> | sign <secret-key-file> <package.zip>\n");
exit(1);
