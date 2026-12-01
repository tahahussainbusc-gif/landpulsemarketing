<?php
require_once __DIR__ . '/_common.php';

lp_require_post();
$forwardedProtocol = isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'])) : '';
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ||
    (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) ||
    $forwardedProtocol === 'https';
if (!$isHttps) {
    lp_json_response(400, array('error' => 'Open the admin website over HTTPS to download the APK safely.'));
}

$authorization = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
if (!preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
    lp_json_response(401, array('error' => 'Sign in to the admin account before downloading the APK.'));
}

try {
    if (!lp_validate_firebase_admin(trim($matches[1]))) {
        lp_json_response(401, array('error' => 'Only signed-in LandPulse admins can download the APK.'));
    }
} catch (Throwable $error) {
    error_log('Could not verify APK download admin: ' . $error->getMessage());
    lp_json_response(503, array('error' => 'Could not verify your admin session. Please sign in again and retry.'));
}

if (!defined('LP_APK_DOWNLOAD_PASSWORD') ||
    !is_string(LP_APK_DOWNLOAD_PASSWORD) ||
    strlen(LP_APK_DOWNLOAD_PASSWORD) < 12 ||
    LP_APK_DOWNLOAD_PASSWORD === 'SET_A_NEW_PRIVATE_PASSWORD_HERE') {
    lp_json_response(503, array('error' => 'APK password is not configured. Set a new private download password in api/config.php.'));
}

$request = lp_read_json_body(2048);
$password = isset($request['password']) && is_string($request['password']) ? $request['password'] : '';
if ($password === '') {
    lp_json_response(400, array('error' => 'Enter the APK download password.'));
}
if (!hash_equals(LP_APK_DOWNLOAD_PASSWORD, $password)) {
    lp_json_response(403, array('error' => 'Download password is incorrect.'));
}

$apkPath = __DIR__ . '/private/landpulse-marketing-studio.apk';
$apk = is_readable($apkPath) ? fopen($apkPath, 'rb') : false;
if ($apk === false) {
    error_log('LandPulse Studio APK is missing or unreadable at ' . $apkPath . '.');
    lp_json_response(503, array('error' => 'The APK file is not available on the server yet.'));
}

$apkSize = filesize($apkPath);
if ($apkSize === false) {
    fclose($apk);
    error_log('Could not read the LandPulse Studio APK file size.');
    lp_json_response(503, array('error' => 'The APK file could not be prepared for download.'));
}

if (function_exists('set_time_limit')) {
    set_time_limit(0);
}
header('Content-Type: application/vnd.android.package-archive');
header('Content-Disposition: attachment; filename="LandPulse-Marketing-Studio.apk"');
header('Content-Length: ' . $apkSize);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
fpassthru($apk);
fclose($apk);
exit;
