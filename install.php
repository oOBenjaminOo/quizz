<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
if (quiz_installed()) {
    header('Location: ./', true, 303);
    exit;
}
if (!quiz_https() && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Ouvrez la page d’installation en HTTPS.');
}
quiz_session_start();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? null;
    portal_check_csrf(is_string($token) ? $token : null);
    try {
        quiz_install($_POST);
        session_regenerate_id(true);
        $_SESSION = [];
        header('Location: ./?mode=login', true, 303);
        exit;
    } catch (DomainException $problem) {
        $error = $problem->getMessage();
    } catch (PDOException $problem) {
        $error = 'MariaDB a refusé une opération. Vérifiez l’adresse, les identifiants et les droits des comptes SQL.';
        error_log('Installation Quizz, code SQLSTATE : ' . $problem->getCode());
    } catch (Throwable $problem) {
        $error = 'L’installation a échoué. Vérifiez les journaux et les droits du dossier de configuration.';
        error_log('Installation Quizz, exception : ' . get_class($problem));
    }
}

function quiz_install(array $input): void
{
    $path = quiz_config_path();
    $directory = realpath(dirname($path));
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '.');
    if ($directory === false || !is_writable($directory) || $documentRoot === false
        || $directory === $documentRoot || str_starts_with($directory . '/', $documentRoot . '/')) {
        throw new DomainException('Préparez un dossier de configuration inscriptible situé hors de la racine web.');
    }
    $tokenFile = $directory . '/setup.token';
    $expected = is_readable($tokenFile) ? trim(file_get_contents($tokenFile)) : '';
    $token = $input['setup_token'] ?? '';
    if (strlen($expected) < 32 || !is_string($token) || !hash_equals($expected, trim($token))) {
        throw new DomainException('Le code d’installation est absent ou incorrect.');
    }

    $host = trim((string) ($input['host'] ?? ''));
    $database = trim((string) ($input['database'] ?? ''));
    $port = filter_var($input['port'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if (!preg_match('/^[A-Za-z0-9_.:-]{1,253}$/D', $host) || !$port || !preg_match('/^[A-Za-z0-9_]{1,64}$/D', $database)) {
        throw new DomainException('Vérifiez l’hôte, le port et le nom de la base (lettres, chiffres et soulignés).');
    }
    $create = ($input['database_mode'] ?? '') === 'create';
    $username = quiz_text($input['username'] ?? null, 80);
    $admin = quiz_text($input['admin_username'] ?? null, 80);
    $adminName = quiz_text($input['admin_name'] ?? null, 100);
    $adminPassword = (string) ($input['admin_password'] ?? '');
    $hash = quiz_password_hash($adminPassword);
    $config = ['host' => $host, 'port' => $port, 'database' => $database,
        'username' => $username, 'password' => (string) ($input['password'] ?? '')];
    $setup = $config;
    if (trim((string) ($input['setup_username'] ?? '')) !== '') {
        $setup['username'] = quiz_text($input['setup_username'], 80);
        $setup['password'] = (string) ($input['setup_password'] ?? '');
    }

    $lock = fopen($directory . '/install.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Verrou indisponible.');
    }
    $staged = null;
    try {
        if (quiz_installed()) {
            throw new DomainException('Quizz est déjà installé.');
        }
        $staged = tempnam($directory, '.quizz-');
        if (!$staged || !chmod($staged, 0600)
            || file_put_contents($staged, json_encode($config, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)) === false) {
            throw new RuntimeException('Configuration non écrite.');
        }
        $db = quiz_connect($setup, !$create);
        if ($create) {
            $db->exec('CREATE DATABASE IF NOT EXISTS ' . chr(96) . $database . chr(96) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $db->exec('USE ' . chr(96) . $database . chr(96));
        }
        $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        $marker = hash('sha256', $expected);
        if (!$tables) {
            $db->exec("CREATE TABLE quizz_setup (id TINYINT UNSIGNED PRIMARY KEY, signature CHAR(64) NOT NULL) ENGINE=InnoDB");
            quiz_query($db, 'INSERT INTO quizz_setup (id,signature) VALUES (1,?)', [$marker]);
        } elseif (!in_array('quizz_setup', $tables, true)
            || !hash_equals($marker, (string) quiz_query($db, 'SELECT signature FROM quizz_setup WHERE id=1')->fetchColumn())) {
            throw new DomainException('Choisissez une base dédiée et vide, ou reprenez l’installation avec le même code d’installation.');
        }
        $schema = file_get_contents(__DIR__ . '/ops/schema.sql');
        $schema = preg_replace('/^\s*--[^\r\n]*$/m', '', $schema);
        foreach (explode(';', $schema) as $statement) {
            if (trim($statement) !== '') {
                $db->exec($statement);
            }
        }

        $runtime = quiz_connect($config);
        // Check the runtime account before enabling the application.
        $runtime->beginTransaction();
        try {
            $runtime->query('SELECT id FROM permissions LIMIT 1');
            $runtime->exec("INSERT INTO quiz_settings (id,public_url,updated_by) VALUES (254,'','installation')");
            $runtime->exec("UPDATE quiz_settings SET updated_by='installation-verified' WHERE id=254");
            $runtime->exec("DELETE FROM quiz_settings WHERE id=254");
        } finally {
            $runtime->rollBack();
        }
        $db->beginTransaction();
        try {
            $existing = quiz_query($db, 'SELECT id,username,password_hash FROM users LIMIT 1 FOR UPDATE')->fetch();
            if ($existing && ($existing['username'] !== $admin || !password_verify($adminPassword, $existing['password_hash']))) {
                throw new DomainException('Pour reprendre une installation interrompue, utilisez les identifiants du premier administrateur.');
            }
            if (!$existing) {
                quiz_query($db, 'INSERT INTO users (username,first_name,password_hash) VALUES (?,?,?)', [$admin, $adminName, $hash]);
                quiz_query($db, 'INSERT INTO user_permissions (user_id,permission_id) SELECT ?,id FROM permissions', [$db->lastInsertId()]);
            }
            $db->commit();
        } catch (Throwable $problem) {
            if ($db->inTransaction()) $db->rollBack();
            throw $problem;
        }
        if (!rename($staged, $path)) {
            throw new RuntimeException('Configuration non activée.');
        }
    } finally {
        if (is_string($staged) && is_file($staged)) unlink($staged);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Installation de Quizz</title>
    <link rel="icon" type="image/png" sizes="64x64" href="images/quizz-icon.png?v=2">
    <link rel="stylesheet" href="config/quiz.css">
</head>
<body>
<header><strong>Quizz</strong></header>
<main><section>
    <h1>Installer Quizz</h1>
    <?php if ($error): ?><p class="login-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES) ?></p><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(portal_csrf_token(), ENT_QUOTES) ?>">
        <p><label>Code d’installation <input type="password" name="setup_token" required autocomplete="off"></label></p>
        <fieldset>
            <legend>Base MariaDB</legend>
            <p><label>Adresse <input name="host" value="127.0.0.1" required></label></p>
            <p><label>Port <input type="number" name="port" value="3306" min="1" max="65535" required></label></p>
            <p><label>Nom de la base <input name="database" value="quizz" pattern="[A-Za-z0-9_]{1,64}" required></label></p>
            <p><label>Installation <select name="database_mode"><option value="existing">Utiliser une base existante et créer ses tables</option><option value="create">Créer la base et ses tables</option></select></label></p>
            <p><label>Utilisateur MariaDB de l’application <input name="username" required autocomplete="off"></label></p>
            <p><label>Mot de passe MariaDB <input type="password" name="password" autocomplete="off"></label></p>
            <details>
                <summary>Compte MariaDB distinct pour l’installation</summary>
                <p>À renseigner si le compte de l’application ne dispose pas des droits de création.</p>
                <p><label>Utilisateur d’installation <input name="setup_username" autocomplete="off"></label></p>
                <p><label>Mot de passe d’installation <input type="password" name="setup_password" autocomplete="off"></label></p>
            </details>
        </fieldset>
        <fieldset>
            <legend>Premier administrateur</legend>
            <p><label>Prénom ou nom affiché <input name="admin_name" maxlength="100" required></label></p>
            <p><label>Identifiant <input name="admin_username" maxlength="80" required autocomplete="username"></label></p>
            <p><label>Mot de passe <input type="password" name="admin_password" minlength="12" maxlength="72" required autocomplete="new-password"></label></p>
        </fieldset>
        <button type="submit">Installer Quizz</button>
    </form>
</section></main>
</body></html>
