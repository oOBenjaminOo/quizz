'use strict';

const body = document.body;
const mode = body.dataset.mode;
const content = document.querySelector('#content');
const notice = document.querySelector('#notice');
const query = new URLSearchParams(location.search);
let code = (query.get('code') || '').toUpperCase();
let audio;
let active = false;
let timer;
let view = '';
let questionNumber = 0;
let clockEnds = 0;
let pausedSeconds = null;
let handsetDraft = new Set();
let commandVersion = 0;
let commandPending = false;
let busy = false;
let historyRequest = 0;
let projectionSizer;

function element(tag, text = '', attributes = {}) {
    const node = document.createElement(tag);
    node.textContent = text;
    Object.assign(node, attributes);
    return node;
}

function button(text, action) {
    return element('button', text, { type: 'button', onclick: action });
}

function announce(text = '') {
    notice.hidden = !text;
    notice.textContent = text;
}

async function api(action, values = {}) {
    const response = await fetch('ajax/quiz.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-Quiz-Request': '1' },
        body: JSON.stringify({ action, code, ...values }),
        cache: 'no-store',
    });
    const data = await response.json();
    if (!response.ok) {
        const error = new Error(data.error || 'Erreur de connexion.');
        error.status = response.status;
        throw error;
    }
    return data;
}

function formSubmit(form, handler, reportError = announce) {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const submit = form.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            await handler();
            announce();
        } catch (error) {
            reportError(error.message);
        } finally {
            submit.disabled = false;
        }
    });
}

function field(label, node) {
    const wrapper = element('label', label);
    wrapper.append(node);
    return wrapper;
}

const sessionLabels = { waiting: 'En attente', running: 'En cours', finished: 'Terminée' };

function sessionDate(value) {
    const date = new Date(value.replace(' ', 'T') + 'Z');
    return element('time', date.toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }),
        { dateTime: date.toISOString() });
}

function sessionScore(points, total) {
    return (Math.round(2000 * points / total) / 100).toLocaleString('fr-FR') + ' / 20';
}

async function showHistory(page = 1, pageSize = 10) {
    const request = ++historyRequest;
    try {
        const { sessions, page: currentPage, pages, total } = await api('history-list', { page, page_size: pageSize });
        if (request !== historyRequest) return;
        announce();
        content.replaceChildren(element('h1', 'Historique des séances'));
        const toolbar = element('div', '', { className: 'history-toolbar' });
        const sizes = element('select');
        for (const size of [10, 25, 50]) {
            sizes.append(element('option', String(size), { value: size, selected: size === pageSize }));
        }
        sizes.onchange = () => showHistory(1, Number(sizes.value));
        toolbar.append(element('span', total + (total > 1 ? ' séances' : ' séance')),
            field('Séances par page', sizes));
        content.append(toolbar);
        if (!sessions.length) {
            content.append(element('p', 'Aucune séance enregistrée.'));
            return;
        }
        const list = element('ul', '', { className: 'history-list' });
        for (const session of sessions) {
            const row = element('li');
            const destination = session.status === 'finished' ? 'history' : 'host';
            const title = session.public_code
                ? element('a', session.title, { href: '?mode=' + destination + '&code=' + session.public_code })
                : element('strong', session.title);
            const summary = element('div', '', { className: 'history-summary' });
            summary.append(title, element('small', 'Animateur : ' + (session.host_name || 'inconnu')));
            row.append(summary, sessionDate(session.created_at),
                element('span', sessionLabels[session.status], { className: 'status' }));
            if (session.can_delete) {
                const remove = button('Supprimer', async () => {
                    if (!confirm('Supprimer définitivement « ' + session.title + ' » et ses réponses ? Le questionnaire restera disponible.')) return;
                    remove.disabled = true;
                    try {
                        await api('delete-session', { code: session.public_code });
                        await showHistory(currentPage, pageSize);
                    } catch (error) {
                        announce(error.message);
                        remove.disabled = false;
                    }
                });
                remove.className = 'danger';
                row.append(remove);
            }
            list.append(row);
        }
        content.append(list);
        if (pages > 1) {
            const navigation = element('nav', '', { className: 'history-pagination' });
            navigation.setAttribute('aria-label', 'Pages de l’historique');
            const previous = button('← Précédente', () => showHistory(currentPage - 1, pageSize));
            const next = button('Suivante →', () => showHistory(currentPage + 1, pageSize));
            previous.disabled = currentPage <= 1;
            next.disabled = currentPage >= pages;
            navigation.append(previous, element('span', 'Page ' + currentPage + ' sur ' + pages), next);
            content.append(navigation);
        }
    } catch (error) {
        if (request === historyRequest) announce(error.message);
    }
}

function historyReplayUrl(channel, number) {
    return '?' + new URLSearchParams({ mode: 'history', code, project: '1', replay: channel, question: number });
}

