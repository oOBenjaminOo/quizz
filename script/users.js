'use strict';

const userEditor = document.getElementById('user-editor');
const userForm = userEditor.querySelector('form');
const userFields = userForm.elements;
const deleteDialog = document.getElementById('user-delete');

function openUserEditor(account) {
    const editing = account !== null;
    const ownAccount = account?.own === '1';
    const permissions = new Set(account?.grants.split(' ') ?? []);
    userForm.reset();
    userEditor.querySelector('h2').textContent = editing ? 'Modifier un utilisateur' : 'Créer un utilisateur';
    userFields.action.value = editing ? 'update' : 'create';
    userFields.id.value = account?.userId ?? '';
    userFields.name.value = account?.userName || account?.username || '';
    userFields.username.value = account?.username ?? '';
    userFields.username.readOnly = editing;
    userFields.password.required = !editing;
    userForm.querySelector('[data-password-label]').textContent = editing ? 'Nouveau mot de passe (facultatif)' : 'Mot de passe';
    userForm.querySelector('[data-active-field]').hidden = !editing || ownAccount;
    userFields.active.disabled = !editing || ownAccount;
    userFields.active.checked = account?.active === '1';
    userForm.querySelector('fieldset').disabled = ownAccount;
    userForm.querySelector('[data-own-help]').hidden = !ownAccount;
    for (const permission of userForm.querySelectorAll('[data-permission-id]')) {
        permission.checked = permissions.has(permission.dataset.permissionId);
    }
    userForm.querySelector('[data-save-user]').textContent = editing ? 'Enregistrer' : 'Créer le compte';
    userEditor.showModal();
}

document.querySelector('[data-create-user]').addEventListener('click', () => openUserEditor(null));
for (const card of document.querySelectorAll('[data-user-id]')) {
    card.querySelector('[data-edit-user]').addEventListener('click', () => openUserEditor(card.dataset));
    card.querySelector('[data-delete-user]')?.addEventListener('click', () => {
        deleteDialog.querySelector('[name="id"]').value = card.dataset.userId;
        deleteDialog.querySelector('[data-delete-name]').textContent = card.dataset.username;
        deleteDialog.showModal();
    });
}
for (const button of document.querySelectorAll('[data-close-dialog]')) {
    button.addEventListener('click', () => button.closest('dialog').close());
}
