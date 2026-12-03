<?php

function lp_json_response($status, $payload)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function lp_load_config()
{
    if (!defined('LP_AI_BOOTSTRAP')) {
        define('LP_AI_BOOTSTRAP', true);
    }

    $config = __DIR__ . '/config.php';
    if (!is_file($config)) {
        lp_json_response(503, array(
            'error' => 'Private API configuration is missing. Hostinger par api/config.php setup karein.'
        ));
    }

    require_once $config;
}

function lp_is_https()
{
    $forwardedProtocol = isset($_SERVER['HTTP_X_FORWARDED_PROTO']) ? strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'])) : '';
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) ||
        $forwardedProtocol === 'https';
}

function lp_require_https()
{
    if (!lp_is_https()) {
        lp_json_response(400, array('error' => 'Open the admin website over HTTPS.'));
    }
}

function lp_admin_users()
{
    if (!defined('LP_ADMIN_USERS') || !is_array(LP_ADMIN_USERS)) {
        lp_json_response(503, array('error' => 'Admin accounts are not configured. Set password hashes for LP_ADMIN_USERS in api/config.php.'));
    }

    $users = array();
    foreach (LP_ADMIN_USERS as $email => $passwordHash) {
        $passwordInfo = is_string($passwordHash) ? password_get_info($passwordHash) : array();
        if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) &&
            is_string($passwordHash) && !empty($passwordInfo['algo'])) {
            $users[strtolower($email)] = $passwordHash;
        }
    }
    if (!$users) {
        lp_json_response(503, array('error' => 'No valid admin accounts are configured. Add an email and password_hash() value to LP_ADMIN_USERS in api/config.php.'));
    }
    return $users;
}

function lp_start_admin_session()
{
    lp_require_https();
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    session_name('LPADMINSESSID');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict'
    ));
    if (!session_start()) {
        lp_json_response(500, array('error' => 'Could not start the admin session.'));
    }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
}

function lp_admin_csrf_token()
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        try {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        } catch (Throwable $error) {
            error_log('Could not generate an admin CSRF token: ' . $error->getMessage());
            lp_json_response(500, array('error' => 'Could not prepare the admin session.'));
        }
    }
    return $_SESSION['csrf_token'];
}

function lp_require_admin()
{
    lp_start_admin_session();
    $users = lp_admin_users();
    $email = isset($_SESSION['admin_email']) && is_string($_SESSION['admin_email'])
        ? strtolower($_SESSION['admin_email'])
        : '';
    if ($email === '' || !isset($users[$email])) {
        lp_json_response(401, array('error' => 'Sign in to the admin account and retry.'));
    }
    lp_admin_csrf_token();
    return $email;
}

function lp_require_admin_csrf()
{
    $expected = lp_admin_csrf_token();
    $provided = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? (string) $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    if ($provided === '' || !hash_equals($expected, $provided)) {
        lp_json_response(403, array('error' => 'Admin session verification failed. Reload the page and retry.'));
    }
}

function lp_admin_login_rate_limit($failed)
{
    $privateDirectory = __DIR__ . '/private';
    if (!is_dir($privateDirectory) && !mkdir($privateDirectory, 0700, true) && !is_dir($privateDirectory)) {
        error_log('Could not create the private admin login state directory.');
        lp_json_response(503, array('error' => 'Admin sign-in is temporarily unavailable.'));
    }

    $lock = fopen($privateDirectory . '/admin-login.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        error_log('Could not lock admin login state.');
        lp_json_response(503, array('error' => 'Admin sign-in is temporarily unavailable.'));
    }

    $statePath = $privateDirectory . '/admin-login-attempts.json';
    $state = array();
    if (is_file($statePath)) {
        $storedState = file_get_contents($statePath);
        $decodedState = $storedState === false ? null : json_decode($storedState, true);
        if (!is_array($decodedState) || json_last_error() !== JSON_ERROR_NONE) {
            flock($lock, LOCK_UN);
            fclose($lock);
            error_log('The private admin login state file is invalid.');
            lp_json_response(503, array('error' => 'Admin sign-in is temporarily unavailable.'));
        }
        $state = $decodedState;
    }

    $remoteAddress = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
    $addressKey = hash('sha256', $remoteAddress);
    $now = time();
    $entry = isset($state[$addressKey]) && is_array($state[$addressKey])
        ? $state[$addressKey]
        : array('count' => 0, 'started' => $now, 'blockedUntil' => 0);
    $blocked = isset($entry['blockedUntil']) && (int) $entry['blockedUntil'] > $now;

    if ($failed === null) {
        flock($lock, LOCK_UN);
        fclose($lock);
        return $blocked;
    }
    if ($blocked) {
        flock($lock, LOCK_UN);
        fclose($lock);
        return true;
    }
    if ($failed) {
        if (!isset($entry['started']) || $now - (int) $entry['started'] >= 900) {
            $entry = array('count' => 0, 'started' => $now, 'blockedUntil' => 0);
        }
        $entry['count'] = isset($entry['count']) ? (int) $entry['count'] + 1 : 1;
        if ($entry['count'] >= 8) {
            $entry['blockedUntil'] = $now + 900;
        }
        $state[$addressKey] = $entry;
    } else {
        unset($state[$addressKey]);
    }

    foreach ($state as $key => $savedEntry) {
        if (!is_array($savedEntry) ||
            (isset($savedEntry['started']) && $now - (int) $savedEntry['started'] >= 900 &&
                (!isset($savedEntry['blockedUntil']) || (int) $savedEntry['blockedUntil'] <= $now))) {
            unset($state[$key]);
        }
    }
    $encodedState = json_encode($state);
    $temporaryPath = tempnam($privateDirectory, '.login-state-');
    if ($encodedState === false || $temporaryPath === false ||
        file_put_contents($temporaryPath, $encodedState, LOCK_EX) === false ||
        !rename($temporaryPath, $statePath)) {
        if (is_string($temporaryPath) && is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
        error_log('Could not save private admin login state.');
        lp_json_response(503, array('error' => 'Admin sign-in is temporarily unavailable.'));
    }
    @chmod($statePath, 0600);
    flock($lock, LOCK_UN);
    fclose($lock);
    return $blocked;
}

function lp_require_post()
{
    if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        lp_json_response(405, array('error' => 'Use POST for this request.'));
    }
}