async function showHistoryResult() {
    const projection = query.get('project') === '1';
    if (!projection) {
        content.replaceChildren(element('a', '← Historique des séances', { href: '?mode=history' }));
    }
    try {
        const session = await api('history-session');
        if (!projection) {
            const date = element('p', 'Séance du ');
            date.append(sessionDate(session.created_at));
            content.append(element('h1', session.title), element('p', 'Animateur : ' + (session.host_name || 'inconnu')), date);
        }

        const channelId = projection ? query.get('replay') :
            Array.from(crypto.getRandomValues(new Uint32Array(2)), n => n.toString(16).padStart(8, '0')).join('');
        const channel = channelId && /^[a-f0-9]{16}$/.test(channelId) && typeof BroadcastChannel !== 'undefined'
            ? new BroadcastChannel('quizz-history:' + code + ':' + channelId) : null;
        const requested = Number(query.get('question'));
        let current = Number.isInteger(requested) && requested >= 1 && requested <= session.total ? requested : 1;
        let version = 0;
        const questionPanel = element('div');
        const navigation = element('div', '', { className: 'correction-controls' });
        navigation.setAttribute('role', 'group');
        navigation.setAttribute('aria-label', 'Navigation dans la correction');
        const previous = button('← Correction précédente', () => showQuestion(current - 1));
        previous.className = 'correction-previous';
        const next = button('Correction suivante →', () => showQuestion(current + 1));
        next.className = 'correction-next';
        navigation.append(previous, next);
        const replay = element('a', 'Projeter la correction', { className: 'primary', target: '_blank', rel: 'noopener' });
        if (!projection) content.append(replay, navigation, questionPanel);
        else if (!channel) navigation.classList.add('projection-navigation');

        async function showQuestion(number) {
            if (!Number.isInteger(number) || number < 1 || number > session.total) return;
            const request = ++version;
            previous.disabled = true;
            next.disabled = true;
            try {
                const data = await api('history-question', { number });
                if (request !== version) return;
                current = number;
                if (projection) {
                    drawFittedQuestion(data.correction, { correct: data.correction.correct, review: data.review });
                    if (!channel && !navigation.isConnected) content.append(navigation);
                } else {
                    const heading = element('p', 'Correction ' + number + ' / ' + session.total, { className: 'question-progress' });
                    questionPanel.replaceChildren(heading);
                    projectedQuestion(data.correction, data.correction.correct, questionPanel);
                    questionPanel.append(correctionReview(data.review));
                    replay.href = historyReplayUrl(channelId, current);
                    channel?.postMessage(current);
                }
                announce('');
            } catch (error) {
                if (request === version) announce(error.message);
            } finally {
                if (request === version) {
                    previous.disabled = current <= 1;
                    next.disabled = current >= session.total;
                }
            }
        }
        if (channel) {
            channel.onmessage = ({ data }) => {
                if (projection && Number.isInteger(data)) showQuestion(data);
                if (!projection && data === 'ready') channel.postMessage(current);
            };
        }

        if (!projection) {
            content.append(element('h2', 'Notes finales'));
            if (!session.results.length) {
                content.append(element('p', 'Aucun résultat enregistré.'));
            } else {
                const scores = element('ul', '', { className: 'history-list' });
                for (const participant of session.results) {
                    const row = element('li');
                    row.append(element('strong', participant.display_name),
                        element('span', sessionScore(participant.points, session.total)));
                    scores.append(row);
                }
                content.append(scores);
            }
        }
        showQuestion(current);
        if (projection) channel?.postMessage('ready');
    } catch (error) {
        announce(error.message);
    }
}

function editor(questionnaire = null) {
    content.replaceChildren(element('h1', questionnaire ? 'Modifier le questionnaire' : 'Nouveau questionnaire'));
    const form = element('form');
    const title = element('input', '', { required: true, maxLength: 200, value: questionnaire?.title || '' });
    const sharing = element('fieldset', '', { className: 'question-sharing', disabled: questionnaire?.can_share === false });
    const isPublic = questionnaire?.visibility === 'public';
    const privateChoice = element('input', '', { type: 'radio', name: 'visibility', value: 'private', checked: !isPublic });
    const publicChoice = element('input', '', { type: 'radio', name: 'visibility', value: 'public', checked: isPublic });
    const readOnly = element('input', '', { type: 'checkbox', checked: questionnaire?.public_read_only === true });
    const choicesRow = element('div', '', { className: 'visibility-choices' });
    choicesRow.append(field('Privé', privateChoice), field('Public', publicChoice));
    const protection = field('Protéger contre la modification et la suppression', readOnly);
    protection.hidden = !isPublic;
    sharing.append(element('legend', 'Visibilité'), choicesRow, protection);
    sharing.addEventListener('change', () => { protection.hidden = !publicChoice.checked; });
    const list = element('div');
    const questions = new Map();

    function renumberQuestions() {
        [...questions.keys()].forEach((card, index) => {
            card.querySelector('summary').textContent = 'Question ' + (index + 1);
        });
    }

    function addQuestion(question = null) {
        const card = element('details', '', { className: 'question-editor-card', open: !question || questions.size === 0 });
        const text = element('textarea', '', { required: true, maxLength: 1000, rows: 2, value: question?.text || '' });
        const multiple = element('input', '', { type: 'checkbox', checked: question?.multiple === true });
        const options = element('div', '', { className: 'choice-rows' });
        const choices = new Map();
        const media = questionMediaEditor(question?.media_id, questionnaire?.id);
        const add = button('+', () => addChoice().focus());
        add.className = 'choice-add';
        add.setAttribute('aria-label', 'Ajouter une proposition');
        add.title = 'Ajouter une proposition';
        const choiceControls = element('div', '', { className: 'choice-controls' });
        choiceControls.append(options, add);

        function refreshRemoveButtons() {
            for (const { remove } of choices.values()) remove.disabled = choices.size <= 2;
        }

        function addChoice(label = '', checked = false) {
            const row = element('div', '', { className: 'choice' });
            const correct = element('input', '', { type: 'checkbox', checked });
            correct.setAttribute('aria-label', 'Bonne réponse');
            const value = element('input', '', { required: true, maxLength: 300, placeholder: 'Proposition', value: label });
            const remove = button('-', () => {
                if (choices.size <= 2) return;
                choices.delete(row);
                row.remove();
                refreshRemoveButtons();
                add.focus();
            });
            remove.className = 'danger';
            remove.setAttribute('aria-label', 'Retirer cette proposition');
            remove.title = 'Retirer cette proposition';
            row.append(correct, value, remove);
            choices.set(row, { value, correct, remove });
            options.append(row);
            refreshRemoveButtons();
            return value;
        }
        const initialOptions = question?.options || ['', ''];
        initialOptions.forEach((label, index) => addChoice(label, question?.correct.includes(index) === true));
        const fields = element('div', '', { className: 'question-editor-fields' });
        fields.append(field('Intitulé', text), media.box, field('Réponses multiples ', multiple),
            element('p', 'Cochez les bonnes propositions.'), choiceControls,
            button('Retirer la question', () => {
                if (questions.size > 1) {
                    media.dispose();
                    questions.delete(card);
                    card.remove();
                    renumberQuestions();
                }
            }));
        card.append(element('summary'), fields);
        list.append(card);
        questions.set(card, { text, multiple, choices, media });
        renumberQuestions();
    }

    if (questionnaire) questionnaire.questions.forEach(addQuestion);
    else addQuestion();
    form.addEventListener('invalid', event => {
        const card = event.target.closest('.question-editor-card');
        if (card) card.open = true;
    }, true);
    function closeEditor() {
        for (const { media } of questions.values()) media.dispose();
        return showLibrary();
    }
    form.append(field('Titre', title), sharing, list, button('Ajouter une question', () => addQuestion()),
        element('button', 'Enregistrer', { type: 'submit' }), button('Retour', closeEditor));
    content.append(form);
    formSubmit(form, async () => {
        const payload = [];
        form.inert = true;
        try {
            for (const [card, question] of questions) {
                let mediaId;
                try {
                    mediaId = await question.media.save();
                } catch (error) {
                    card.open = true;
                    throw new Error(card.querySelector('summary').textContent + ' · ' + error.message);
                }
                const options = Array.from(question.choices.values());
                payload.push({ text: question.text.value, multiple: question.multiple.checked, media_id: mediaId,
                    options: options.map(choice => choice.value.value),
                    correct: options.flatMap((choice, index) => choice.correct.checked ? [index] : []) });
            }
            await api('save', { id: questionnaire?.id, title: title.value,
                visibility: publicChoice.checked ? 'public' : 'private', public_read_only: publicChoice.checked && readOnly.checked,
                questions: payload });
            await closeEditor();
        } finally {
            form.inert = false;
        }
    });
}

