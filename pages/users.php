<?php
if (($mode ?? '') !== 'users' || !$canManageUsers) {
    http_response_code(403);
    exit;
}
$database = quiz_db();
$accounts = $database->query('SELECT id,username,first_name,active FROM users ORDER BY username')->fetchAll();
$permissions = $database->query('SELECT id,slug,label FROM permissions ORDER BY label')->fetchAll();
$assigned = [];
foreach ($database->query('SELECT user_id,permission_id FROM user_permissions') as $grant) {
    $assigned[$grant['user_id']][$grant['permission_id']] = true;
}
$feedback = $_SESSION['quizz_users_notice'] ?? null;
unset($_SESSION['quizz_users_notice']);
$csrf = portal_csrf_token();
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section>
    <h1>Utilisateurs</h1>
    <?php if ($feedback): ?><p role="status" class="<?= $feedback[0] ? '' : 'login-error' ?>"><?= $escape($feedback[1]) ?></p><?php endif; ?>
    <details>
        <summary>Créer un compte</summary>
        <form method="post" action="ajax/users.php">
            <input type="hidden" name="csrf_token" value="<?= $escape($csrf) ?>">
            <label>Identifiant <input name="username" maxlength="80" required autocomplete="off"></label>
            <label>Nom affiché <input name="name" maxlength="100" required></label>
            <label>Mot de passe <input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
            <fieldset><legend>Permissions</legend>
                <?php foreach ($permissions as $permission): ?>
                    <label><input type="checkbox" name="permissions[]" value="<?= $escape($permission['slug']) ?>"> <?= $escape($permission['label']) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <button type="submit" name="action" value="create">Créer le compte</button>
        </form>
    </details>
    <?php foreach ($accounts as $account): ?>
        <?php $own = (int) $account['id'] === (int) $quizUser['id']; ?>
        <details>
            <summary><?= $escape($account['username']) ?><?= $account['active'] ? '' : ' (désactivé)' ?></summary>
            <form method="post" action="ajax/users.php">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
                <label>Nom affiché <input name="name" value="<?= $escape($account['first_name']) ?>" maxlength="100" required></label>
                <label>Nouveau mot de passe (facultatif) <input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password"></label>
                <?php if (!$own): ?><label><input type="checkbox" name="active" <?= $account['active'] ? 'checked' : '' ?>> Compte actif</label><?php endif; ?>
                <fieldset <?= $own ? 'disabled' : '' ?>><legend>Permissions</legend>
                    <?php foreach ($permissions as $permission): ?>
                        <label><input type="checkbox" name="permissions[]" value="<?= $escape($permission['slug']) ?>"
                            <?= isset($assigned[$account['id']][$permission['id']]) ? 'checked' : '' ?>> <?= $escape($permission['label']) ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <button type="submit" name="action" value="update">Enregistrer</button>
            </form>
        </details>
    <?php endforeach; ?>
</section>
