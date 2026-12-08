<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
if (!quiz_installed()) {
    header('Location: install.php');
    exit;
}

$mode = $_GET['mode'] ?? (isset($_GET['code']) ? 'play' : 'home');
if (!in_array($mode, ['host', 'play', 'screen', 'settings', 'admin', 'history', 'sessions', 'home', 'login', 'users'], true)) {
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
$canViewHistory = $canAnimate || ($mode !== 'play' && quiz_can('quizz.history.view_all'));
$canConfigure = $mode !== 'play' && quiz_can('quizz.config.update');
$canManageQr = $mode !== 'play' && quiz_can('quizz.config.qr');
$canManageUsers = $mode !== 'play' && quiz_can('quizz.users.manage');
$canManageExamFiles = $mode !== 'play' && quiz_can('quizz.exams.manage');
$canToggleBanks = $mode !== 'play' && quiz_can('quizz.exams.toggle');
$adminPermissions = [
    '' => $canConfigure || $canManageQr || $canManageUsers || $canManageExamFiles || $canToggleBanks || $canAnimate,
    'general' => $canConfigure,
    'qr' => $canManageQr,
    'exams' => $canManageExamFiles || $canToggleBanks || $canAnimate,
];
$adminSection = $_GET['section'] ?? '';
if ($signedIn && ($mode === 'settings' || ($mode === 'host' && !$canAnimate && $adminPermissions[''] && !isset($_GET['code'])))) {
    header('Location: ?mode=admin');
    exit;
}
$denied = !$loginRequired && (($mode === 'users' && !$canManageUsers)
    || ($mode === 'admin' && (!is_string($adminSection) || empty($adminPermissions[$adminSection])))
    || ($mode === 'history' && !$canViewHistory)
    || (in_array($mode, ['host', 'screen', 'sessions'], true) && !$canAnimate));
if ($denied) {
    http_response_code(403);
}
$isAdmin = $mode === 'admin' && !$denied && !$loginRequired;
$isGeneral = $isAdmin && $adminSection === 'general';
$isQrSettings = $isAdmin && $adminSection === 'qr';
$isExams = $isAdmin && $adminSection === 'exams';
$historyProjection = $mode === 'history' && ($_GET['project'] ?? null) === '1' && isset($_GET['code']);
$isProjection = ($mode === 'screen' || $historyProjection) && !$denied && !$loginRequired;
$publicUrl = !$loginRequired && !$denied && (!in_array($mode, ['play', 'home', 'users', 'admin', 'history'], true)
    || $isGeneral || $isQrSettings) ? quiz_public_url() : '';
$qrConfig = ($mode === 'screen' && !$denied && !$loginRequired) || $isQrSettings
    ? quiz_qr_config(quiz_db()) : ['logo_id' => null, 'logo_size' => 22];
$sessionQrLogos = null;
if ($mode === 'host' && !$loginRequired && !$denied && quiz_can('quizz.sessions.qr_logo')) {
    $db = quiz_db();
    $qrConfig = quiz_qr_config($db);
    $sessionQrLogos = quiz_query($db, 'SELECT id,name FROM quiz_qr_logos ORDER BY name,id')->fetchAll();
}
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
    <link rel="stylesheet" href="config/quiz.css?v=38">
    <?php if (!$denied && !$loginRequired && in_array($mode, ['host', 'screen', 'history', 'sessions'], true)): ?>
        <link rel="stylesheet" href="config/question-media.css?v=4">
    <?php endif; ?>
    <?php if ($mode === 'users' && $canManageUsers && !$loginRequired): ?>
        <link rel="stylesheet" href="config/users.css?v=3">
        <script src="script/users.js?v=1" defer></script>
    <?php endif; ?>
    <?php if ($isAdmin): ?>
        <link rel="stylesheet" href="config/admin.css?v=4">
    <?php endif; ?>
    <?php if (($mode === 'screen' && !$loginRequired && !$denied) || $isQrSettings): ?>
        <script src="script/vendor/qr-code-styling.js" defer></script>
        <script src="script/qr.js?v=3" defer></script>
    <?php endif; ?>
    <?php if ($isGeneral || $isQrSettings): ?>
        <script src="script/settings.js?v=20" defer></script>
    <?php elseif ($isExams): ?>
        <script src="script/exams.js?v=1" defer></script>
        <script src="script/site-bank-import.js?v=2" defer></script>
    <?php elseif (!$denied && !$loginRequired && !in_array($mode, ['home', 'users', 'admin'], true)): ?>
        <?php if (in_array($mode, ['host', 'screen', 'history', 'sessions'], true)): ?>
            <script src="script/question-media.js?v=1" defer></script>
        <?php endif; ?>
        <script src="script/quiz.js?v=46" defer></script>
    <?php endif; ?>
</head>
<body<?= $isProjection ? ' class="projection-page"' : '' ?> data-mode="<?= htmlspecialchars($mode, ENT_QUOTES) ?>" data-public-url="<?= htmlspecialchars($publicUrl, ENT_QUOTES) ?>" data-logo-id="<?= htmlspecialchars((string) $qrConfig['logo_id'], ENT_QUOTES) ?>" data-logo-size="<?= (int) $qrConfig['logo_size'] ?>"<?php if ($sessionQrLogos !== null): ?> data-session-qr-logos="<?= htmlspecialchars(json_encode($sessionQrLogos, JSON_THROW_ON_ERROR), ENT_QUOTES) ?>"<?php endif; ?>>
<?php if (!$isProjection): ?>
<header>
    <a href="<?= $mode === 'play' ? '?mode=play' : './' ?>">Quizz</a>
    <?php if ($mode !== 'play'): ?>
        <nav>
            <?php if ($canAnimate): ?>
                <a href="?mode=host">Espace animateur</a>

            <?php endif; ?>
            <?php if ($canViewHistory): ?><a href="?mode=history">Historique des séances</a><?php endif; ?>
            <?php if ($adminPermissions['']): ?>
                <a href="?mode=admin"<?= $isAdmin || $mode === 'users' ? ' aria-current="page"' : '' ?>>Administration</a>
            <?php endif; ?>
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
<?php endif; ?>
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
        <p><a href="?mode=admin">← Administration</a></p>
        <?php require __DIR__ . '/pages/users.php'; ?>
    <?php elseif ($isAdmin): ?>
        <?php require __DIR__ . '/pages/admin.php'; ?>
    <?php else: ?>
        <section id="content" aria-label="Quizz"></section>
    <?php endif; ?>
</main>
</body>
</html>