async function showLibrary(newSession = false) {
    try {
        const questionnaires = await api('questionnaires');
        const actions = element('div', '', { className: 'quiz-actions' });
        actions.append(button('Nouvelle séance', () => openSessionDialog(questionnaires)),
            button('Créer un questionnaire', () => editor()));
        content.replaceChildren(element('h1', 'Questionnaires'), actions);
        if (newSession === true) openSessionDialog(questionnaires);
        if (!questionnaires.length) {
            content.append(element('p', 'Aucun questionnaire enregistré.'));
            return;
        }
        const list = element('ul', '', { className: 'questionnaire-list' });
        for (const questionnaire of questionnaires) {
            const row = element('li');
            const edit = button('Modifier', async () => {
                edit.disabled = true;
                try {
                    editor(await api('questionnaire', { id: questionnaire.id }));
                } catch (error) {
                    announce(error.message);
                    edit.disabled = false;
                }
            });
            edit.setAttribute('aria-label', 'Modifier ' + questionnaire.title);
            const remove = button('Supprimer', async () => {
                if (!confirm('Supprimer le questionnaire « ' + questionnaire.title + ' » ? Les séances existantes sont conservées.')) return;
                remove.disabled = true;
                try {
                    await api('delete-questionnaire', { id: questionnaire.id });
                    await showLibrary();
                } catch (error) {
                    announce(error.message);
                    remove.disabled = false;
                }
            });
            remove.className = 'danger';
            remove.setAttribute('aria-label', 'Supprimer ' + questionnaire.title);
            const details = element('div');
            const status = questionnaire.visibility === 'public'
                ? (Number(questionnaire.public_read_only) === 1 ? 'Public protégé' : 'Public')
                : 'Privé';
            details.append(element('strong', questionnaire.title),
                element('small', status, { className: 'questionnaire-visibility' }));
            row.append(details);
            if (Number(questionnaire.can_edit) === 1) {
                const controls = element('div');
                controls.append(edit, remove);
                row.append(controls);
            }
            list.append(row);
        }
        content.append(list);
    } catch (error) {
        announce(error.message);
    }
}

