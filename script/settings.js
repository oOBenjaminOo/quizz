'use strict';

const settingsForm = document.querySelector('#quiz-settings');
const settingsNotice = document.querySelector('#notice');
settingsForm?.addEventListener('submit', async event => {
    event.preventDefault();
    const button = settingsForm.querySelector('button');
    const address = settingsForm.elements.public_url;
    button.disabled = true;
    settingsNotice.hidden = true;
    try {
        const response = await fetch('ajax/quiz.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Quiz-Request': '1' },
            cache: 'no-store',
            body: JSON.stringify({ action: 'save-settings', public_url: address.value }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error);
        address.value = data.public_url;
        settingsNotice.textContent = 'Adresse enregistrée.';
    } catch (error) {
        settingsNotice.textContent = error.message || 'L’enregistrement a échoué.';
    } finally {
        settingsNotice.hidden = false;
        button.disabled = false;
    }
});

const qrConfig = document.querySelector('#qr-config');
const qrUpload = document.querySelector('#qr-upload');
const qrPreview = document.querySelector('#qr-preview');

async function saveQrSettings(data, reload) {
    settingsNotice.hidden = true;
    try {
        const response = await fetch('ajax/qr.php', {
            method: 'POST', headers: { 'X-Quiz-Request': '1' }, body: data, cache: 'no-store',
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        if (reload) {
            location.reload();
            return;
        }
        settingsNotice.textContent = 'QR code enregistré.';
    } catch (error) {
        settingsNotice.textContent = error.message || 'La modification a échoué.';
    }
    settingsNotice.hidden = false;
}

if (qrConfig) {
    const preview = () => {
        const logo = qrConfig.elements.logo_id.value;
        const size = qrConfig.elements.logo_size;
        size.disabled = !(Number(logo) > 0);
        renderQuizQr(qrPreview, document.body.dataset.publicUrl || location.href, logo, size.disabled ? undefined : size.value);
    };
    qrConfig.addEventListener('input', preview);
    preview();
    for (const form of [qrConfig, qrUpload]) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const submit = form.querySelector('button[type=submit]');
            submit.disabled = true;
            await saveQrSettings(new FormData(form), form === qrUpload);
            submit.disabled = false;
        });
    }
    document.querySelectorAll('[data-delete-logo]').forEach(button => {
        button.addEventListener('click', async () => {
            if (!confirm('Supprimer ce logo de la bibliothèque ?')) return;
            const data = new FormData();
            data.set('action', 'delete');
            data.set('logo_id', button.dataset.deleteLogo);
            button.disabled = true;
            await saveQrSettings(data, true);
            button.disabled = false;
        });
    });
}
