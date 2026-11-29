<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
if (!quiz_installed()) {
    header('Location: install.php');
    exit;
}

$mode = $_GET['mode'] ?? (isset($_GET['code']) ? 'play' : 'home');
if (!in_array($mode, ['host', 'play', 'screen', 'settings', 'history', 'sessions', 'home', 'login', 'users'], true)) {
    http_response_code(404);
    exit;
}
$signedIn = $mode !== 'play' && quiz_host() !== null;
$loginPage = $mode === 'login';
if ($loginPage && $signedIn) {
    header('Location: ./');
    exit;
}
$loginRequired = !in_array($mode, ['play', 'home'], true) && !$signedIn;
$quizUser = $signedIn ? portal_auth_current_user() : null;
$displayName = $quizUser ? trim(($quizUser['first_name'] ?? '') . ' ' . ($quizUser['last_name'] ?? '')) : '';
$canAnimate = $mode !== 'play' && quiz_can('quizz.animate');
$canConfigure = $mode !== 'play' && quiz_can('quizz.config.update');
$canManageQr = $mode !== 'play' && quiz_can('quizz.config.qr');
if ($mode === 'host' && !$canAnimate && ($canConfigure || $canManageQr) && !isset($_GET['code'])) {
    header('Location: ?mode=settings');
    exit;
}
$canManageUsers = $mode !== 'play' && quiz_can('quizz.users.manage');
$denied = !$loginRequired && (($mode === 'users' && !$canManageUsers) || ($mode === 'settings' && !$canConfigure && !$canManageQr)
    || (in_array($mode, ['host', 'screen', 'history', 'sessions'], true) && !$canAnimate));
if ($denied) {
    http_response_code(403);
}
$publicUrl = !$loginRequired && !$denied && !in_array($mode, ['play', 'home', 'users'], true) ? quiz_public_url() : '';
$qrConfig = ($mode === 'screen' && !$denied && !$loginRequired) || ($mode === 'settings' && $canManageQr)
    ? quiz_qr_config(quiz_db()) : ['logo_id' => null, 'logo_size' => 22];
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quizz</title>
    <link rel="icon" type="image/png" sizes="64x64" href="images/quizz-icon.png?v=2">
    <link rel="stylesheet" href="config/quiz.css?v=18">
    <?php if ($mode === 'users' && $canManageUsers && !$loginRequired): ?>
        <link rel="stylesheet" href="config/users.css?v=1">
        <script src="script/users.js?v=1" defer></script>
    <?php endif; ?>
    <?php if (($mode === 'screen' && !$loginRequired && !$denied) || ($mode === 'settings' && $canManageQr)): ?>
        <script src="script/vendor/qr-code-styling.js" defer></script>
        <script src="script/qr.js?v=3" defer></script>
    <?php endif; ?>
    <?php if (!$denied && !$loginRequired && !in_array($mode, ['home', 'users'], true)): ?>
        <script src="script/<?= $mode === 'settings' ? 'settings.js' : 'quiz.js' ?>?v=19" defer></script>
    <?php endif; ?>
</head>
<body data-mode="<?= htmlspecialchars($mode, ENT_QUOTES) ?>" data-public-url="<?= htmlspecialchars($publicUrl, ENT_QUOTES) ?>" data-logo-id="<?= htmlspecialchars((string) $qrConfig['logo_id'], ENT_QUOTES) ?>" data-logo-size="<?= (int) $qrConfig['logo_size'] ?>">
<header>
    <a href="<?= $mode === 'play' ? '?mode=play' : './' ?>">Quizz</a>
    <?php if ($mode !== 'play'): ?>
        <nav>
            <?php if ($canAnimate): ?>
                <a href="?mode=host">Espace animateur</a>

            <?php endif; ?>
            <?php if ($canAnimate): ?><a href="?mode=history">Historique des séances</a><?php endif; ?>
            <?php if ($canConfigure || $canManageQr): ?><a href="?mode=settings">Paramètres</a><?php endif; ?>
            <?php if ($canManageUsers): ?><a href="?mode=users">Utilisateurs</a><?php endif; ?>
            <?php if ($quizUser): ?>
                <span class="quiz-user"><?= htmlspecialchars($displayName ?: ($quizUser['username'] ?? ''), ENT_QUOTES) ?></span>
                <form class="quiz-logout" method="post" action="ajax/auth.php">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(portal_csrf_token(), ENT_QUOTES) ?>">
                    <button class="danger" name="action" value="logout">Déconnexion</button>
                </form>
            <?php elseif ($mode === 'home'): ?>
                <a class="primary" href="?mode=login">Connexion</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</header>
<main>
    <p id="notice" role="status" hidden></p>
    <?php if ($loginRequired): ?>
        <?php require __DIR__ . '/pages/login.php'; ?>
    <?php elseif ($denied): ?>
        <section>
            <h1>Accès refusé</h1>
            <p>La permission requise n’est pas attribuée à votre compte.</p>
            <a href="?mode=play">Rejoindre une séance</a>
        </section>
    <?php elseif ($mode === 'home'): ?>
        <?php require __DIR__ . '/pages/home.php'; ?>
    <?php elseif ($mode === 'users'): ?>
        <?php require __DIR__ . '/pages/users.php'; ?>
    <?php elseif ($mode === 'settings'): ?>
        <?php require __DIR__ . '/pages/settings.php'; ?>
    <?php else: ?>
        <section id="content" aria-label="Quizz"></section>
    <?php endif; ?>
</main>
</body>
</html>