function openSessionDialog(questionnaires) {
    const dialog = element('dialog', '', { className: 'session-dialog' });
    const title = element('h2', 'Nouvelle séance', { id: 'session-dialog-title' });
    dialog.setAttribute('aria-labelledby', title.id);
    const submitting = () => dialog.querySelector('button[type=submit]:disabled') !== null;
    const close = button('Fermer', () => {
        if (!submitting()) dialog.close();
    });
    dialog.addEventListener('cancel', event => {
        if (submitting()) event.preventDefault();
    });
    const error = element('p', '', { className: 'login-error', hidden: true });
    error.setAttribute('role', 'alert');
    const heading = element('div', '', { className: 'dialog-heading' });
    heading.append(title, close);
    dialog.append(heading, error);

    const form = element('form');
    const type = element('select');
    type.append(element('option', 'Questionnaire personnalisé', { value: 'custom' }),
        element('option', 'Examen blanc', { value: 'exam' }));
    const selection = element('select', '', { required: true });
    selection.append(element('option', 'Choisir un questionnaire', { value: '' }));
    questionnaires.forEach(quiz => selection.append(element('option', quiz.title, { value: quiz.id })));
    const questionnaireField = element('div');
    questionnaireField.append(field('Questionnaire', selection));
    const level = element('select', '', { required: true });
    level.append(element('option', 'Choisir un niveau', { value: '' }));
    const bank = element('select', '', { required: true });
    const theme = element('select', '', { disabled: true });
    const themeRow = element('div', '', { className: 'theme-picker-row' });
    const addTheme = button('+', () => {
        if (theme.value === 'all') selectedThemes = null;
        else {
            selectedThemes ??= new Set();
            selectedThemes.add(Number(theme.value));
        }
        renderThemes();
    });
    addTheme.setAttribute('aria-label', 'Ajouter le thème');
    const chosenThemes = element('ul', '', { className: 'chosen-themes', ariaLabel: 'Thèmes sélectionnés' });
    themeRow.append(field('Thèmes du site', theme), addTheme);
    const themeField = element('div', '', { className: 'theme-picker', hidden: true });
    themeField.append(themeRow, chosenThemes);
    const defaults = { 1: 30, 2: 40, 3: 40 };
    const count = element('input', '', { type: 'number', min: 1, max: 10000, required: true });
    const countField = field('Nombre de questions', count);
    const available = element('p', '', { role: 'status', hidden: true });
    const bankStatus = element('p', 'Chargement des banques…', { role: 'status' });
    const manageBanks = element('a', 'Gérer mes banques et télécharger la trame', { href: '?mode=admin&section=exams#site-banks' });
    const examFields = element('fieldset', '', { className: 'session-exam-fields', hidden: true, disabled: true });
    examFields.append(element('legend', 'Banque de questions'), bankStatus, field('Niveau ou banque du site', level),
        field('Fichier de questions', bank), themeField, countField, available, manageBanks);
    let banks = [];
    let themes = [];
    let selectedThemes = null;
    let themeRequest = 0;
    let loadingBanks = false;
    let banksLoaded = false;

    function updateAddTheme() {
        addTheme.disabled = !theme.value || (theme.value === 'all' && selectedThemes === null);
    }

    function renderThemes() {
        const picked = selectedThemes === null ? themes : [...selectedThemes].map(index => themes[index]);
        const min = picked.length;
        const max = picked.reduce((sum, item) => sum + item.count, 0);
        const previous = count.value;
        count.min = Math.max(1, min);
        count.max = Math.max(1, max);
        count.disabled = !min;
        count.value = min ? Math.max(min, Math.min(Number(previous || 40), max)) : '';
        available.textContent = !min ? 'Ajoutez au moins un thème.'
            : min === max ? max + (max === 1 ? ' question à tirer.' : ' questions à tirer.')
                : 'De ' + min + ' à ' + max + ' questions.';
        theme.replaceChildren(element('option', 'Choisir un thème', { value: '' }),
            element('option', 'Tous les thèmes', { value: 'all' }),
            ...themes.flatMap((item, index) => selectedThemes?.has(index) ? [] :
                [element('option', item.name + ' (' + item.count + ')', { value: index })]));
        updateAddTheme();
        if (selectedThemes === null) {
            chosenThemes.replaceChildren(element('li', 'Tous les thèmes'));
        } else {
            chosenThemes.replaceChildren(...[...selectedThemes].map(index => {
                const item = themes[index];
                const row = element('li', item.name);
                const remove = button('−', () => {
                    selectedThemes.delete(index);
                    renderThemes();
                    theme.focus();
                });
                remove.setAttribute('aria-label', 'Retirer ' + item.name);
                row.append(remove);
                return row;
            }));
        }
    }

    async function updateBank() {
        const request = ++themeRequest;
        const site = level.value === 'site';
        themeField.hidden = true;
        countField.hidden = site;
        theme.disabled = true;
        addTheme.disabled = true;
        themes = [];
        selectedThemes = null;
        theme.replaceChildren();
        chosenThemes.replaceChildren();
        count.min = 1;
        count.max = 10000;
        count.value = defaults[level.value] ?? '';
        available.hidden = !site && !level.value;
        count.disabled = true;
        available.textContent = bank.value ? 'Chargement des thèmes…'
            : site && bank.options.length <= 1 ? 'Ajoutez une banque de questions du site pour continuer.' : 'Choisissez un fichier de questions.';
        if (!bank.value) return;
        try {
            const result = await api(site ? 'site-bank-themes' : 'ssiap-bank-limits', { bank_id: bank.value });
            if (request !== themeRequest) return;
            if (!site) {
                if (!result.min) throw new Error('Cette banque ne contient aucune question complète.');
                count.min = result.min;
                count.max = Math.min(10000, result.max);
                count.value = Math.max(Number(count.min), Math.min(Number(count.value), Number(count.max)));
                count.disabled = false;
                available.textContent = count.min === count.max ? count.min + ' questions à tirer.'
                    : 'De ' + count.min + ' à ' + count.max + ' questions, avec au moins une par thème.';
                return;
            }
            themes = result;
            theme.disabled = false;
            themeField.hidden = false;
            countField.hidden = false;
            renderThemes();
        } catch (failure) {
            if (request === themeRequest) available.textContent = failure.message;
        }
    }

    function updateLevel() {
        const matchingBanks = banks.filter(item => String(item.level) === level.value);
        bank.replaceChildren(...(level.value === 'site' ? [element('option', 'Choisir un fichier', { value: '' })] : []),
            ...matchingBanks.map(item => element('option', item.original_name, { value: item.id })));
        updateBank();
        updateSeconds();
    }

    async function loadBanks() {
        if (loadingBanks || banksLoaded) return;
        loadingBanks = true;
        try {
            banks = await api('exam-banks');
            const levels = [...new Set(banks.filter(item => item.level !== 'site').map(item => String(item.level)))];
            levels.forEach(value => level.append(element('option', 'SSIAP ' + value, { value })));
            level.append(element('option', 'Questions du site', { value: 'site' }));
            bankStatus.hidden = true;
            if (levels.length === 1 || levels.length === 0) {
                level.value = levels[0] ?? 'site';
                updateLevel();
            }
            banksLoaded = true;
        } catch (failure) {
            bankStatus.textContent = failure.message;
        } finally {
            loadingBanks = false;
        }
    }

    const seconds = element('input', '', { type: 'number', value: '60', min: 1, max: 3600, required: true });
    function updateSeconds() {
        const ssiap = type.value === 'exam' && level.value !== 'site';
        seconds.min = ssiap ? 30 : 1;
        seconds.max = ssiap ? 60 : 3600;
        if (ssiap) seconds.value = Math.min(60, Math.max(30, Number(seconds.value) || 60));
    }

    function updateType() {
        const exam = type.value === 'exam';
        questionnaireField.hidden = exam;
        selection.disabled = exam;
        examFields.hidden = !exam;
        examFields.disabled = !exam;
        updateSeconds();
        if (exam) loadBanks();
    }
    type.addEventListener('change', updateType);
    level.addEventListener('change', updateLevel);
    bank.addEventListener('change', updateBank);
    theme.addEventListener('change', updateAddTheme);

    const participants = element('fieldset', '', { className: 'participant-fields' });
    const rows = element('div', '', { className: 'participant-rows' });
    const add = button('+', () => addParticipant().focus());
    add.setAttribute('aria-label', 'Ajouter un participant');
    add.className = 'participant-add';
    const participantControls = element('div', '', { className: 'participant-controls' });
    participantControls.append(rows, add);
    participants.append(element('legend', 'Participants'), participantControls);

    function addParticipant() {
        const row = element('div', '', { className: 'participant-row' });
        const name = element('input', '', { required: true, maxLength: 200, placeholder: 'Prénom' });
        name.setAttribute('aria-label', 'Prénom du participant');
        const remove = button('-', () => {
            const participant = name.value.trim();
            if (participant && !confirm('Êtes-vous sûr de vouloir supprimer le participant « ' + participant + ' » ?')) return;
            if (rows.children.length === 1) {
                name.value = '';
                name.focus();
                return;
            }
            row.remove();
            add.focus();
        });
        remove.className = 'danger';
        remove.setAttribute('aria-label', 'Retirer ce participant');
        row.append(name, remove);
        rows.append(row);
        return name;
    }

    addParticipant();
    form.append(field('Type de séance', type), questionnaireField, examFields, field('Temps par question (secondes)', seconds));
    let qrLogo = null;
    if (body.dataset.sessionQrLogos !== undefined) {
        const logos = JSON.parse(body.dataset.sessionQrLogos);
        qrLogo = element('select', '', { name: 'qr_logo_id' });
        qrLogo.append(element('option', 'Logo de l’administration', { value: '' }),
            ...logos.map(logo => element('option', logo.name, { value: logo.id })));
        const logoRow = element('span', '', { className: 'session-qr-logo-row' });
        const preview = element('span', '', { className: 'session-qr-logo-preview' });
        const logoImage = element('img', '', { alt: '' });
        const updatePreview = () => {
            const logoId = qrLogo.value || body.dataset.logoId;
            preview.hidden = !logoId;
            if (logoId) {
                logoImage.src = logoId === 'default'
                    ? 'images/quizz-icon.png?v=2'
                    : 'ajax/qr.php?id=' + encodeURIComponent(logoId);
            } else {
                logoImage.removeAttribute('src');
            }
        };
        preview.append(logoImage);
        logoRow.append(qrLogo, preview);
        qrLogo.addEventListener('change', updatePreview);
        updatePreview();
        form.append(field('Logo du QR code de la séance', logoRow));
    }
    form.append(participants, element('button', 'Créer la séance', { type: 'submit' }));
    dialog.append(form);
    formSubmit(form, async () => {
        error.hidden = true;
        const names = [...rows.querySelectorAll('input')].map(input => input.value.trim());
        if (names.some(name => !name)) throw new Error('Renseignez le prénom de chaque participant.');
        const exam = type.value === 'exam';
        if (exam && level.value === 'site' && count.disabled) throw new Error('Choisissez une banque et au moins un thème.');
        if (exam && count.disabled) throw new Error('Choisissez une banque SSIAP disponible.');
        const source = exam ? { bank_id: bank.value, exam_level: level.value, question_count: Number(count.value) } : { id: selection.value };
        if (exam && level.value === 'site') source.themes = selectedThemes === null ? null : [...selectedThemes];
        if (qrLogo?.value) source.qr_logo_id = Number(qrLogo.value);
        const session = await api('create', { ...source, session_type: type.value, names: names.join('\n'),
            question_seconds: Number(seconds.value) });
        title.textContent = 'Codes participants';
        const list = element('ul');
        session.participants.forEach(p => list.append(element('li', p.name + ' · ' + p.code)));
        const room = element('a', 'Ouvrir la salle d’attente', { href: '?mode=host&code=' + session.code, className: 'primary' });
        form.replaceWith(element('p', 'Les codes sont aussi affichés dans la salle d’attente.'), list, room);
        room.focus();
    }, message => {
        error.textContent = message;
        error.hidden = false;
    });
    dialog.addEventListener('close', () => dialog.remove(), { once: true });
    content.append(dialog);
    dialog.showModal();
}

