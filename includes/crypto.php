<?php
/**
 * Cryptographic Services for Finance Hub
 * Authenticated AES-256-GCM encryption at rest & Argon2id password hashing.
 */

declare(strict_types=1);

define('FH_CIPHER', 'aes-256-gcm');
define('FH_KEY_ID', 'k1-aes256gcm');

/**
 * Resolves the encryption key path OUTSIDE the public web directory.
 * Checks optional FINANCEHUB_KEY_FILE constant from config.local.php first.
 */
function fhMasterKeyPath(): string {
    if (defined('FINANCEHUB_KEY_FILE') && FINANCEHUB_KEY_FILE !== '') {
        return FINANCEHUB_KEY_FILE;
    }
    // Two levels above /includes places keys outside the webroot directory
    $parentOutsideWeb = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'financehub_secrets';
    if (is_dir($parentOutsideWeb) || @mkdir($parentOutsideWeb, 0700, true)) {
        return $parentOutsideWeb . DIRECTORY_SEPARATOR . 'master.key';
    }
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'financehub_master.key';
}

function fhLoadOrCreateMasterKey(): string {
    static $cachedKey = null;
    if ($cachedKey !== null) {
        return $cachedKey;
    }

    $path = fhMasterKeyPath();
    if (file_exists($path)) {
        $hex = trim((string)@file_get_contents($path));
        if (preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            $cachedKey = hex2bin($hex);
            return $cachedKey;
        }
    }

    $raw = random_bytes(32);
    @file_put_contents($path, bin2hex($raw));
    @chmod($path, 0600);
    $cachedKey = $raw;
    return $cachedKey;
}

function fhEncryptBytes(string $plaintext): ?array {
    if (!extension_loaded('openssl')) {
        return null;
    }
    $key = fhLoadOrCreateMasterKey();
    $ivLen = openssl_cipher_iv_length(FH_CIPHER);
    $iv = random_bytes($ivLen);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, FH_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($cipher === false || strlen($tag) !== 16) {
        return null;
    }
    return [
        'ciphertext' => $cipher,
        'iv'         => base64_encode($iv),
        'tag'        => base64_encode($tag),
        'key_id'     => FH_KEY_ID,
    ];
}

function fhDecryptBytes(string $ciphertext, array $meta): ?string {
    if (!extension_loaded('openssl') || empty($meta['iv']) || empty($meta['tag'])) {
        return null;
    }
    $iv = base64_decode((string)$meta['iv'], true);
    $tag = base64_decode((string)$meta['tag'], true);
    if ($iv === false || $tag === false) {
        return null;
    }
    $key = fhLoadOrCreateMasterKey();
    $plain = openssl_decrypt($ciphertext, FH_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
    return $plain === false ? null : $plain;
}

function fhEncryptString(string $plaintext): ?string {
    $enc = fhEncryptBytes($plaintext);
    if (!$enc) {
        return null;
    }
    return json_encode([
        'v'      => 1,
        'key_id' => $enc['key_id'],
        'iv'     => $enc['iv'],
        'tag'    => $enc['tag'],
        'ct'     => base64_encode($enc['ciphertext']),
    ]);
}

function fhDecryptString(?string $payloadJson): ?string {
    if (!$payloadJson) {
        return null;
    }
    $data = json_decode($payloadJson, true);
    if (!is_array($data) || empty($data['ct'])) {
        return null;
    }
    $ct = base64_decode((string)$data['ct'], true);
    if ($ct === false) {
        return null;
    }
    return fhDecryptBytes($ct, $data);
}

function fhHashPassword(string $password): string {
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    return password_hash($password, $algo);
}

function fhPasswordNeedsRehash(string $hash): bool {
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    return password_needs_rehash($hash, $algo);
}
