<?php $active = (int) $toggleBank['active'] === 1; ?>
<form method="post" action="<?= $toggleEndpoint ?>">
    <input type="hidden" name="csrf_token" value="<?= $examCsrf ?>">
    <input type="hidden" name="id" value="<?= (int) $toggleBank['id'] ?>">
    <input type="hidden" name="active" value="<?= $active ? 0 : 1 ?>">
    <button class="bank-toggle" name="action" value="toggle" aria-label="<?= $active ? 'Désactiver ' : 'Activer ' ?><?= htmlspecialchars($toggleBank['original_name'], ENT_QUOTES) ?>">
        <?= $active ? 'Désactiver' : 'Activer' ?>
    </button>
</form>