function unlockSound() {
    const Audio = window.AudioContext || window.webkitAudioContext;
    if (Audio) {
        audio ||= new Audio();
        audio.resume().catch(() => {});
    }
}

function beep() {
    if (!audio || audio.state !== 'running') return;
    for (const [offset, frequency] of [[0, 820], [0.17, 1040]]) {
        const oscillator = audio.createOscillator();
        const gain = audio.createGain();
        const start = audio.currentTime + offset;
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0.001, start);
        gain.gain.linearRampToValueAtTime(0.65, start + 0.015);
        gain.gain.setValueAtTime(0.65, start + 0.10);
        gain.gain.exponentialRampToValueAtTime(0.001, start + 0.16);
        oscillator.connect(gain).connect(audio.destination);
        oscillator.start(start);
        oscillator.stop(start + 0.16);
    }
}

function showJoin() {
    active = false;
    view = '';
    const form = element('form');
    const session = element('input', '', { value: code, required: true, maxLength: 12, autocomplete: 'off' });
    const invite = element('input', '', {
        required: true, maxLength: 6, autocomplete: 'off', inputMode: 'numeric', pattern: '[0-9]{6}',
        title: 'Saisissez les six chiffres du code participant.',
    });
    invite.addEventListener('input', () => {
        invite.value = invite.value.replace(/[^0-9]/g, '');
    });
    form.append(field('Code de séance', session), field('Code participant', invite),
        element('button', 'Rejoindre la séance', { type: 'submit' }));
    content.replaceChildren(element('h1', 'Rejoindre un quiz'), form);
    formSubmit(form, async () => {
        unlockSound();
        const nextCode = session.value.trim().toUpperCase();
        if (nextCode !== code) questionNumber = 0;
        code = nextCode;
        await api('join', { invite: invite.value });
        history.replaceState(null, '', '?mode=play&code=' + encodeURIComponent(code));
        active = true;
        poll();
    });
}

function publicLink() {
    const url = new URL(body.dataset.publicUrl || location.pathname, location.origin);
    url.searchParams.set('mode', 'play');
    url.searchParams.set('code', code);
    return url.href;
}

function projectionQr(sessionLogoId) {
    const link = publicLink();
    const qr = element('div', '', { className: 'qr' });
    if (typeof renderQuizQr === 'function') {
        renderQuizQr(qr, link, sessionLogoId ?? body.dataset.logoId, body.dataset.logoSize, 640);
    }
    return qr;
}

function answerLetter(index) {
    let label = '';
    for (let number = index + 1; number > 0; number = Math.floor((number - 1) / 26)) {
        label = String.fromCharCode(65 + ((number - 1) % 26)) + label;
    }
    return label;
}

