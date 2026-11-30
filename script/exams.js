'use strict';

document.querySelectorAll('[data-exam-delete]').forEach(form => {
    form.addEventListener('submit', event => {
        if (!window.confirm('Supprimer définitivement ce fichier d’examen blanc ?')) {
            event.preventDefault();
        }
    });
});
