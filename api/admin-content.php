<?php
require_once __DIR__ . '/_common.php';

$documents = array(
    'site' => dirname(__DIR__) . '/content/site.json',
    'properties' => dirname(__DIR__) . '/content/properties.json',
    'premium-projects' => dirname(__DIR__) . '/PremiumProjects/inventory.json',
    'social-links' => dirname(__DIR__) . '/content/social-links.json',
    'team-ceo' => dirname(__DIR__) . '/content/team/ceo.json',
    'team-manager' => dirname(__DIR__) . '/content/team/manager.json',
    'team-sales-executive' => dirname(__DIR__) . '/content/team/sales-executive.json'
);

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] === 'GET') {
    lp_require_admin();
    $documentId = isset($_GET['id']) ? (string) $_GET['id'] : '';
    if (!isset($documents[$documentId])) {
        lp_json_response(400, array('error' => 'Choose a valid content document.'));
    }
    $contents = file_get_contents($documents[$documentId]);
    if ($contents === false) {
        error_log('Could not read the admin content file for ' . $documentId . '.');
        lp_json_response(500, array('error' => 'Could not read this content file.'));
    }
    $content = json_decode($contents);
    if ((!is_array($content) && !is_object($content)) || json_last_error() !== JSON_ERROR_NONE) {
        error_log('The admin content file for ' . $documentId . ' is not valid JSON.');
        lp_json_response(500, array('error' => 'This content file contains invalid JSON.'));
    }
    lp_json_response(200, array('content' => $content));
}

lp_require_post();
lp_require_admin();
lp_require_admin_csrf();
$request = lp_read_json_body(2 * 1024 * 1024, false);
if (!is_object($request)) {
    lp_json_response(400, array('error' => 'Request body must be a JSON object.'));
}
$documentId = isset($request->id) && is_string($request->id) ? $request->id : '';
if (!isset($documents[$documentId]) || !isset($request->content) ||
    (!is_array($request->content) && !is_object($request->content))) {
    lp_json_response(400, array('error' => 'Choose a valid content document and JSON object or array.'));
}

$encoded = json_encode($request->content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($encoded === false) {
    lp_json_response(400, array('error' => 'Content could not be encoded as valid JSON.'));
}
$encoded .= PHP_EOL;

$privateDirectory = __DIR__ . '/private';
$backupDirectory = $privateDirectory . '/content-backups';
if (!is_dir($backupDirectory) && !mkdir($backupDirectory, 0700, true) && !is_dir($backupDirectory)) {
    error_log('Could not create the private content backup directory.');
    lp_json_response(500, array('error' => 'Could not prepare a private backup before publishing.'));
}
if (!chmod($backupDirectory, 0700)) {
    error_log('Could not secure the private content backup directory.');
    lp_json_response(500, array('error' => 'Could not secure the backup directory. No changes were published.'));
}

$lock = fopen($privateDirectory . '/content-publish.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX)) {
    if (is_resource($lock)) {
        fclose($lock);
    }
    error_log('Could not lock content publishing.');
    lp_json_response(500, array('error' => 'Could not safely publish content. Please retry.'));
}

$destination = $documents[$documentId];
$previous = file_get_contents($destination);
if ($previous === false) {
    flock($lock, LOCK_UN);
    fclose($lock);
    error_log('Could not read existing content before publishing ' . $documentId . '.');
    lp_json_response(500, array('error' => 'Could not create a backup of the current content.'));
}

try {
    $backupName = $documentId . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.json';
} catch (Throwable $error) {
    flock($lock, LOCK_UN);
    fclose($lock);
    error_log('Could not generate a private backup filename: ' . $error->getMessage());
    lp_json_response(500, array('error' => 'Could not create a backup before publishing.'));
}
$backupPath = $backupDirectory . '/' . $backupName;
if (file_put_contents($backupPath, $previous, LOCK_EX) === false) {
    flock($lock, LOCK_UN);
    fclose($lock);
    error_log('Could not write a private content backup for ' . $documentId . '.');
    lp_json_response(500, array('error' => 'Could not create a backup before publishing. No changes were published.'));
}
if (!chmod($backupPath, 0600)) {
    unlink($backupPath);
    flock($lock, LOCK_UN);
    fclose($lock);
    error_log('Could not secure the private content backup for ' . $documentId . '.');
    lp_json_response(500, array('error' => 'Could not secure the backup before publishing. No changes were published.'));
}

$temporaryPath = tempnam(dirname($destination), '.lp-content-');
if ($temporaryPath === false || file_put_contents($temporaryPath, $encoded, LOCK_EX) === false ||
    !rename($temporaryPath, $destination)) {
    if (is_string($temporaryPath) && is_file($temporaryPath)) {
        unlink($temporaryPath);
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    error_log('Could not atomically publish content for ' . $documentId . '.');
    lp_json_response(500, array('error' => 'Could not publish content. The previous version is backed up.'));
}
@chmod($destination, 0644);
flock($lock, LOCK_UN);
fclose($lock);

lp_json_response(200, array('published' => true, 'backup' => $backupName));