function projectedQuestion(question, correct = [], target = content, mediaTarget = target) {
    const options = element('ol', '', { className: 'projected-options' });
    question.options.forEach((option, index) => {
        options.append(element('li', answerLetter(index) + '. ' + option + (correct.includes(index) ? ' (bonne réponse)' : ''),
            { className: correct.includes(index) ? 'correct' : '' }));
    });
    target.append(element('h2', question.text));
    if (question.media_id) {
        const video = question.media_id.endsWith('.mp4');
        const media = questionMediaElement(questionMediaUrl(question.media_id, { code }), video);
        mediaTarget.append(media);
    }
    target.append(options);
}

function fitLiveQuestion() {
    if (!content.classList.contains('live-question')) return;
    const question = content.firstElementChild;
    const style = getComputedStyle(content);
    const height = content.getBoundingClientRect().height - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
    if (height <= 0) return;

    let lower = 1;
    let upper = Math.floor(height);
    while (lower < upper) {
        const size = Math.ceil((lower + upper) / 2);
        question.style.setProperty('--question-font-size', size + 'px');
        if (question.getBoundingClientRect().height <= height) lower = size;
        else upper = size - 1;
    }
    question.style.setProperty('--question-font-size', lower + 'px');
}

function drawFittedQuestion(question, { correct = [], review = [], paused = false, duration = null, number } = {}) {
    let frame = content.querySelector('.live-question-frame');
    if (!frame) {
        frame = element('div', '', { className: 'live-question-frame' });
        content.replaceChildren(frame);
    }
    const liveKey = duration === null ? '' : String(number);
    if (liveKey === '' || frame.dataset.liveQuestion !== liveKey) {
        const hasMedia = Boolean(question.media_id);
        frame.classList.toggle('has-question-media', hasMedia);
        frame.replaceChildren();
        const copy = hasMedia ? element('div', '', { className: 'live-question-copy' }) : frame;
        if (hasMedia) frame.append(copy);
        projectedQuestion(question, correct, copy, frame);
        if (review.length) copy.append(correctionReview(review));
        if (duration !== null) copy.append(element('p', '', { className: 'projection-response-count', role: 'status' }));
        frame.dataset.liveQuestion = liveKey;
    }
    const video = frame.querySelector('video');
    if (video && duration !== null) {
        if (paused) video.pause();
        else if (!video.ended) video.play().catch(() => {});
    }
    content.classList.add('live-question');
    const clock = content.querySelector('.quiz-clock-dial');
    if (duration !== null && !clock) content.append(createClock({ duration, dial: true }));
    else if (duration === null) clock?.remove();
    const watermark = content.querySelector('.projection-pause');
    if (paused && !watermark) {
        content.append(element('div', 'PAUSE', { className: 'projection-pause', role: 'status' }));
    } else if (!paused) watermark?.remove();
    if (!projectionSizer) {
        projectionSizer = new ResizeObserver(fitLiveQuestion);
        projectionSizer.observe(content);
    }
    fitLiveQuestion();
}

function drawHandset(data) {
    const handset = element('div', '', { className: 'handset' });
    const display = element('div', '', { className: 'handset-screen' });
    display.setAttribute('aria-live', 'polite');
    const readout = element('strong', '', { className: 'handset-readout' });
    const state = element('span', '', { className: 'handset-status' });
    const selected = data.answered ? new Set(data.selected || []) : handsetDraft;
    display.append(state, readout);
    const heading = element('div', '', { className: 'handset-heading' });
    heading.append(element('h1', 'Quizz'));
    if (data.status === 'running') heading.append(createClock({ duration: data.seconds }));
    handset.append(heading, display);
    if (data.status === 'waiting') {
        state.textContent = 'Salle d’attente';
        readout.textContent = data.name;
    } else if (data.status === 'finished') {
        state.textContent = 'Note finale';
        readout.textContent = data.score.toLocaleString('fr-FR') + ' / 20';
    } else {
        const pad = element('div', '', { className: 'handset-keys' });
        const controls = element('div', '', { className: 'handset-controls' });
        handset.append(pad, controls);
        let saving = false;
        const keys = [];
        const erase = button('Effacer', () => {
            selected.clear();
            refresh();
        });
        erase.className = 'danger';
        const validate = button('Valider', async () => {
            if (data.paused || saving || !selected.size || performance.now() >= clockEnds) return;
            saving = true;
            refresh();
            try {
                draw(await api('answer', { number: data.number, selected: [...selected] }));
                announce();
            } catch (error) {
                announce(error.message);
            } finally {
                saving = false;
                refresh();
            }
        });
        validate.className = 'validate';
        controls.append(erase, validate);
        for (let index = 0; index < data.option_count; index++) {
            const key = button(answerLetter(index), () => {
                if (selected.has(index)) selected.delete(index);
                else selected.add(index);
                refresh();
            });
            keys.push(key);
            pad.append(key);
        }
        function refresh() {
            const closed = performance.now() >= clockEnds;
            const locked = data.paused || data.answered || saving || closed;
            state.textContent = 'Question ' + data.number + ' / ' + data.total
                + (data.paused ? ' · En pause' : data.answered ? ' · Réponse enregistrée' : closed ? ' · Temps écoulé' : '');
            readout.textContent = [...selected].sort((x, y) => x - y).map(answerLetter).join(' ') || '…';
            keys.forEach((key, index) => {
                key.disabled = locked;
                key.setAttribute('aria-pressed', String(selected.has(index)));
            });
            erase.disabled = locked || !selected.size;
            validate.disabled = locked || !selected.size;
        }
        refreshHandset = refresh;
        refresh();
    }
    if (data.status !== 'finished' && (!audio || audio.state !== 'running')) {
        const sound = button('Activer le son', () => {
            unlockSound();
            sound.hidden = true;
        });
        handset.append(sound);
    }
    content.append(handset);
}

let refreshHandset = null;

function commandButton(label, action, values = {}) {
    return button(label, async event => {
        const control = event.currentTarget;
        if (control.disabled || commandPending) return;
        control.disabled = true;
        commandPending = true;
        commandVersion++;
        try {
            draw(await api(action, values));
            announce();
        } catch (error) {
            announce(error.message);
        } finally {
            commandPending = false;
            control.disabled = false;
            if (active && !busy) {
                clearTimeout(timer);
                timer = setTimeout(poll, 0);
            }
        }
    });
}

