<?php
require_once __DIR__ . '/_common.php';

header('Cache-Control: no-store');

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] === 'GET') {
    lp_start_admin_session();
    $email = isset($_SESSION['admin_email']) && is_string($_SESSION['admin_email'])
        ? strtolower($_SESSION['admin_email'])
        : '';
    $users = lp_admin_users();
    $authenticated = $email !== '' && isset($users[$email]);
    lp_json_response(200, array(
        'authenticated' => $authenticated,
        'email' => $authenticated ? $email : null,
        'csrfToken' => lp_admin_csrf_token()
    ));
}

lp_require_post();
lp_start_admin_session();
lp_require_admin_csrf();
$request = lp_read_json_body(4096);
$action = isset($request['action']) && is_string($request['action']) ? $request['action'] : '';

if ($action === 'login') {
    $users = lp_admin_users();
    $email = isset($request['email']) && is_string($request['email']) ? strtolower(trim($request['email'])) : '';
    $password = isset($request['password']) && is_string($request['password']) ? $request['password'] : '';
    if (lp_admin_login_rate_limit(null)) {
        lp_json_response(429, array('error' => 'Too many sign-in attempts. Try again in 15 minutes.'));
    }
    $dummyHash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
    $passwordHash = isset($users[$email]) ? $users[$email] : $dummyHash;
    if ($email === '' || $password === '' || !password_verify($password, $passwordHash) || !isset($users[$email])) {
        if (lp_admin_login_rate_limit(true)) {
            lp_json_response(429, array('error' => 'Too many sign-in attempts. Try again in 15 minutes.'));
        }
        lp_json_response(401, array('error' => 'Email or password is incorrect.'));
    }
    lp_admin_login_rate_limit(false);

    if (!session_regenerate_id(true)) {
        lp_json_response(500, array('error' => 'Could not establish a secure admin session.'));
    }
    try {
        $csrfToken = bin2hex(random_bytes(32));
    } catch (Throwable $error) {
        error_log('Could not generate an admin CSRF token after login: ' . $error->getMessage());
        lp_json_response(500, array('error' => 'Could not establish a secure admin session.'));
    }
    $_SESSION = array(
        'admin_email' => $email,
        'csrf_token' => $csrfToken
    );
    lp_json_response(200, array(
        'authenticated' => true,
        'email' => $email,
        'csrfToken' => $_SESSION['csrf_token']
    ));
}

if ($action === 'logout') {
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', array(
            'expires' => time() - 42000,
            'path' => $params['path'],
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict'
        ));
    }
    session_destroy();
    lp_json_response(200, array('authenticated' => false));
}

lp_json_response(400, array('error' => 'Choose a valid admin action.'));
