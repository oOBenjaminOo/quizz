<?php
declare(strict_types=1);

function quiz_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('quizz_standalone');
    session_set_cookie_params([
        'path' => quiz_app_path(), 'secure' => quiz_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

function portal_auth_current_user(): ?array
{
    static $users = [];
    quiz_session_start();
    $id = (int) ($_SESSION['user_id'] ?? 0);
    if (!$id) {
        return null;
    }
    if (!array_key_exists($id, $users)) {
        $version = $_SESSION['user_session_version'] ?? null;
        $users[$id] = is_int($version)
            ? (quiz_query(quiz_db(), 'SELECT id,username,first_name,last_name FROM users
                WHERE id=? AND active=1 AND session_version=?', [$id, $version])->fetch() ?: null)
            : null;
        if ($users[$id] === null) {
            unset($_SESSION['user_id'], $_SESSION['user_session_version']);
        }
    }
    return $users[$id];
}

function portal_auth_is_logged_in(): bool
{
    return portal_auth_current_user() !== null;
}

function portal_auth_has_permission(string $slug): bool
{
    $user = portal_auth_current_user();
    return $user !== null && (bool) quiz_query(quiz_db(), 'SELECT 1 FROM user_permissions up
        JOIN permissions p ON p.id=up.permission_id WHERE up.user_id=? AND p.slug=?', [$user['id'], $slug])->fetchColumn();
}

function portal_csrf_token(): string
{
    quiz_session_start();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function portal_check_csrf(?string $token): void
{
    if (!hash_equals(portal_csrf_token(), $token ?? '')) {
        http_response_code(403);
        exit('Formulaire expiré. Rechargez la page.');
    }
}

function quiz_attempts_available(PDO $db, string $key, int $limit): bool
{
    $attempts = quiz_query($db, 'SELECT attempts FROM login_attempts
        WHERE client_key=? AND window_at > UTC_TIMESTAMP()-INTERVAL 5 MINUTE', [$key])->fetchColumn();
    return (int) $attempts < $limit;
}

function quiz_record_attempt(PDO $db, string $key): void
{
    quiz_query($db, 'INSERT INTO login_attempts (client_key, attempts, window_at, last_at)
        VALUES (?,1,UTC_TIMESTAMP(),UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE attempts=IF(window_at <= UTC_TIMESTAMP()-INTERVAL 5 MINUTE,1,LEAST(attempts+1,1000)),
            window_at=IF(window_at <= UTC_TIMESTAMP()-INTERVAL 5 MINUTE,UTC_TIMESTAMP(),window_at), last_at=UTC_TIMESTAMP()', [$key]);
}

function quiz_take_login_attempt(PDO $db, string $key, int $limit): bool
{
    quiz_record_attempt($db, $key);
    return quiz_attempts_available($db, $key, $limit + 1);
}

function portal_auth_attempt_login(string $username, string $password): bool
{
    quiz_session_start();
    $db = quiz_db();
    quiz_query($db, 'DELETE FROM login_attempts WHERE last_at < UTC_TIMESTAMP()-INTERVAL 1 DAY');
    $ipKey = hash('sha256', 'login-ip:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    if (!quiz_take_login_attempt($db, $ipKey, 60)) {
        return false;
    }

    $user = quiz_query($db, 'SELECT id,password_hash,session_version FROM users WHERE username=? AND active=1', [$username])->fetch();
    $accountKey = $user ? hash('sha256', 'login-account:' . $user['id']) : null;
    if ($accountKey !== null && !quiz_take_login_attempt($db, $accountKey, 15)) {
        return false;
    }
    if (strlen($password) > 72 || str_contains($password, "\0")
        || !password_verify($password, $user['password_hash'] ?? '$2y$10$Qv8NKqogB4jvzb6aOe15Ge1pBVKfbNLd4vqOyJQTQ4l3ON7HwxuFe') || !$user) {
        return false;
    }

    quiz_query($db, 'DELETE FROM login_attempts WHERE client_key=?', [$accountKey]);
    session_regenerate_id(true);
    $_SESSION = ['user_id' => (int) $user['id'], 'user_session_version' => (int) $user['session_version']];
    return true;
}

function portal_auth_logout(): void
{
    quiz_session_start();
    $_SESSION = [];
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => quiz_app_path(), 'secure' => quiz_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_destroy();
}