function drawCorrection(data) {
    if (mode === 'host') {
        const current = data.correction_number;
        const navigation = element('div', '', { className: 'correction-controls' });
        navigation.setAttribute('role', 'group');
        navigation.setAttribute('aria-label', 'Navigation dans la correction');
        const previous = commandButton('← Correction précédente', 'correction', { target: current - 1 });
        previous.className = 'correction-previous';
        previous.disabled = current <= 1;
        const next = commandButton(current ? 'Correction suivante →' : 'Démarrer la correction →',
            'correction', { target: current + 1 });
        next.className = 'correction-next';
        next.disabled = current >= data.total;
        navigation.append(previous, next);
        content.append(navigation);
    }
    if (!data.correction) {
        content.append(element('p', 'La correction est par question.'));
        return;
    }
    content.append(element('h2', 'Correction ' + data.correction_number + ' / ' + data.total));
    content.append(element('p', 'Bonne réponse : ' + data.correction.correct.map(answerLetter).join(', ')));
    content.append(correctionReview(data.review));
    if (mode === 'host' && data.results) {
        const details = element('details');
        details.append(element('summary', 'Notes finales'));
        const scores = element('ul');
        data.results.forEach(p => scores.append(element('li', p.display_name + ' · ' +
            sessionScore(p.points, data.total))));
        details.append(scores);
        content.append(details);
    }
}

function correctionReview(answers) {
    const review = element('ul', '', { className: 'roster correction-roster' });
    review.setAttribute('aria-label', 'Réponses des apprenants');
    for (const answer of answers) {
        const sent = answer.selected_options === null ? [] : JSON.parse(answer.selected_options);
        const correct = Number(answer.is_correct) === 1;
        const result = !sent.length ? 'Sans réponse' : correct ? 'Bonne réponse' : 'Réponse incorrecte';
        const statusClass = !sent.length ? 'participant-neutral' : correct ? 'participant-positive' : 'participant-negative';
        const row = element('li', '', { className: statusClass });
        row.append(element('strong', answer.display_name));
        const accessibleResult = element('small', result, { className: 'quiz-visually-hidden' });
        row.append(accessibleResult);
        if (sent.length) {
            row.append(element('span', sent.map(answerLetter).join(', '), { className: 'participant-answer' }));
        }
        review.append(row);
    }
    return review;
}

function recoveryButton(participant) {
    return button('Nouveau code', async event => {
        if (!window.confirm('Remplacer le code de ' + participant.display_name + ' et déconnecter son ancien appareil ?')) return;
        const control = event.currentTarget;
        control.disabled = true;
        try {
            const result = await api('reissue-invite', { participant_id: participant.id });
            const dialog = element('dialog', '', { className: 'session-dialog' });
            const title = element('h2', 'Nouveau code de ' + participant.display_name, { id: 'participant-recovery-title' });
            const action = element('p');
            action.append(button('Fermer', () => dialog.close()));
            dialog.setAttribute('aria-labelledby', title.id);
            dialog.append(title, element('p', 'Communiquez ce code uniquement au participant.'),
                element('strong', result.invite, { className: 'participant-code' }), action);
            dialog.addEventListener('close', () => dialog.remove(), { once: true });
            document.body.append(dialog);
            dialog.showModal();
        } catch (error) {
            announce(error.message);
        } finally {
            control.disabled = false;
        }
    });
}

function updateResponseRoster(list, participants) {
    const status = JSON.stringify(participants);
    if (list.dataset.status === status) return;
    list.dataset.status = status;
    list.replaceChildren(...participants.map(participant => {
        const answered = Number(participant.answered) === 1;
        const row = element('li', '', { className: answered ? 'participant-positive' : 'participant-neutral' });
        row.append(element('strong', participant.display_name),
            element('small', answered ? 'Réponse enregistrée' : 'En attente de réponse'),
            recoveryButton(participant));
        return row;
    }));
}

