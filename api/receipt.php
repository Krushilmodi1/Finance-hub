<?php
/**
 * Authenticated & Encrypted Receipt / Bill File Endpoint
 * Enforces business/branch authorization and decrypts encrypted receipt blobs at rest.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!$pdo) {
    http_response_code(500);
    exit('Database unavailable.');
}

fhApplySecurityHeaders(true);

$user = syncAuthenticatedUser($pdo);
if (!$user) {
    http_response_code(401);
    exit('Authentication required.');
}

$expenseId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$expenseId) {
    $expenseId = filter_input(INPUT_GET, 'expense_id', FILTER_VALIDATE_INT);
}
if (!$expenseId || $expenseId <= 0) {
    http_response_code(400);
    exit('Invalid expense ID.');
}

$stmt = $pdo->prepare(
    'SELECT id, business_id, branch_id, receipt_path, receipt_filename, receipt_mime, is_encrypted, enc_meta_json
     FROM expenses
     WHERE id = ? AND business_id = ? LIMIT 1'
);
$stmt->execute([$expenseId, (int)$user['business_id']]);
$expense = $stmt->fetch();

if (!$expense || empty($expense['receipt_path'])) {
    http_response_code(404);
    exit('Receipt not found.');
}

// Branch managers can only access receipts from their own branch
if ($user['role'] === 'branch_manager') {
    if ($user['branch_id'] === null || (int)$expense['branch_id'] !== (int)$user['branch_id']) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$safeBasename = basename((string)$expense['receipt_path']);
$vaultPath = fhVaultDir() . DIRECTORY_SEPARATOR . $safeBasename;
$legacyPath = UPLOAD_DIR . $safeBasename;
$fullPath = (is_file($vaultPath) && is_readable($vaultPath)) ? $vaultPath : $legacyPath;

if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('Receipt file missing on server.');
}

$mime = $expense['receipt_mime'] ?: 'application/octet-stream';
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!in_array($mime, $allowedMimes, true)) {
    $mime = 'application/octet-stream';
}

$downloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string)($expense['receipt_filename'] ?: $safeBasename));
$disposition = isset($_GET['download']) && $_GET['download'] === '1' ? 'attachment' : 'inline';

$rawOutput = null;
if ((int)($expense['is_encrypted'] ?? 0) === 1 && !empty($expense['enc_meta_json'])) {
    $cipherBytes = @file_get_contents($fullPath);
    $meta = json_decode((string)$expense['enc_meta_json'], true);
    if ($cipherBytes === false || !is_array($meta)) {
        http_response_code(500);
        exit('Unable to read encrypted receipt.');
    }
    $rawOutput = fhDecryptBytes($cipherBytes, $meta);
    if ($rawOutput === null) {
        http_response_code(500);
        exit('Receipt integrity verification failed.');
    }
}

fhAudit($pdo, (int)$user['business_id'], (int)$user['id'], 'view_receipt', 'expense', $expenseId, 'Accessed receipt ' . $downloadName);

header('Content-Type: ' . $mime);
header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName . '"');
header('X-Content-Type-Options: nosniff');
if ($disposition === 'attachment') {
    header("Content-Security-Policy: default-src 'none'; sandbox");
} else {
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; object-src 'self'; frame-ancestors 'self'");
}

if ($rawOutput !== null) {
    header('Content-Length: ' . strlen($rawOutput));
    echo $rawOutput;
    exit;
}

header('Content-Length: ' . filesize($fullPath));
readfile($fullPath);
exit;
