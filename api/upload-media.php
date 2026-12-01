<?php
require_once __DIR__ . '/_common.php';

$allowedOrigins = array(
    'https://landpulsemarketing.com',
    'https://www.landpulsemarketing.com',
    'https://localhost'
);
$origin = isset($_SERVER['HTTP_ORIGIN']) ? trim($_SERVER['HTTP_ORIGIN']) : '';
header('Vary: Origin');
if ($origin !== '') {
    if (!in_array($origin, $allowedOrigins, true)) {
        lp_json_response(403, array('error' => 'This app origin is not allowed to upload media.'));
    }
    header('Access-Control-Allow-Origin: ' . $origin);
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Max-Age: 3600');

if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

lp_require_post();
$forwardedProtocol = isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'])) : '';
$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ||
    (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) ||
    $forwardedProtocol === 'https';
if (!$isHttps) {
    lp_json_response(400, array('error' => 'Open the admin website over HTTPS before uploading media.'));
}

$authorization = isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : '';
if (!preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
    lp_json_response(401, array('error' => 'Sign in to the admin account before uploading media.'));
}

try {
    if (!lp_validate_firebase_admin(trim($matches[1]))) {
        lp_json_response(401, array('error' => 'Only signed-in LandPulse admins can upload media.'));
    }
} catch (Throwable $error) {
    error_log('Could not verify media upload admin: ' . $error->getMessage());
    lp_json_response(503, array('error' => 'Could not verify your admin session. Please sign in again and retry.'));
}

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if ($contentLength > 0) {
        lp_json_response(413, array('error' => 'Hostinger rejected the upload body. Increase PHP post_max_size and upload_max_filesize.'));
    }
    lp_json_response(400, array('error' => 'Choose an image or video file to upload.'));
}

$file = $_FILES['file'];
$uploadErrors = array(
    UPLOAD_ERR_INI_SIZE => array(413, 'File is larger than Hostinger upload_max_filesize.'),
    UPLOAD_ERR_FORM_SIZE => array(413, 'File is larger than the allowed upload size.'),
    UPLOAD_ERR_PARTIAL => array(400, 'File upload was interrupted. Please retry.'),
    UPLOAD_ERR_NO_FILE => array(400, 'Choose an image or video file to upload.'),
    UPLOAD_ERR_NO_TMP_DIR => array(500, 'Hostinger PHP temporary upload folder is unavailable.'),
    UPLOAD_ERR_CANT_WRITE => array(500, 'Hostinger could not write the uploaded file. Check hosting disk space and folder permissions.'),
    UPLOAD_ERR_EXTENSION => array(500, 'A PHP extension stopped the upload.')
);
$uploadError = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
if ($uploadError !== UPLOAD_ERR_OK) {
    $failure = isset($uploadErrors[$uploadError])
        ? $uploadErrors[$uploadError]
        : array(500, 'Hostinger could not accept this file.');
    lp_json_response($failure[0], array('error' => $failure[1]));
}

$maxBytes = 50 * 1024 * 1024;
if (!isset($file['size']) || (int) $file['size'] < 1 || (int) $file['size'] > $maxBytes) {
    lp_json_response(413, array('error' => 'Choose an image or video smaller than 50 MB.'));
}
if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
    lp_json_response(400, array('error' => 'The uploaded file could not be verified.'));
}

if (!function_exists('finfo_open')) {
    lp_json_response(503, array('error' => 'Enable the PHP Fileinfo extension in Hostinger to upload media.'));
}
$finfo = finfo_open(FILEINFO_MIME_TYPE);
if ($finfo === false) {
    lp_json_response(503, array('error' => 'Hostinger could not inspect the uploaded file type.'));
}
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$extensionsByMime = array(
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
    'image/avif' => 'avif',
    'image/heic' => 'heic',
    'image/heif' => 'heif',
    'video/mp4' => 'mp4',
    'video/webm' => 'webm',
    'video/quicktime' => 'mov',
    'video/ogg' => 'ogv',
    'video/mpeg' => 'mpeg',
    'video/3gpp' => '3gp',
    'video/x-matroska' => 'mkv'
);
if (!is_string($mimeType) || !isset($extensionsByMime[$mimeType])) {
    lp_json_response(415, array('error' => 'This image or video format is not supported. Try JPG, PNG, WebP, MP4, or WebM.'));
}

$uploadDirectory = dirname(__DIR__) . '/uploads/media';
if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
    error_log('Could not create the Hostinger media upload directory.');
    lp_json_response(500, array('error' => 'Hostinger could not create the media folder. Check folder permissions.'));
}

try {
    $filename = bin2hex(random_bytes(16)) . '.' . $extensionsByMime[$mimeType];
} catch (Throwable $error) {
    error_log('Could not generate a secure media filename: ' . $error->getMessage());
    lp_json_response(500, array('error' => 'Hostinger could not prepare a secure media filename.'));
}

$destination = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
if (!move_uploaded_file($file['tmp_name'], $destination)) {
    error_log('Could not move an uploaded media file into the Hostinger media folder.');
    lp_json_response(500, array('error' => 'Hostinger could not save the file. Check available disk space and folder permissions.'));
}

lp_json_response(201, array(
    'url' => 'https://landpulsemarketing.com/uploads/media/' . $filename,
    'size' => (int) $file['size'],
    'contentType' => $mimeType
));
