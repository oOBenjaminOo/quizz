<?php
$siteBanks = quiz_query(quiz_db(), 'SELECT id,original_name,active FROM quiz_site_banks WHERE owner_subject=?
    ORDER BY created_at DESC,id DESC', [quiz_host()])->fetchAll();
$siteNotice = $_SESSION['quiz_site_bank_notice'] ?? null;
unset($_SESSION['quiz_site_bank_notice']);
?>
<section class="site-banks" id="site-banks" aria-labelledby="site-banks-title">
    <h1 id="site-banks-title">Questions du site</h1>
    <p>Préparez vos questions dans un classeur .xlsx avec un onglet par thème.
        <a href="ajax/site_banks.php?download=template">Télécharger la trame Excel</a>
    </p>
    <p><a href="ajax/site_banks.php?download=template-media">Télécharger la trame Excel avec médias (ZIP)</a>
        Le ZIP contient le classeur et un GIF d’exemple déjà associé à une question. Vous pouvez l’importer tel quel.</p>
    <p>Pour illustrer une question, indiquez le nom du fichier en colonne C, sur la ligne du libellé.
        Placez le classeur et les médias côte à côte dans un ZIP. Formats JPEG, PNG, WebP, GIF et MP4.
        Chaque média peut peser jusqu’à 1,9 Mo et chaque vidéo durer jusqu’à 10 secondes.</p>
    <?php if ($siteNotice): ?>
        <p role="<?= $siteNotice[1] ? 'alert' : 'status' ?>"><?= htmlspecialchars($siteNotice[0], ENT_QUOTES) ?></p>
    <?php endif; ?>
    <form class="exam-upload site-bank-upload" method="post" action="ajax/site_banks.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $examCsrf ?>">
        <input type="hidden" name="action" value="upload">
        <div>
            <label for="site-bank-file">Banque de questions (.xlsx ou .zip, 2 Mo max.)</label>
            <input id="site-bank-file" name="exam" type="file" accept=".xlsx,.zip" required>
        </div>
        <button type="submit">Ajouter la banque</button>
    </form>
    <p id="site-bank-error" role="alert"></p>
    <div id="site-bank-preview" hidden aria-live="polite">
        <h2>Aperçu de la banque</h2>
        <p data-bank-summary></p>
        <ul data-bank-linked></ul>
    </div>
    <h2>Mes banques</h2>
    <?php if (!$siteBanks): ?>
        <p>Aucune banque pour le moment.</p>
    <?php else: ?>
        <ul class="exam-files">
            <?php foreach ($siteBanks as $bank): ?>
                <?php $name = htmlspecialchars($bank['original_name'], ENT_QUOTES); ?>
                <li>
                    <div class="exam-file-label">
                        <?= $name ?>
                        <small><?= (int) $bank['active'] ? 'Active' : 'Désactivée' ?></small>
                    </div>
                    <?php if ($canToggleBanks): ?>
                        <?php $toggleBank = $bank; $toggleEndpoint = 'ajax/site_banks.php'; require __DIR__ . '/bank_toggle.php'; ?>
                    <?php endif; ?>
                    <a class="primary bank-download" href="ajax/site_banks.php?id=<?= (int) $bank['id'] ?>" aria-label="Télécharger <?= $name ?>">Télécharger</a>
                    <form method="post" action="ajax/site_banks.php" data-exam-delete>
                        <input type="hidden" name="csrf_token" value="<?= $examCsrf ?>">
                        <input type="hidden" name="id" value="<?= (int) $bank['id'] ?>">
                        <button class="danger" name="action" value="delete" aria-label="Supprimer <?= $name ?>">Supprimer</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
