'use strict';

const siteBankForm = document.querySelector('.site-bank-upload');
if (siteBankForm) {
    const endpoint = siteBankForm.getAttribute('action');
    const file = siteBankForm.querySelector('input[type="file"]');
    const check = siteBankForm.querySelector('button[type="submit"]');
    const preview = document.querySelector('#site-bank-preview');
    const summary = preview.querySelector('[data-bank-summary]');
    const links = preview.querySelector('[data-bank-linked]');
    const error = document.querySelector('#site-bank-error');
    let readyFile = null;
    let request = 0;

    function clearPreview() {
        readyFile = null;
        preview.hidden = true;
        links.replaceChildren();
        check.textContent = 'Vérifier la banque';
        check.disabled = false;
        error.textContent = '';
    }

    clearPreview();
    file.addEventListener('change', () => {
        ++request;
        clearPreview();
    });

    siteBankForm.addEventListener('submit', async event => {
        if (file.files[0] && file.files[0] === readyFile) return;
        event.preventDefault();
        const current = ++request;
        const chosen = file.files[0];
        if (!chosen) return;
        if (chosen.size > 2 * 1024 * 1024) {
            error.textContent = 'Le fichier sélectionné dépasse la limite de 2 Mo.';
            return;
        }
        const data = new FormData(siteBankForm);
        data.set('action', 'preview');
        check.disabled = true;
        error.textContent = '';
        try {
            const response = await fetch(endpoint, { method: 'POST', body: data });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || !Array.isArray(result.linked)) {
                if (result.error) throw new Error(result.error);
                if (response.status === 401 || response.status === 403) {
                    throw new Error('Vérifiez votre connexion à Quizz, rechargez la page puis réessayez.');
                }
                if (response.status === 413) throw new Error('Le fichier sélectionné dépasse la limite de 2 Mo.');
                throw new Error('Le serveur n’a pas pu vérifier la banque (HTTP ' + response.status + ').');
            }
            if (current !== request) return;
            summary.textContent = result.questions + ' question(s) · ' + result.linked.length + ' avec un média';
            for (const item of result.linked) {
                const row = document.createElement('li');
                row.textContent = item.theme + ', ligne ' + item.row + ' · ' + item.name + ' · ' + item.text;
                links.append(row);
            }
            preview.hidden = false;
            readyFile = chosen;
            check.textContent = 'Confirmer l’ajout';
        } catch (problem) {
            if (current === request) error.textContent = problem.message;
        } finally {
            if (current === request) check.disabled = false;
        }
    });
}
