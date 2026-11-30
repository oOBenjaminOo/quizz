<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';
quiz_require_install();
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$token = $_POST['csrf_token'] ?? null;
portal_check_csrf(is_string($token) ? $token : null);

$action = $_POST['action'] ?? '';
if ($action === 'logout') {
    portal_auth_logout();
    header('Location: ../', true, 303);
    exit;
}
if ($action !== 'login') {
    http_response_code(400);
    exit;
}

$mode = $_POST['mode'] ?? 'host';
if (!in_array($mode, ['host', 'screen', 'settings', 'admin', 'history', 'sessions', 'login', 'users'], true)) {
    $mode = 'host';
}
$code = $_POST['code'] ?? '';
$destination = '../?mode=' . $mode;
$section = $_POST['section'] ?? '';
if ($mode === 'admin' && in_array($section, ['general', 'qr', 'exams'], true)) {
    $destination .= '&section=' . $section;
}
if (is_string($code) && preg_match('/^[A-F0-9]{12}$/D', $code)) {
    $destination .= '&code=' . $code;
}

if (quiz_host() === null) {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    if (!is_string($username) || !is_string($password) || !portal_auth_attempt_login($username, $password)) {
        $_SESSION['quiz_login_error'] = 'Identifiant ou mot de passe incorrect.';
        header('Location: ' . $destination, true, 303);
        exit;
    }
}
header('Location: ' . ($mode === 'login' ? '../' : $destination), true, 303);
