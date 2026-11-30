<?php
if (empty($loginRequired)) {
    http_response_code(403);
    exit;
}
$loginError = $_SESSION['quiz_login_error'] ?? null;
unset($_SESSION['quiz_login_error']);
if (($_GET['access'] ?? '') === 'denied') {
    $loginError = 'Votre compte doit disposer d’une permission Quizz pour accéder à cet espace.';
}
$sessionCode = $_GET['code'] ?? '';
if (!is_string($sessionCode) || !preg_match('/^[A-F0-9]{12}$/D', $sessionCode)) {
    $sessionCode = '';
}
?>
<section class="quiz-login" aria-labelledby="login-title">
    <h1 id="login-title">Connexion à Quizz</h1>
    <?php if ($loginError): ?><p class="login-error" role="alert"><?= htmlspecialchars($loginError, ENT_QUOTES) ?></p><?php endif; ?>
    <form method="post" action="ajax/auth.php">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(portal_csrf_token(), ENT_QUOTES) ?>">
        <input type="hidden" name="mode" value="<?= htmlspecialchars($mode, ENT_QUOTES) ?>">
        <?php if ($mode === 'admin' && is_string($adminSection)): ?>
            <input type="hidden" name="section" value="<?= htmlspecialchars($adminSection, ENT_QUOTES) ?>">
        <?php endif; ?>
        <input type="hidden" name="code" value="<?= htmlspecialchars($sessionCode, ENT_QUOTES) ?>">
        <label for="quiz-username">Identifiant</label>
        <input id="quiz-username" name="username" type="text" autocomplete="username" required autofocus>
        <label for="quiz-password">Mot de passe</label>
        <input id="quiz-password" name="password" type="password" autocomplete="current-password" required>
        <button name="action" value="login">Se connecter</button>
    </form>
    <a href="?mode=play">Rejoindre une séance</a>
</section>