function lp_read_json_body($maxBytes, $associative = true)
{
    $body = file_get_contents('php://input');
    if ($body === false || $body === '') {
        lp_json_response(400, array('error' => 'Request body is required.'));
    }
    if (strlen($body) > $maxBytes) {
        lp_json_response(413, array('error' => 'Request body is too large.'));
    }

    $request = json_decode($body, $associative);
    if (!is_array($request) && !is_object($request)) {
        lp_json_response(400, array('error' => 'Request body must be valid JSON.'));
    }
    return $request;
}

function lp_text_length($text)
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }
    $matches = array();
    return preg_match_all('/./us', $text, $matches);
}

function lp_http_request($url, $headers, $payload = null, $method = 'POST', $timeout = 35)
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP cURL extension is not enabled on this hosting plan.');
    }

    $options = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $timeout
    );
    if ($payload !== null) {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw new RuntimeException('Could not encode the provider request.');
        }
        $options[CURLOPT_POSTFIELDS] = $encoded;
    }

    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Could not start the provider request.');
    }
    curl_setopt_array($curl, $options);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($body === false) {
        throw new RuntimeException($error !== '' ? $error : 'Provider request failed.');
    }
    return array('status' => $status, 'body' => $body);
}

function lp_decode_provider_response($response)
{
    $result = json_decode($response['body'], true);
    if (!is_array($result)) {
        throw new RuntimeException('AI provider returned invalid JSON.');
    }
    return $result;
}

function lp_ai_providers()
{
    $providers = array();
    if (defined('LP_GEMINI_API_KEY') && LP_GEMINI_API_KEY !== '' && LP_GEMINI_API_KEY !== 'PASTE_GEMINI_API_KEY_HERE') {
        $model = defined('LP_GEMINI_MODEL') ? LP_GEMINI_MODEL : 'gemini-2.5-flash';
        $providers[] = array(
            'name' => 'Gemini',
            'type' => 'gemini',
            'url' => 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent',
            'key' => LP_GEMINI_API_KEY
        );
    }
    if (defined('LP_GROQ_API_KEY') && LP_GROQ_API_KEY !== '') {
        $providers[] = array(
            'name' => 'Groq',
            'type' => 'openai',
            'url' => 'https://api.groq.com/openai/v1/chat/completions',
            'key' => LP_GROQ_API_KEY,
            'model' => defined('LP_GROQ_MODEL') ? LP_GROQ_MODEL : 'llama-3.3-70b-versatile'
        );
    }
    if (defined('LP_OPENAI_API_KEY') && LP_OPENAI_API_KEY !== '') {
        $providers[] = array(
            'name' => 'OpenAI',
            'type' => 'openai',
            'url' => 'https://api.openai.com/v1/chat/completions',
            'key' => LP_OPENAI_API_KEY,
            'model' => defined('LP_OPENAI_MODEL') ? LP_OPENAI_MODEL : 'gpt-4o-mini'
        );
    }
    return $providers;
}

function lp_provider_request($provider, $messages, $maxTokens, $temperature)
{
    if ($provider['type'] === 'gemini') {
        $system = '';
        $contents = array();
        foreach ($messages as $message) {
            if ($message['role'] === 'system') {
                $system = $message['content'];
                continue;
            }
            $contents[] = array(
                'role' => $message['role'] === 'assistant' ? 'model' : 'user',
                'parts' => array(array('text' => $message['content']))
            );
        }
        $payload = array(
            'contents' => $contents,
            'generationConfig' => array(
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens
            )
        );
        if ($system !== '') {
            $payload['systemInstruction'] = array('parts' => array(array('text' => $system)));
        }
        $headers = array('x-goog-api-key: ' . $provider['key'], 'Content-Type: application/json');
    } else {
        $payload = array(
            'model' => $provider['model'],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'messages' => $messages
        );
        $headers = array('Authorization: Bearer ' . $provider['key'], 'Content-Type: application/json');
    }

    $response = lp_http_request($provider['url'], $headers, $payload);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        error_log($provider['name'] . ' returned HTTP ' . $response['status'] . '.');
        return null;
    }

    $result = lp_decode_provider_response($response);
    if ($provider['type'] === 'gemini') {
        $parts = isset($result['candidates'][0]['content']['parts']) && is_array($result['candidates'][0]['content']['parts'])
            ? $result['candidates'][0]['content']['parts']
            : array();
        $content = '';
        foreach ($parts as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $content .= $part['text'];
            }
        }
        return trim($content);
    }

    $content = isset($result['choices'][0]['message']['content']) ? $result['choices'][0]['message']['content'] : '';
    return is_string($content) ? trim($content) : '';
}

function lp_require_ai_provider()
{
    $providers = lp_ai_providers();
    if (!$providers) {
        lp_json_response(503, array('error' => 'Set a valid AI provider key in api/config.php.'));
    }
    return $providers;
}

lp_load_config();
