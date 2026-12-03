<?php
require_once __DIR__ . '/_common.php';

lp_require_post();
lp_require_admin();
lp_require_admin_csrf();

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
