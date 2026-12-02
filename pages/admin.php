<?php if (empty($isAdmin)) { http_response_code(403); exit; } ?>
<?php if ($adminSection !== ''): ?>
    <p><a href="?mode=admin">← Administration</a></p>
    <?php require __DIR__ . ($isExams ? '/admin_exams.php' : '/settings.php'); ?>
<?php else: ?>
    <h1>Administration</h1>
    <div class="admin-grid">
        <?php if ($canManageUsers): ?>
            <a class="admin-card" href="?mode=users">
                <span aria-hidden="true">👥</span>
                <h2>Utilisateurs</h2>
                <p>Gérer les comptes et leurs permissions.</p>
            </a>
        <?php endif; ?>
        <?php if ($canManageExamFiles || $canToggleBanks || $canAnimate): ?>
            <a class="admin-card" href="?mode=admin&amp;section=exams">
                <span aria-hidden="true">📁</span>
                <h2>Gestion des banques de questions</h2>
                <p>Gérer les banques SSIAP et les questions du site.</p>
            </a>
        <?php endif; ?>
        <?php if ($canManageQr): ?>
            <a class="admin-card" href="?mode=admin&amp;section=qr">
                <span aria-hidden="true">▦</span>
                <h2>QR code des séances</h2>
                <p>Configurer le QR code et gérer les logos.</p>
            </a>
        <?php endif; ?>
        <?php if ($canConfigure): ?>
            <a class="admin-card" href="?mode=admin&amp;section=general">
                <span aria-hidden="true">🌐</span>
                <h2>Adresse publique</h2>
                <p>Définir l’adresse des liens participants.</p>
            </a>
        <?php endif; ?>
    </div>
<?php endif; ?>
