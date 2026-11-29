<?php
declare(strict_types=1);

function quiz_config_path(): string
{
    return getenv('QUIZZ_CONFIG_FILE') ?: '/etc/quizz-standalone/config.json';
}

function quiz_installed(): bool
{
    return is_file(quiz_config_path());
}

function quiz_config(): array
{
    return json_decode(file_get_contents(quiz_config_path()), true, 32, JSON_THROW_ON_ERROR);
}

function quiz_connect(array $config, bool $selectDatabase = true): PDO
{
    $host = $config['host'];
    $port = (int) $config['port'];
    $database = $selectDatabase ? ';dbname=' . $config['database'] : '';
    return new PDO("mysql:host=$host;port=$port$database;charset=utf8mb4", $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function quiz_app_path(): string
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    return preg_replace('~(?:ajax/[^/]+|[^/]+\.php)$~D', '', $script) ?: '/';
}

function quiz_https(): bool
{
    return getenv('QUIZZ_HTTPS') === '1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
}

function quiz_require_install(): void
{
    if (!quiz_installed()) {
        http_response_code(503);
        exit;
    }
}

function quiz_password_hash(string $password): string
{
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Le mot de passe doit contenir entre 12 et 72 octets.');
    }
    return password_hash($password, PASSWORD_DEFAULT);
}
