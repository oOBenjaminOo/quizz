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
if (!quiz_can('quizz.users.manage')) {
    http_response_code(403);
    exit;
}
$csrf = $_POST['csrf_token'] ?? null;
portal_check_csrf(is_string($csrf) ? $csrf : null);
$db = quiz_db();
$actor = (int) quiz_host();

try {
    $action = $_POST['action'] ?? '';
    $given = $_POST['permissions'] ?? [];
    if (!is_array($given)) {
        throw new DomainException('Permissions invalides.');
    }
    $db->beginTransaction();
    // Serialize updates to permission grants, including checks on the acting account.
    $db->query("SELECT id FROM permissions WHERE slug='quizz.users.manage' FOR UPDATE")->fetch();
    if (!quiz_query($db, "SELECT 1 FROM users u JOIN user_permissions up ON up.user_id=u.id
        JOIN permissions p ON p.id=up.permission_id WHERE u.id=? AND u.active=1 AND p.slug='quizz.users.manage'", [$actor])->fetchColumn()) {
        throw new DomainException('Votre autorisation a été retirée.');
    }
    $catalogue = array_column($db->query('SELECT id,slug FROM permissions')->fetchAll(), 'id', 'slug');
    $grants = [];
    foreach ($given as $slug) {
        if (!is_string($slug) || !isset($catalogue[$slug])) {
            throw new DomainException('Permission inconnue.');
        }
        $grants[$slug] = $catalogue[$slug];
    }

    if ($action === 'create') {
        $username = quiz_text($_POST['username'] ?? null, 80);
        $name = quiz_text($_POST['name'] ?? null, 100);
        $hash = quiz_password_hash((string) ($_POST['password'] ?? ''));
        if (quiz_query($db, 'SELECT id FROM users WHERE username=?', [$username])->fetchColumn()) {
            throw new DomainException('Cet identifiant est déjà utilisé.');
        }
        quiz_query($db, 'INSERT INTO users (username,first_name,password_hash) VALUES (?,?,?)', [$username, $name, $hash]);
        $target = (int) $db->lastInsertId();
    } elseif ($action === 'update' || $action === 'delete') {
        $target = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$target || !quiz_query($db, 'SELECT id FROM users WHERE id=? FOR UPDATE', [$target])->fetchColumn()) {
            throw new DomainException('Compte introuvable.');
        }
        if ($action === 'delete') {
            if ($target === $actor) {
                throw new DomainException('Vous ne pouvez pas supprimer votre propre compte.');
            }
            quiz_query($db, 'UPDATE questionnaires SET owner_subject=? WHERE owner_subject=?', [(string) $actor, (string) $target]);
            quiz_query($db, 'UPDATE sessions SET owner_subject=? WHERE owner_subject=?', [(string) $actor, (string) $target]);
            quiz_query($db, 'DELETE FROM user_permissions WHERE user_id=?', [$target]);
            quiz_query($db, 'DELETE FROM users WHERE id=?', [$target]);
        } else {
            $name = quiz_text($_POST['name'] ?? null, 100);
            if ($target === $actor) {
                quiz_query($db, 'UPDATE users SET first_name=? WHERE id=?', [$name, $target]);
            } else {
                $active = isset($_POST['active']) ? 1 : 0;
                quiz_query($db, 'UPDATE users SET first_name=?,session_version=session_version+(active<>?),active=? WHERE id=?',
                    [$name, $active, $active, $target]);
            }
            $password = (string) ($_POST['password'] ?? '');
            if ($password !== '') {
                quiz_query($db, 'UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?', [quiz_password_hash($password), $target]);
            }
        }
    } else {
        throw new DomainException('Action inconnue.');
    }

    if ($action !== 'delete' && $target !== $actor) {
        if (isset($grants['quizz.history.delete_all']) && !isset($grants['quizz.history.view_all'])) {
            throw new DomainException('Impossible d’autoriser la suppression des séances des autres animateurs. Il manque la permission « Voir l’historique de toutes les séances ».');
        }
        quiz_query($db, 'DELETE FROM user_permissions WHERE user_id=?', [$target]);
        foreach ($grants as $permission) {
            quiz_query($db, 'INSERT INTO user_permissions (user_id,permission_id) VALUES (?,?)', [$target, $permission]);
        }
    }
    $db->commit();
    $_SESSION['quizz_users_notice'] = [true, match ($action) {
        'create' => 'Compte créé.',
        'delete' => 'Compte supprimé.',
        default => 'Compte enregistré.',
    }];
} catch (Throwable $problem) {
    if ($db->inTransaction()) $db->rollBack();
    if (!$problem instanceof DomainException) error_log('Gestion des comptes Quizz : ' . get_class($problem));
    $_SESSION['quizz_users_notice'] = [false, $problem instanceof DomainException ? $problem->getMessage() : 'L’opération sur ce compte a échoué.'];
}
header('Location: ../?mode=users', true, 303);
