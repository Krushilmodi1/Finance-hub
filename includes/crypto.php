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

/**
 * Resolves the private encrypted receipt vault OUTSIDE the public webroot directory.
 */
function fhVaultDir(): string {
    if (defined('FINANCEHUB_VAULT_DIR') && FINANCEHUB_VAULT_DIR !== '') {
        $dir = rtrim(FINANCEHUB_VAULT_DIR, '/\\');
        if (is_dir($dir) || @mkdir($dir, 0700, true)) {
            return $dir;
        }
    }
    $outsideVault = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'financehub_secrets' . DIRECTORY_SEPARATOR . 'vault';
    if (is_dir($outsideVault) || @mkdir($outsideVault, 0700, true)) {
        return $outsideVault;
    }
    return rtrim(UPLOAD_DIR, '/\\');
}

/**
 * Returns keyring mapping key_id => 32-byte raw key (supports non-destructive key rotation).
 */
function fhKeyRing(): array {
    static $ring = null;
    if ($ring !== null) {
        return $ring;
    }
    $ring = [];
    if (defined('FINANCEHUB_KEYRING') && is_array(FINANCEHUB_KEYRING)) {
        foreach (FINANCEHUB_KEYRING as $kid => $hex) {
            if (is_string($hex) && preg_match('/^[a-f0-9]{64}$/i', trim($hex))) {
                $ring[(string)$kid] = hex2bin(trim($hex));
            }
        }
    }
    if (!isset($ring[FH_KEY_ID])) {
        $ring[FH_KEY_ID] = fhLoadOrCreateMasterKey();
    }
    return $ring;
}

function fhActiveKeyId(): string {
    if (defined('FINANCEHUB_ACTIVE_KEY_ID') && FINANCEHUB_ACTIVE_KEY_ID !== '') {
        return (string)FINANCEHUB_ACTIVE_KEY_ID;
    }
    return FH_KEY_ID;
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
    $keyId = fhActiveKeyId();
    $ring = fhKeyRing();
    $key = $ring[$keyId] ?? fhLoadOrCreateMasterKey();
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
        'key_id'     => $keyId,
    ];
}

function fhDecryptBytes(string $ciphertext, array $meta): ?string {
    if (!extension_loaded('openssl') || empty($meta['iv']) || empty($meta['tag'])) {
        return null;
    }
    $iv = base64_decode((string)$meta['iv'], true);
    $tag = base64_decode((string)$meta['tag'], true);
    if ($iv === false || $tag === false || strlen($tag) !== 16) {
        return null;
    }
    $ring = fhKeyRing();
    $keyId = (string)($meta['key_id'] ?? FH_KEY_ID);
    $key = $ring[$keyId] ?? ($ring[FH_KEY_ID] ?? fhLoadOrCreateMasterKey());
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
