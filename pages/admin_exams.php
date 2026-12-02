<?php
if (empty($isExams)) {
    http_response_code(403);
    exit;
}
$examFiles = ($canManageExamFiles || $canToggleBanks) ? quiz_query(quiz_db(), 'SELECT id,level,original_name,active FROM quiz_exam_files
    ORDER BY level,created_at DESC,id DESC')->fetchAll() : [];
$examNotice = $_SESSION['quiz_exam_notice'] ?? null;
unset($_SESSION['quiz_exam_notice']);
$examCsrf = htmlspecialchars(portal_csrf_token(), ENT_QUOTES);
?>
<?php if ($canManageExamFiles || $canToggleBanks): ?>
<section aria-labelledby="exam-title">
    <h1 id="exam-title">Gestion des fichiers d’examen blanc</h1>
    <?php if ($examNotice): ?>
        <p role="<?= $examNotice[1] ? 'alert' : 'status' ?>"><?= htmlspecialchars($examNotice[0], ENT_QUOTES) ?></p>
    <?php endif; ?>
    <?php if ($canManageExamFiles): ?>
    <form class="exam-upload" method="post" action="ajax/exams.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $examCsrf ?>">
        <input type="hidden" name="action" value="upload">
        <div>
            <label for="exam-level">Niveau</label>
            <select id="exam-level" name="level" required>
                <option value="">Sélectionner</option>
                <option value="1">SSIAP 1</option>
                <option value="2">SSIAP 2</option>
                <option value="3">SSIAP 3</option>
            </select>
        </div>
        <div>
            <label for="exam-file">Fichier (.xlsx ou .xlsxs, 2 Mo max.)</label>
            <input id="exam-file" name="exam" type="file" accept=".xlsx,.xlsxs" required>
        </div>
        <button type="submit">Ajouter le fichier</button>
    </form>
    <?php endif; ?>
    <h2>Fichiers déposés</h2>
    <?php if (!$examFiles): ?>
        <p>Aucun fichier pour le moment.</p>
    <?php else: ?>
        <ul class="exam-files">
            <?php foreach ($examFiles as $file): ?>
                <?php $fileName = htmlspecialchars($file['original_name'], ENT_QUOTES); ?>
                <li>
                    <div class="exam-file-label">
                        <?= $fileName ?>
                        <small>SSIAP <?= (int) $file['level'] ?> · <?= (int) $file['active'] ? 'Active' : 'Désactivée' ?></small>
                    </div>
                    <?php if ($canToggleBanks): ?>
                        <?php $toggleBank = $file; $toggleEndpoint = 'ajax/exams.php'; require __DIR__ . '/bank_toggle.php'; ?>
                    <?php endif; ?>
                    <?php if ($canManageExamFiles): ?>
                    <a class="primary bank-download" href="ajax/exams.php?id=<?= (int) $file['id'] ?>" aria-label="Télécharger <?= $fileName ?>">Télécharger</a>
                    <form method="post" action="ajax/exams.php" data-exam-delete>
                        <input type="hidden" name="csrf_token" value="<?= $examCsrf ?>">
                        <input type="hidden" name="id" value="<?= (int) $file['id'] ?>">
                        <button class="danger" name="action" value="delete" aria-label="Supprimer <?= $fileName ?>">Supprimer</button>
                    </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php if ($canAnimate): ?>
    <?php require __DIR__ . '/site_banks.php'; ?>
<?php endif; ?>
