<?php
/**
 * Authenticated Appearance & UI Preferences API
 * Stores only non-sensitive appearance customization in users.preferences_json.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$user = requireApiAuth($pdo);
$userId = (int)$user['id'];
$businessId = (int)$user['business_id'];

$allowedThemes       = ['light', 'dark', 'system'];
$allowedWallpapers   = ['auto', 'alpine-dawn', 'arctic-mist', 'ocean-horizon', 'midnight-landscape', 'aurora-night', 'abstract-atmosphere'];
$allowedAccents      = ['blue', 'cyan', 'emerald', 'amethyst', 'rose', 'amber'];
$allowedOpacities    = ['clear', 'balanced', 'frosted'];
$allowedBlurs        = ['subtle', 'medium', 'deep'];
$allowedDims         = ['low', 'medium', 'high'];
$allowedDensities    = ['comfortable', 'compact'];
$allowedSidebars     = ['glass', 'tinted'];
$allowedMotions      = ['full', 'reduced', 'off'];
$allowedSwitchStates = ['on', 'off'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $decoded = !empty($user['preferences_json']) ? json_decode((string)$user['preferences_json'], true) : [];
    jsonResponse([
        'success'     => true,
        'preferences' => is_array($decoded) ? $decoded : new stdClass(),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode((string)$raw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $current = !empty($user['preferences_json']) ? json_decode((string)$user['preferences_json'], true) : [];
    if (!is_array($current)) {
        $current = [];
    }

    $map = [
        'theme'               => $allowedThemes,
        'wallpaper'           => $allowedWallpapers,
        'accent'              => $allowedAccents,
        'glassOpacity'        => $allowedOpacities,
        'glassBlur'           => $allowedBlurs,
        'bgDim'               => $allowedDims,
        'density'             => $allowedDensities,
        'sidebarStyle'        => $allowedSidebars,
        'motion'              => $allowedMotions,
        'ambient'             => $allowedSwitchStates,
        'reducedTransparency' => $allowedSwitchStates,
        'privacyDefault'      => $allowedSwitchStates,
    ];

    foreach ($map as $key => $allowed) {
        if (isset($input[$key]) && in_array($input[$key], $allowed, true)) {
            $current[$key] = $input[$key];
        }
    }

    if (isset($input['widgetOrder']) && is_array($input['widgetOrder'])) {
        $cleaned = [];
        foreach ($input['widgetOrder'] as $item) {
            if (is_string($item) && preg_match('/^[a-z0-9_-]{2,32}$/i', $item)) {
                $cleaned[] = $item;
            }
        }
        $current['widgetOrder'] = array_values(array_slice(array_unique($cleaned), 0, 12));
    }

    $encoded = json_encode($current, JSON_UNESCAPED_UNICODE);
    $stmt = $pdo->prepare('UPDATE users SET preferences_json = ? WHERE id = ? AND business_id = ?');
    $stmt->execute([$encoded, $userId, $businessId]);

    jsonResponse([
        'success'     => true,
        'preferences' => $current,
    ]);
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
