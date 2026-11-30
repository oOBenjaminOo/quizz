<?php if (empty($isGeneral) && empty($isQrSettings)) { http_response_code(403); exit; } ?>
<section aria-labelledby="settings-title">
    <h1 id="settings-title"><?= $isGeneral ? "Adresse publique" : "QR code des séances" ?></h1>
    <?php if ($isGeneral): ?>
    <form id="quiz-settings">
        <label for="public-url">Adresse HTTPS publique</label>
        <input id="public-url" name="public_url" type="url" maxlength="2048"
            value="<?= htmlspecialchars($publicUrl, ENT_QUOTES) ?>" placeholder="https://quiz.exemple.fr/Quizz/">
        <p>Cette adresse est utilisée pour les QR codes et les liens participants. Laissez le champ vide pour les essais sur le réseau local.</p>
        <button type="submit">Enregistrer</button>
    </form>
    <?php endif; ?>
    <?php if ($isQrSettings): ?>
    <?php $logos = quiz_query(quiz_db(), 'SELECT id,name FROM quiz_qr_logos ORDER BY name,id')->fetchAll(); ?>
    <div class="qr-settings">
        <div>
            <form id="qr-config">
                <input type="hidden" name="action" value="configure">
                <label for="qr-logo">Logo central</label>
                <select id="qr-logo" name="logo_id">
                    <option value="default" <?= $qrConfig['logo_id'] === 'default' ? 'selected' : '' ?>>Icône Quizz (par défaut)</option>
                    <option value="" <?= $qrConfig['logo_id'] === null ? 'selected' : '' ?>>Sans logo</option>
                    <?php foreach ($logos as $logo): ?>
                        <option value="<?= (int) $logo['id'] ?>" <?= (int) $logo['id'] === (int) $qrConfig['logo_id'] ? 'selected' : '' ?>><?= htmlspecialchars($logo['name'], ENT_QUOTES) ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="qr-size">Taille du logo (%)</label>
                <input id="qr-size" type="number" name="logo_size" min="10" max="30" value="<?= (int) $qrConfig['logo_size'] ?>" required>
                <button type="submit">Enregistrer le QR code</button>
            </form>
        </div>
        <div id="qr-preview" class="qr" aria-label="Aperçu du QR code"></div>
    </div>
    <h2>Bibliothèque de logos</h2>
    <form id="qr-upload" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload">
        <label for="qr-name">Nom du logo</label>
        <input id="qr-name" name="name" maxlength="150" required>
        <label for="qr-file">Image (PNG, JPEG ou WebP, 1 Mo max.)</label>
        <input id="qr-file" name="logo" type="file" accept="image/png,image/jpeg,image/webp" required>
        <button type="submit">Importer le logo</button>
    </form>
    <ul class="logo-list">
        <?php foreach ($logos as $logo): ?>
            <li>
                <img src="ajax/qr.php?id=<?= (int) $logo['id'] ?>" alt="">
                <span><?= htmlspecialchars($logo['name'], ENT_QUOTES) ?></span>
                <button type="button" class="danger" data-delete-logo="<?= (int) $logo['id'] ?>">Supprimer</button>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