function draw(data) {
    if (data.number < questionNumber || (view.startsWith('finished:') && data.status !== 'finished')) return;
    const key = [data.status, data.number, data.answered, data.name, data.correction_number, data.paused].join(':');
    if (data.number !== questionNumber) handsetDraft = new Set();
    pausedSeconds = data.paused ? Math.ceil(data.remaining) : null;
    clockEnds = performance.now() + data.remaining * 1000;
    if (mode === 'play' && data.status === 'running' && data.number > questionNumber) beep();
    questionNumber = data.number;
    if (key !== view) {
        view = key;
        refreshHandset = null;
        if (mode === 'screen') {
            if (data.status === 'running') {
                drawFittedQuestion(data.question, { paused: data.paused, duration: data.seconds, number: data.number });
                updateProjectionResponseCount(data.counts);
                return;
            }
            if (data.status === 'finished' && data.correction) {
                drawFittedQuestion(data.correction, { correct: data.correction.correct, review: data.review });
                return;
            }
        }
        content.classList.remove('live-question');
        content.replaceChildren();
        if (mode === 'play') {
            drawHandset(data);
            if (data.status === 'finished') active = false;
            return;
        }
        const title = element('h1', data.title);
        if (data.status === 'running') {
            const heading = element('div', '', { className: 'projection-heading' });
            const details = element('div');
            details.append(title, element('p', 'Question ' + data.number + ' sur ' + data.total, { className: 'question-progress' }));
            if (data.paused) details.append(element('p', 'Séance en pause', { className: 'pause-label', role: 'status' }));
            heading.append(details, createClock({ duration: data.seconds, dial: true }));
            content.append(heading);
        } else {
            content.append(title);
        }
        if (mode === 'host') {
            content.append(element('a', 'Ouvrir la projection', { href: '?mode=screen&code=' + code, target: '_blank', rel: 'noopener', className: 'primary' }));
        }
        if (data.status === 'waiting') {
            const lobbyIntro = element('div', '', { className: 'lobby-intro' });
            lobbyIntro.append(element('h2', 'Salle d’attente'));
            if (mode === 'screen') {
                const sessionCode = element('p', 'Code de séance', { className: 'projection-session-code' });
                sessionCode.append(element('strong', code));
                lobbyIntro.append(sessionCode, projectionQr(data.qr_logo_id));
            } else {
                lobbyIntro.append(element('p', 'Code de séance · ' + code));
                const start = commandButton('Démarrer', 'start');
                start.id = 'start';
                lobbyIntro.append(start, element('p', data.seconds + ' s par question'));
            }
            const lobbyCodes = element('div', '', { className: 'lobby-codes' });
            lobbyCodes.append(element('h3', mode === 'screen' ? 'Participants' : 'Codes participants', { id: 'roster-heading' }));
            lobbyCodes.append(element('ul', '', { id: 'roster', className: 'roster' }));
            const lobby = element('div', '', { className: mode === 'screen' ? 'lobby-projection' : 'lobby-host' });
            lobby.append(lobbyIntro, lobbyCodes);
            content.append(lobby);
        } else if (data.status === 'running') {
            const next = commandButton(data.number === data.total ? 'Terminer les réponses' : 'Question suivante',
                'next-question', { number: data.number });
            next.id = 'next-question';
            const pause = commandButton(data.paused ? 'Reprendre' : 'Mettre en pause', data.paused ? 'resume' : 'pause',
                { number: data.number });
            const actions = element('div', '', { className: 'session-actions' });
            actions.append(pause, next);
            const responseHeading = element('h2', 'Réponses des participants', { id: 'response-roster-heading' });
            const responses = element('ul', '', { id: 'response-roster', className: 'roster response-roster' });
            responses.setAttribute('aria-labelledby', responseHeading.id);
            content.append(actions, responseHeading, responses);
        } else {
            drawCorrection(data);
        }
    }
    if (mode === 'screen' && data.status === 'running') {
        updateProjectionResponseCount(data.counts);
        return;
    }
    const joined = data.roster?.filter(participant => Number(participant.connected) === 1).length;
    const responseRoster = document.querySelector('#response-roster');
    if (responseRoster) updateResponseRoster(responseRoster, data.response_roster ?? []);
    const rosterHeading = document.querySelector('#roster-heading');
    if (rosterHeading) {
        rosterHeading.textContent = (mode === 'screen' ? 'Participants' : 'Codes participants') +
            ' (' + joined + '/' + data.roster.length + ')';
    }
    const roster = document.querySelector('#roster');
    if (roster) {
        const status = JSON.stringify(data.roster);
        if (roster.dataset.status !== status) {
            roster.dataset.status = status;
            roster.replaceChildren(...data.roster.map(p => {
                const connected = Number(p.connected) === 1;
                const row = element('li', '', { className: connected ? 'participant-positive' : 'participant-negative' });
                row.append(element('strong', p.display_name));
                if (p.display_code) {
                    row.append(element('span', p.display_code, { className: 'participant-code' }));
                }
                row.append(element('small', connected ? 'Connecté' : 'En attente'));
                if (mode === 'host' && p.joined_at) row.append(recoveryButton(p));
                return row;
            }));
        }
    }
    const start = document.querySelector('#start');
    if (start) start.disabled = Number(data.counts.joined) === 0;
    const next = document.querySelector('#next-question');
    if (next) next.disabled = data.paused || Number(data.counts.answered) < Number(data.counts.joined);
}

function updateProjectionResponseCount(counts) {
    const counter = content.querySelector('.projection-response-count');
    const answered = Number(counts.answered);
    const joined = Number(counts.joined);
    const message = answered + ' sur ' + joined + (joined === 1 ? ' participant a répondu' : ' participants ont répondu');
    if (counter.textContent !== message) {
        counter.textContent = message;
        fitLiveQuestion();
    }
}

async function poll() {
    if (busy || !active) return;
    clearTimeout(timer);
    busy = true;
    const version = commandVersion;
    try {
        if (!commandPending) {
            const data = await api(mode === 'play' ? 'state' : mode);
            if (!commandPending && version === commandVersion) {
                draw(data);
                announce();
            }
        }
    } catch (error) {
        if (mode === 'play' && error.status === 401) showJoin();
        else {
            announce(error.message);
            if ([401, 404].includes(error.status)) active = false;
        }
    } finally {
        busy = false;
        if (active) timer = setTimeout(poll, 900);
    }
}

if (mode === 'history') {
    if (code) showHistoryResult();
    else showHistory();
}
else if (mode === 'sessions') showLibrary(true);
else if (mode === 'host' && !code) showLibrary();
else if (mode === 'play' && !code) showJoin();
else {
    active = true;
    poll();
}
function createClock({ duration = null, dial = false } = {}) {
    const clock = element('div', '', { id: 'clock', className: 'quiz-clock' });
    clock.setAttribute('role', 'timer');
    clock.setAttribute('aria-label', 'Temps restant');
    if (duration !== null) clock.dataset.duration = String(duration);
    if (dial) {
        clock.classList.add('quiz-clock-dial');
        clock.append(element('span', '', { className: duration > 99 ? 'quiz-clock-value long' : 'quiz-clock-value' }));
    }
    updateClock(clock);
    return clock;
}

function updateClock(clock) {
    const remaining = pausedSeconds ?? Math.max(0, Math.ceil((clockEnds - performance.now()) / 1000));
    const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
    const seconds = String(remaining % 60).padStart(2, '0');
    const timecode = minutes + ':' + seconds;
    const duration = Number(clock.dataset.duration);
    const fraction = duration > 0 ? Math.min(1, remaining / duration) : 1;
    if (duration > 0) {
        clock.dataset.timeBand = fraction <= .25 ? 'critical' : fraction <= .5 ? 'warning'
            : fraction <= .75 ? 'caution' : 'normal';
    } else {
        clock.dataset.level = pausedSeconds !== null ? 'paused' : remaining <= 5 ? 'critical' : remaining <= 15 ? 'warning' : 'normal';
    }
    const dialValue = clock.firstElementChild;
    const value = dialValue && duration <= 99 ? String(remaining).padStart(2, '0') : timecode;
    const display = dialValue ?? clock;
    if (display.textContent !== value) {
        display.textContent = value;
        if (dialValue) clock.style.setProperty('--dial-sweep', Math.ceil(fraction * 60) * 6 + 'deg');
    }
    return remaining;
}

setInterval(() => {
    const clock = document.querySelector('#clock');
    if (clock && updateClock(clock) === 0 && refreshHandset) refreshHandset();
}, 150);
