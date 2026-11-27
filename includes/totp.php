<?php
/**
 * Standard RFC 6238 TOTP Two-Factor Authentication Helpers (HMAC-SHA1)
 * Finance Hub
 */

declare(strict_types=1);

function fhBase32Alphabet(): string {
    return 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
}

function fhGenerateBase32Secret(int $bytes = 20): string {
    $alphabet = fhBase32Alphabet();
    $raw = random_bytes($bytes);
    $bits = '';
    for ($i = 0; $i < strlen($raw); $i++) {
        $bits .= str_pad(decbin(ord($raw[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function fhBase32Decode(string $b32): string {
    $alphabet = fhBase32Alphabet();
    $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32));
    $bits = '';
    for ($i = 0; $i < strlen($clean); $i++) {
        $pos = strpos($alphabet, $clean[$i]);
        if ($pos === false) {
            continue;
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $bytes .= chr(bindec($byte));
        }
    }
    return $bytes;
}

function fhComputeTotpAt(string $secretBase32, int $counter): string {
    $key = fhBase32Decode($secretBase32);
    $binCounter = pack('N*', 0, $counter);
    $hash = hash_hmac('sha1', $binCounter, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $truncated = ((ord($hash[$offset]) & 0x7F) << 24)
               | ((ord($hash[$offset + 1]) & 0xFF) << 16)
               | ((ord($hash[$offset + 2]) & 0xFF) << 8)
               | (ord($hash[$offset + 3]) & 0xFF);
    return str_pad((string)($truncated % 1000000), 6, '0', STR_PAD_LEFT);
}

/**
 * Verifies a 6-digit TOTP code and prevents single-window replay when $lastUsedSlice is provided.
 * Returns matched integer time slice on success, or null on failure / replay.
 */
function fhVerifyTotpWithSlice(string $secretBase32, string $code, int $window = 1, ?int $lastUsedSlice = null): ?int {
    $cleanCode = preg_replace('/\D/', '', $code);
    if (strlen($cleanCode) !== 6) {
        return null;
    }
    $currentSlice = (int)floor(time() / 30);
    for ($i = -$window; $i <= $window; $i++) {
        $candidateSlice = $currentSlice + $i;
        if ($lastUsedSlice !== null && $candidateSlice <= $lastUsedSlice) {
            continue;
        }
        if (hash_equals(fhComputeTotpAt($secretBase32, $candidateSlice), $cleanCode)) {
            return $candidateSlice;
        }
    }
    return null;
}

function fhVerifyTotp(string $secretBase32, string $code, int $window = 1): bool {
    return fhVerifyTotpWithSlice($secretBase32, $code, $window, null) !== null;
}

function fhBuildOtpAuthUri(string $accountEmail, string $secretBase32, string $issuer = 'Finance Hub'): string {
    return sprintf(
        'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
        rawurlencode($issuer),
        rawurlencode($accountEmail),
        rawurlencode($secretBase32),
        rawurlencode($issuer)
    );
}

function fhGenerateRecoveryCodes(int $count = 8): array {
    $plain = [];
    $hashes = [];
    for ($i = 0; $i < $count; $i++) {
        $code = strtoupper(bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2)));
        $plain[] = $code;
        $hashes[] = password_hash($code, PASSWORD_BCRYPT);
    }
    return ['plain' => $plain, 'hashes' => $hashes];
}
