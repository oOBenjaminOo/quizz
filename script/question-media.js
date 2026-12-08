'use strict';

const questionMediaUrl = (id, context) =>
    'ajax/question_media.php?' + new URLSearchParams({ id, ...context });

function questionMediaElement(source, video) {
    if (!video) {
        return element('img', '', { src: source, alt: 'Illustration de la question', className: 'question-media' });
    }
    const player = element('video', '', {
        src: source, controls: true, playsInline: true, muted: true,
        defaultMuted: true, preload: 'metadata', className: 'question-media',
    });
    player.setAttribute('aria-label', 'Vidéo de la question');
    return player;
}

function questionMediaEditor(id, questionnaire) {
    const box = element('div', '', { className: 'question-media-editor' });
    const picker = element('input', '', { type: 'file', accept: '.jpg,.jpeg,.png,.webp,.gif,.mp4' });
    const status = element('small', '', { role: 'status' });
    const preview = element('div');
    let file = null;
    let localUrl = null;
    let mediaId = id || null;

    function dispose() {
        if (localUrl) URL.revokeObjectURL(localUrl);
        localUrl = null;
    }

    const remove = button('Retirer le média', () => {
        dispose();
        file = mediaId = null;
        picker.value = '';
        picker.setCustomValidity('');
        status.textContent = '';
        render();
        picker.focus();
    });

    function render() {
        const source = localUrl || (mediaId && questionnaire && questionMediaUrl(mediaId, { questionnaire }));
        const video = file ? /\.mp4$/i.test(file.name) : mediaId?.endsWith('.mp4');
        preview.replaceChildren();
        if (source) preview.append(questionMediaElement(source, video));
        remove.hidden = !source && !picker.validationMessage;
    }

    picker.addEventListener('change', () => {
        const selected = picker.files[0];
        if (!selected) return;
        const valid = /\.(jpe?g|png|webp|gif|mp4)$/i.test(selected.name) && selected.size > 0 && selected.size <= 1900000;
        const message = valid ? '' : 'Choisissez un JPEG, PNG, WebP, GIF ou MP4 de 1,9 Mo maximum.';
        picker.setCustomValidity(message);
        status.textContent = message;
        if (valid) {
            dispose();
            localUrl = URL.createObjectURL(selected);
            file = selected;
            mediaId = null;
        }
        render();
    });

    box.append(field('Photo, GIF ou vidéo (facultatif)', picker),
        element('small', 'JPEG, PNG, WebP, GIF ou MP4 · 1,9 Mo max. · Vidéo de 10 s max.'), status, preview, remove);
    render();

    return {
        box, dispose,
        async save() {
            if (!file || mediaId) return mediaId;
            const form = new FormData();
            form.append('media', file);
            const response = await fetch('ajax/question_media.php', {
                method: 'POST', headers: { 'X-Quiz-Request': '1' }, body: form, cache: 'no-store',
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok || !data.id) {
                throw new Error(data.error || 'Impossible de téléverser le média.');
            }
            mediaId = data.id;
            return mediaId;
        },
    };
}
