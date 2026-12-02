<?php
if (($mode ?? '') !== 'users' || !$canManageUsers) {
    http_response_code(403);
    exit;
}
$database = quiz_db();
$accounts = $database->query('SELECT id,username,first_name,active FROM users ORDER BY username')->fetchAll();
$permissions = $database->query('SELECT id,slug,label FROM permissions ORDER BY id')->fetchAll();
$permissionLabels = array_column($permissions, 'label', 'id');
$permissionGroups = [
    'Animation et questionnaires' => [],
    'Historique des séances' => [],
    'Banques de questions' => [],
    'Comptes utilisateurs' => [],
    'Paramètres système' => [],
    'Autres permissions' => [],
];
foreach ($permissions as $permission) {
    [$namespace, $area] = array_pad(explode('.', $permission['slug'], 3), 2, '');
    $theme = match ($namespace . '.' . $area) {
        'quizz.animate', 'quizz.questionnaires' => 'Animation et questionnaires',
        'quizz.history' => 'Historique des séances',
        'quizz.exams' => 'Banques de questions',
        'quizz.users' => 'Comptes utilisateurs',
        'quizz.config' => 'Paramètres système',
        default => 'Autres permissions',
    };
    $permissionGroups[$theme][$permission['id']] = $permission;
}
$permissionGroups = array_filter($permissionGroups);
$assigned = [];
foreach ($database->query('SELECT user_id,permission_id FROM user_permissions') as $grant) {
    $assigned[$grant['user_id']][$grant['permission_id']] = true;
}
$feedback = $_SESSION['quizz_users_notice'] ?? null;
unset($_SESSION['quizz_users_notice']);
$csrf = htmlspecialchars(portal_csrf_token(), ENT_QUOTES, 'UTF-8');
$escape = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="users-page" aria-labelledby="users-heading">
    <div class="users-toolbar">
        <div>
            <h1 id="users-heading">Utilisateurs</h1>
            <p><?= count($accounts) ?> <?= count($accounts) === 1 ? 'compte' : 'comptes' ?></p>
        </div>
        <button type="button" class="users-primary" data-create-user>Créer un utilisateur</button>
    </div>

    <?php if ($feedback): ?>
        <p class="users-notice<?= $feedback[0] ? '' : ' login-error' ?>" role="<?= $feedback[0] ? 'status' : 'alert' ?>">
            <?= $escape($feedback[1]) ?>
        </p>
    <?php endif; ?>

    <ul class="users-grid">
        <?php foreach ($accounts as $account): ?>
            <?php
            $id = (int) $account['id'];
            $own = $id === (int) $quizUser['id'];
            $active = (bool) $account['active'];
            $name = $account['first_name'] ?: $account['username'];
            $grants = array_intersect_key($permissionLabels, $assigned[$id] ?? []);
            ?>
            <li class="users-card" data-user-id="<?= $id ?>" data-user-name="<?= $escape($account['first_name']) ?>"
                data-username="<?= $escape($account['username']) ?>" data-active="<?= (int) $active ?>"
                data-own="<?= (int) $own ?>" data-grants="<?= implode(' ', array_keys($grants)) ?>">
                <div class="users-card-heading">
                    <span class="users-avatar" aria-hidden="true"><?= $escape(mb_strtoupper(mb_substr($name, 0, 1))) ?></span>
                    <div class="users-identity">
                        <h2><?= $escape($name) ?></h2>
                        <p>@<?= $escape($account['username']) ?><?php if ($own): ?> <span class="users-own">(vous)</span><?php endif; ?></p>
                    </div>
                    <span class="users-state <?= $active ? 'users-state-active' : 'users-state-inactive' ?>">
                        <?= $active ? 'Actif' : 'Désactivé' ?>
                    </span>
                </div>
                <div class="users-access">
                    <h3>Accès attribués</h3>
                    <?php if ($grants): ?>
                        <div class="users-grant-groups">
                            <?php foreach ($permissionGroups as $theme => $group): ?>
                                <?php $accountGrants = array_intersect_key($grants, $group); ?>
                                <?php if ($accountGrants): ?>
                                    <div>
                                        <h4><?= $escape($theme) ?></h4>
                                        <ul class="users-grants">
                                            <?php foreach ($accountGrants as $label): ?><li><?= $escape($label) ?></li><?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p>Aucun accès attribué.</p>
                    <?php endif; ?>
                </div>
                <div class="users-card-actions">
                    <button type="button" data-edit-user aria-label="Modifier <?= $escape($account['username']) ?>">Modifier</button>
                    <?php if (!$own): ?>
                        <button type="button" class="users-delete" data-delete-user aria-label="Supprimer <?= $escape($account['username']) ?>">Supprimer</button>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<dialog class="session-dialog users-dialog" id="user-editor" aria-labelledby="user-editor-title">
    <h2 id="user-editor-title">Créer un utilisateur</h2>
    <form method="post" action="ajax/users.php">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="id" value="">
        <div class="users-form-fields">
            <label>Nom affiché <input name="name" maxlength="100" required autocomplete="off" autofocus></label>
            <label>Identifiant <input name="username" maxlength="80" required autocomplete="off"></label>
        </div>
        <label>
            <span data-password-label>Mot de passe</span>
            <input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password" aria-describedby="user-password-help">
        </label>
        <p class="users-form-help" id="user-password-help">Au moins 12 caractères.</p>
        <label class="users-checkbox" data-active-field hidden><input type="checkbox" name="active" checked> Compte actif</label>
        <fieldset class="users-permission-fields">
            <legend>Accès à attribuer</legend>
            <p class="users-form-help" data-own-help hidden>Les accès de votre propre compte sont protégés.</p>
            <div class="users-permission-groups">
                <?php foreach ($permissionGroups as $theme => $group): ?>
                    <fieldset class="users-permission-group">
                        <legend><?= $escape($theme) ?></legend>
                        <?php foreach ($group as $permission): ?>
                            <label class="users-checkbox">
                                <input type="checkbox" name="permissions[]" value="<?= $escape($permission['slug']) ?>" data-permission-id="<?= (int) $permission['id'] ?>">
                                <?= $escape($permission['label']) ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="users-dialog-actions">
            <button type="button" data-close-dialog>Annuler</button>
            <button type="submit" class="users-primary" data-save-user>Créer le compte</button>
        </div>
    </form>
</dialog>

<dialog class="session-dialog users-dialog users-delete-dialog" id="user-delete" aria-labelledby="user-delete-title" aria-describedby="user-delete-help">
    <h2 id="user-delete-title">Supprimer un utilisateur</h2>
    <p id="user-delete-help">Le compte <strong data-delete-name></strong> sera supprimé définitivement. Ses questionnaires et ses séances seront transférés à votre compte.</p>
    <form method="post" action="ajax/users.php">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="">
        <div class="users-dialog-actions">
            <button type="button" data-close-dialog autofocus>Annuler</button>
            <button type="submit" class="danger">Supprimer le compte</button>
        </div>
    </form>
</dialog>
