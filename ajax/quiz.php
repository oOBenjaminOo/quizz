<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';
quiz_require_install();
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_QUIZ_REQUEST'] ?? '') !== '1') {
        http_response_code(405);
        throw new DomainException('Requête invalide.');
    }
    $input = json_decode(file_get_contents('php://input'), true, 64, JSON_THROW_ON_ERROR);
    $action = $input['action'] ?? '';
    $hostActions = ['library', 'questionnaires', 'questionnaire', 'save', 'delete-questionnaire', 'exam-banks', 'site-bank-themes', 'ssiap-bank-limits', 'create', 'host', 'screen', 'start', 'pause', 'resume', 'reissue-invite', 'delete-session', 'next-question', 'correction'];
    $history = in_array($action, ['history-list', 'history-session', 'history-question'], true);
    $permission = match (true) {
        $history => 'quizz.animate',
        $action === 'save-settings' => 'quizz.config.update',
        in_array($action, $hostActions, true) => 'quizz.animate',
        default => null,
    };
    $owner = $permission === null ? null : quiz_host();
    if ($permission !== null && $owner === null) {
        http_response_code(401);
        throw new DomainException('Reconnectez-vous à Quizz.');
    }
    $viewAllHistory = $history && quiz_can('quizz.history.view_all');
    $deleteOthers = ($action === 'delete-session' || $action === 'history-list')
        && quiz_can('quizz.history.view_all') && quiz_can('quizz.history.delete_all');
    $hasPermission = $permission !== null && quiz_can($permission);
    if ($permission !== null && !$hasPermission && !$viewAllHistory && !$deleteOthers) {
        http_response_code(403);
        throw new DomainException('Votre compte ne dispose pas de la permission requise.');
    }
    $manageAll = !$history && $permission === 'quizz.animate' && quiz_can('quizz.questionnaires.manage_all');
    $user = $action === 'create' ? portal_auth_current_user() : null;
    $sessionQrLogo = $action === 'create' ? ($input['qr_logo_id'] ?? null) : null;
    if ($sessionQrLogo !== null && !quiz_can('quizz.sessions.qr_logo')) {
        http_response_code(403);
        throw new DomainException('Votre compte ne peut pas choisir le logo du QR code de la séance.');
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $db = quiz_db();
    if ($history) {
        require __DIR__ . '/../lib/session_history.php';
        if ($action === 'history-list') {
            $page = $input['page'] ?? 1;
            $pageSize = $input['page_size'] ?? 10;
            if (!is_int($page) || $page < 1 || !in_array($pageSize, [10, 25, 50], true)) {
                throw new DomainException('Pagination invalide.');
            }
            $db->beginTransaction();
            $result = quiz_history_sessions($db, $owner, $viewAllHistory, $hasPermission, $deleteOthers, $page, $pageSize);
            $db->commit();
            echo json_encode($result, JSON_THROW_ON_ERROR);
        } else {
            $code = $input['code'] ?? null;
            if (!is_string($code) || !preg_match('/^[A-F0-9]{12}$/D', $code)) {
                throw new DomainException('Code de séance invalide.');
            }
            $number = $action === 'history-question' ? ($input['number'] ?? 0) : null;
            if ($action === 'history-question' && (!is_int($number) || $number < 1)) {
                throw new DomainException('Numéro de question invalide.');
            }
            $db->beginTransaction();
            $result = quiz_history_result($db, $code, $owner, $viewAllHistory, $number);
            $db->commit();
            echo json_encode($result, JSON_THROW_ON_ERROR);
        }
        return;
    }
    if ($action === 'save-settings') {
        $url = quiz_validate_public_url($input['public_url'] ?? null);
        quiz_query($db, 'INSERT INTO quiz_settings (id,public_url,updated_by) VALUES (1,?,?)
            ON DUPLICATE KEY UPDATE public_url=VALUES(public_url), updated_by=VALUES(updated_by)', [$url, $owner]);
        echo json_encode(['public_url' => $url], JSON_THROW_ON_ERROR);
        return;
    }
    $questionnaireAccess = "deleted_at IS NULL AND (owner_subject=? OR visibility='public' OR ?=1)";
    $accessParams = [$owner, (int) $manageAll];
    if ($action === 'library' || $action === 'questionnaires') {
        $questionnaires = quiz_query($db, "SELECT id,title,visibility,public_read_only,
            (owner_subject=? OR ?=1 OR (visibility='public' AND public_read_only=0)) AS can_edit
            FROM questionnaires WHERE $questionnaireAccess ORDER BY id DESC", [...$accessParams, ...$accessParams])->fetchAll();
        if ($action === 'questionnaires') {
            echo json_encode($questionnaires, JSON_THROW_ON_ERROR);
        } else {
            echo json_encode([
                'questionnaires' => $questionnaires,
                'sessions' => quiz_query($db, 'SELECT public_code,title,status,created_at FROM sessions WHERE owner_subject=? ORDER BY id DESC', [$owner])->fetchAll(),
            ], JSON_THROW_ON_ERROR);
        }
        return;
    }
    if (in_array($action, ['questionnaire', 'save', 'delete-questionnaire'], true)) {
        $id = $input['id'] ?? null;
        $existing = null;
        if ($id !== null) {
            if (!filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                throw new DomainException('Identifiant du questionnaire invalide.');
            }
            $db->beginTransaction();
            $existing = quiz_query($db, "SELECT id,title,questions,visibility,public_read_only,owner_subject FROM questionnaires
                WHERE id=? AND $questionnaireAccess FOR UPDATE", [$id, ...$accessParams])->fetch();
        }
        if (($id !== null || $action !== 'save') && !$existing) {
            http_response_code(404);
            throw new DomainException('Questionnaire introuvable.');
        }
        $canShare = !$existing || $manageAll || $existing['owner_subject'] === $owner;
        if ($existing && !$canShare && (bool) $existing['public_read_only']) {
            http_response_code(403);
            throw new DomainException('Ce questionnaire public est protégé.');
        }
        if ($action === 'questionnaire') {
            $existing['public_read_only'] = (bool) $existing['public_read_only'];
            $existing['questions'] = json_decode($existing['questions'], true, 64, JSON_THROW_ON_ERROR);
            $existing['can_share'] = $canShare;
            unset($existing['owner_subject']);
            $db->commit();
            echo json_encode($existing, JSON_THROW_ON_ERROR);
            return;
        }
        if ($action === 'delete-questionnaire') {
            quiz_query($db, 'UPDATE questionnaires SET deleted_at=UTC_TIMESTAMP() WHERE id=?', [$id]);
            $db->commit();
            echo '{}';
            return;
        }
        $title = quiz_text($input['title'] ?? null, 200);
        $validatedQuestions = quiz_questions($input['questions'] ?? null);
        $previousQuestions = $existing ? json_decode($existing['questions'], true, 64, JSON_THROW_ON_ERROR) : [];
        quiz_media_check_save($validatedQuestions, $previousQuestions, $owner);
        $questions = json_encode($validatedQuestions, JSON_THROW_ON_ERROR);
        $visibility = $input['visibility'] ?? ($existing['visibility'] ?? 'private');
        if (!in_array($visibility, ['private', 'public'], true)) {
            throw new DomainException('Choisissez une visibilité valide.');
        }
        $readOnly = $input['public_read_only'] ?? (bool) ($existing['public_read_only'] ?? false);
        if (!is_bool($readOnly)) {
            throw new DomainException('Choisissez une protection valide.');
        }
        $readOnly = $visibility === 'public' && $readOnly;
        if ($existing) {
            if (!$canShare && ($visibility !== $existing['visibility'] || $readOnly !== (bool) $existing['public_read_only'])) {
                http_response_code(403);
                throw new DomainException('Seul l’auteur ou un gestionnaire peut changer le partage.');
            }
            quiz_query($db, 'UPDATE questionnaires SET title=?,questions=?,visibility=?,public_read_only=? WHERE id=?',
                [$title, $questions, $visibility, (int) $readOnly, $id]);
            $db->commit();
        } else {
            $db->beginTransaction();
            quiz_lock_active_owner($db, $owner);
            quiz_query($db, 'INSERT INTO questionnaires (owner_subject,title,questions,visibility,public_read_only) VALUES (?,?,?,?,?)',
                [$owner, $title, $questions, $visibility, (int) $readOnly]);
            $db->commit();
        }
        echo '{}';
        return;
    }
    if ($action === 'exam-banks') {
        $banks = quiz_query($db, "SELECT id,level,original_name FROM quiz_exam_files
            WHERE active=1 AND format IN ('xlsxs','xlsx') ORDER BY level,created_at DESC,id DESC")->fetchAll();
        $banks = array_merge($banks, quiz_query($db, "SELECT id,'site' AS level,original_name FROM quiz_site_banks
            WHERE owner_subject=? AND active=1 ORDER BY created_at DESC,id DESC", [$owner])->fetchAll());
        echo json_encode($banks, JSON_THROW_ON_ERROR);
        return;
    }
    if ($action === 'ssiap-bank-limits') {
        require_once __DIR__ . '/../lib/ssiap.php';
        $id = filter_var($input['bank_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            throw new DomainException('Choisissez une banque SSIAP.');
        }
        $bank = quiz_ssiap_session_bank($db, $id);
        $themes = quiz_ssiap_read($bank['contents'], (int) $bank['level'], $bank['format']);
        echo json_encode(['min' => count(array_filter($themes)), 'max' => array_sum(array_map('count', $themes))], JSON_THROW_ON_ERROR);
        return;
    }
    if ($action === 'site-bank-themes') {
        require_once __DIR__ . '/../lib/site_questions.php';
        $bank = quiz_site_bank($db, $owner, $input['bank_id'] ?? null);
        $themes = array_map(fn ($questions) => ['name' => $questions[0]['theme'], 'count' => count($questions)], $bank['questions']);
        echo json_encode($themes, JSON_THROW_ON_ERROR);
        return;
    }
    if ($action === 'create') {
        $db->beginTransaction();
        quiz_lock_active_owner($db, $owner);
        $logoId = null;
        if ($sessionQrLogo !== null) {
            $logoId = (is_int($sessionQrLogo) || is_string($sessionQrLogo))
                ? filter_var($sessionQrLogo, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if (!$logoId || !quiz_query($db, 'SELECT id FROM quiz_qr_logos WHERE id=? LOCK IN SHARE MODE', [$logoId])->fetchColumn()) {
                throw new DomainException('Choisissez un logo QR disponible.');
            }
        }
        $type = $input['session_type'] ?? 'custom';
        if (!in_array($type, ['custom', 'exam'], true)) {
            throw new DomainException('Choisissez un type de séance valide.');
        }
        $site = $type === 'exam' && ($input['exam_level'] ?? null) === 'site';
        $exam = $type === 'exam' && !$site;
        $names = array_values(array_filter(array_map('trim', preg_split('/\R/u', $input['names'] ?? '')), 'strlen'));
        if (!$names) {
            throw new DomainException('Ajoutez des participants.');
        }
        $seconds = filter_var($input['question_seconds'] ?? 60, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $exam ? 30 : 1, 'max_range' => $exam ? 60 : 3600],
        ]);
        if ($seconds === false) {
            throw new DomainException($exam ? 'Choisissez une durée de 30 à 60 secondes.' : 'Choisissez une durée de 1 à 3 600 secondes.');
        }
        if ($site) {
            require_once __DIR__ . '/../lib/site_questions.php';
            $bank = quiz_site_bank($db, $owner, $input['bank_id'] ?? null, true);
            $count = filter_var($input['question_count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            $theme = $input['themes'] ?? $input['theme'] ?? null;
            if ($count === false || ($theme !== null && !is_array($theme) && !is_int($theme))) {
                throw new DomainException('Choisissez un thème et un nombre de questions valide.');
            }
            $questionnaire = [
                'id' => null,
                'title' => mb_substr('Questions du site · ' . pathinfo($bank['original_name'], PATHINFO_FILENAME), 0, 200),
                'questions' => json_encode(quiz_site_draw($bank['questions'], $theme, $count), JSON_THROW_ON_ERROR),
            ];
        } elseif ($exam) {
            require_once __DIR__ . '/../lib/ssiap.php';
            $bankId = filter_var($input['bank_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $count = filter_var($input['question_count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
            if (!$bankId || !$count) {
                throw new DomainException('Choisissez une banque et un nombre de questions valide.');
            }
            $bank = quiz_ssiap_session_bank($db, $bankId, true);
            $level = (int) $bank['level'];
            $questionnaire = [
                'id' => null,
                'title' => 'Examen blanc SSIAP ' . $level,
                'questions' => json_encode(quiz_ssiap_draw($bank['contents'], $level, $count, $bank['format']), JSON_THROW_ON_ERROR),
            ];
        } else {
            $questionnaire = quiz_query($db, "SELECT id,title,questions FROM questionnaires WHERE id=? AND $questionnaireAccess FOR UPDATE",
                [$input['id'] ?? 0, ...$accessParams])->fetch();
            if (!$questionnaire) {
                throw new DomainException('Choisissez un questionnaire.');
            }
        }
        $code = quiz_code();
        $hostName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: ($user['username'] ?? null);
        quiz_query($db, 'INSERT INTO sessions (questionnaire_id,owner_subject,host_name,public_code,title,questions,question_seconds) VALUES (?,?,?,?,?,?,?)',
            [$questionnaire['id'], $owner, $hostName === null ? null : mb_substr($hostName, 0, 200),
                $code, $questionnaire['title'], $questionnaire['questions'], $seconds]);
        $id = (int) $db->lastInsertId();
        if ($logoId !== null) {
            quiz_query($db, 'INSERT INTO quiz_session_qr_logos (session_id,logo_id) VALUES (?,?)', [$id, $logoId]);
        }
        foreach ($names as $index => $name) {
            $invite = quiz_code();
            $name = quiz_text($name, 200);
            quiz_query($db, 'INSERT INTO participants (session_id,id,display_name,access_code_hash) VALUES (?,?,?,UNHEX(SHA2(?,256)))',
                [$id, $index + 1, $name, $invite]);

        }
        quiz_assign_display_codes($db, $id);
        $participants = quiz_query($db, 'SELECT display_name AS name, display_code AS code FROM participants WHERE session_id=? ORDER BY id', [$id])->fetchAll();
        $db->commit();
        echo json_encode(['code' => $code, 'participants' => $participants]);
        return;
    }

    $code = is_string($input['code'] ?? null) ? strtoupper(trim($input['code'])) : '';
    if (!preg_match('/^[A-F0-9]{12}$/D', $code) || !in_array($action, ['host', 'screen', 'start', 'join', 'state', 'answer', 'pause', 'resume', 'reissue-invite', 'delete-session', 'next-question', 'correction'], true)) {
        throw new DomainException('Code de séance invalide.');
    }
    if ($action === 'join') {
        $invite = is_string($input['invite'] ?? null) ? strtoupper(trim($input['invite'])) : '';
        if (!preg_match('/^(?:[0-9]{6}|[A-F0-9]{12})$/D', $invite)) {
            throw new DomainException('Code individuel invalide ou expiré.');
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $joinIpKey = hash('sha256', "join-ip:$ip");
        $joinSessionKey = hash('sha256', "join-session-ip:$code:$ip");
        if (!quiz_attempts_available($db, $joinIpKey, 240) || !quiz_attempts_available($db, $joinSessionKey, 120)) {
            http_response_code(429);
            throw new DomainException('Trop de tentatives. Réessayez dans quelques minutes.');
        }
    }
    $db->beginTransaction();
    $session = quiz_query($db, 'SELECT * FROM sessions WHERE public_code=? FOR UPDATE', [$code])->fetch();
    $own = $session && $session['owner_subject'] === $owner;
    $allowed = $action === 'delete-session'
        ? ($own && $hasPermission) || ($session && !$own && $deleteOthers && $session['status'] === 'finished')
        : $owner === null || $own;
    if (!$session || !$allowed) {
        if ($action === 'join') {
            $db->rollBack();
            quiz_record_attempt($db, $joinIpKey);
        }
        http_response_code(404);
        throw new DomainException('Séance introuvable.');
    }
    $id = (int) $session['id'];
    if ($action === 'delete-session') {
        quiz_query($db, 'DELETE FROM answers WHERE session_id=?', [$id]);
        quiz_query($db, 'DELETE FROM participants WHERE session_id=?', [$id]);
        quiz_query($db, 'DELETE FROM sessions WHERE id=?', [$id]);
        $db->commit();
        echo '{}';
        return;
    }
    if ($action === 'reissue-invite') {
        $participantId = filter_var($input['participant_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$participantId || $session['status'] === 'finished'
            || !quiz_query($db, 'SELECT id FROM participants WHERE session_id=? AND id=? AND joined_at IS NOT NULL',
                [$id, $participantId])->fetchColumn()) {
            throw new DomainException('Ce participant ne peut pas recevoir un nouveau code.');
        }
        // Keep the seat and answers. Recovery codes are sent only to the session owner.
        $used = array_fill_keys(quiz_query($db, 'SELECT display_code FROM participants
            WHERE session_id=? AND display_code IS NOT NULL', [$id])->fetchAll(PDO::FETCH_COLUMN), true);
        $newCode = quiz_new_display_code($used);
        quiz_query($db, 'UPDATE participants SET display_code=?,access_code_hash=UNHEX(SHA2(?,256)),browser_token_hash=NULL
            WHERE session_id=? AND id=?', [$newCode, quiz_code(), $id, $participantId]);
        $db->commit();
        echo json_encode(['invite' => $newCode], JSON_THROW_ON_ERROR);
        return;
    }
    $participant = null;
    $cookie = 'quiz_' . $code;
    if ($action === 'join') {
        if (!quiz_attempts_available($db, $joinSessionKey, 120)) {
            http_response_code(429);
            throw new DomainException('Trop de tentatives. Réessayez dans quelques minutes.');
        }
        $participant = quiz_query($db, 'SELECT id,joined_at FROM participants WHERE session_id=? AND browser_token_hash IS NULL
            AND (display_code=? OR (joined_at IS NULL AND access_code_hash=UNHEX(SHA2(?,256))))',
            [$id, $invite, $invite])->fetch();
        if (!$participant || $session['status'] === 'finished' || ($session['status'] !== 'waiting' && !$participant['joined_at'])) {
            quiz_record_attempt($db, $joinIpKey);
            quiz_record_attempt($db, $joinSessionKey);
            $db->commit();
            throw new DomainException('Code individuel invalide ou expiré. Demandez un nouveau code à l’animateur.');
        }
        $token = bin2hex(random_bytes(32));
        quiz_query($db, 'UPDATE participants SET browser_token_hash=UNHEX(SHA2(?,256)), joined_at=COALESCE(joined_at,UTC_TIMESTAMP(6)) WHERE session_id=? AND id=?',
            [$token, $id, $participant['id']]);
        $db->commit();
        $publicUrl = parse_url(quiz_public_url()) ?: [];
        $requestHost = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
        $onPublicHost = !empty($publicUrl['host']) && is_string($requestHost)
            && strcasecmp($requestHost, $publicUrl['host']) === 0;
        $cookiePath = $onPublicHost ? rtrim($publicUrl['path'] ?? '/', '/') . '/' : quiz_app_path();
        $isHttps = quiz_https();
        setcookie($cookie, $token, [
            'expires' => time() + 86400,
            'path' => $cookiePath,
            'httponly' => true,
            'samesite' => 'Strict',
            'secure' => $onPublicHost || $isHttps,
        ]);
        echo '{}';
        return;
    }

    if ($owner === null) {
        $participant = quiz_query($db, 'SELECT id,display_name FROM participants WHERE session_id=? AND browser_token_hash=UNHEX(SHA2(?,256))',
            [$id, $_COOKIE[$cookie] ?? ''])->fetch();
        if (!$participant) {
            http_response_code(401);
            throw new DomainException('Saisissez votre code individuel.');
        }
    }

    $number = (int) $session['question_number'];
    $questions = json_decode($session['questions'], true, 64, JSON_THROW_ON_ERROR);
    $count = quiz_count($db, $id, $number);
    $paused = $session['paused_remaining_us'] !== null;
    $remaining = quiz_remaining($session);
    if ($session['status'] === 'running' && !$paused && $remaining <= 0
        && in_array($action, ['host', 'screen', 'state', 'answer', 'next-question', 'pause'], true)) {
        quiz_advance($db, $session, $questions, max(0, -$remaining));
        if ($action === 'answer') {
            $db->commit();
            http_response_code(409);
            throw new DomainException('Les réponses à cette question sont closes.');
        }
        // The request may have raced the timer. Apply only the timed transition.
        $action = $owner === null ? 'state' : ($action === 'screen' ? 'screen' : 'host');
    }
    if ($action === 'start') {
        if ($session['status'] !== 'waiting' || !quiz_query($db, 'SELECT 1 FROM participants
            WHERE session_id=? AND browser_token_hash IS NOT NULL LIMIT 1', [$id])->fetchColumn()) {
            throw new DomainException('Attendez qu’au moins un participant rejoigne la séance.');
        }
        quiz_query($db, "UPDATE sessions SET status='running' WHERE id=?", [$id]);
        quiz_advance($db, $session, $questions);
    } elseif (in_array($action, ['pause', 'resume'], true)) {
        if ($session['status'] !== 'running' || ($input['number'] ?? null) !== $number) {
            throw new DomainException('La question a changé. Réessayez depuis la salle animateur.');
        }
        if ($action === 'pause' && !$paused) {
            quiz_query($db, 'UPDATE sessions SET paused_remaining_us=GREATEST(1,TIMESTAMPDIFF(MICROSECOND,UTC_TIMESTAMP(6),question_deadline)) WHERE id=?', [$id]);
        } elseif ($action === 'resume' && $paused) {
            quiz_query($db, 'UPDATE sessions SET question_deadline=TIMESTAMPADD(MICROSECOND,paused_remaining_us,UTC_TIMESTAMP(6)),
                paused_remaining_us=NULL WHERE id=?', [$id]);
        }
    } elseif ($action === 'next-question') {
        if ($paused) {
            throw new DomainException('Reprenez la séance avant de passer à la question suivante.');
        }
        if ($session['status'] !== 'running' || ($input['number'] ?? null) !== $number
            || (int) $count['answered'] < (int) $count['joined']) {
            throw new DomainException('Attendez la dernière réponse. Le passage se fera automatiquement à la fin du temps imparti.');
        }
        quiz_advance($db, $session, $questions);
    } elseif ($action === 'correction') {
        $target = $input['target'] ?? null;
        if ($session['status'] !== 'finished' || !is_int($target) || $target < 1 || $target > count($questions)) {
            throw new DomainException('Cette question n’est pas disponible pour la correction.');
        }
        quiz_query($db, 'UPDATE sessions SET correction_number=? WHERE id=?', [$target, $id]);
    } elseif ($action === 'answer') {
        if ($paused) {
            http_response_code(409);
            throw new DomainException('Séance en pause. Attendez la reprise pour valider.');
        }
        if ($session['status'] !== 'running' || ($input['number'] ?? null) !== $number || $remaining <= 0) {
            throw new DomainException('Les réponses à cette question sont closes.');
        }
        $question = $questions[$number - 1];
        $selected = $input['selected'] ?? [];
        if (!is_array($selected) || !$selected) {
            throw new DomainException('Sélectionnez au moins une réponse.');
        }
        foreach ($selected as $index) {
            if (!is_int($index) || !array_key_exists($index, $question['options'])) {
                throw new DomainException('Choix invalide.');
            }
        }
        $selected = array_values(array_unique($selected));
        sort($selected);
        quiz_query($db, 'INSERT INTO answers (session_id,participant_id,question_number,selected_options,is_correct) VALUES (?,?,?,?,?)
            ON DUPLICATE KEY UPDATE participant_id=VALUES(participant_id)',
            [$id, $participant['id'], $number, json_encode($selected), (int) ($selected === $question['correct'])]);
    }

    $session = quiz_query($db, 'SELECT * FROM sessions WHERE id=?', [$id])->fetch();
    $number = (int) $session['question_number'];
    $output = [
        'title' => $session['title'], 'status' => $session['status'], 'number' => $number,
        'total' => count($questions), 'seconds' => (int) $session['question_seconds'], 'counts' => quiz_count($db, $id, $number),
        'paused' => $session['paused_remaining_us'] !== null,
        'remaining' => max(0, quiz_remaining($session)),
    ];
    if ($session['status'] === 'running') {
        $output['option_count'] = count($questions[$number - 1]['options']);
        if ($action === 'screen') {
            $output['question'] = $questions[$number - 1];
            unset($output['question']['correct']);
        } elseif (in_array($action, ['host', 'start', 'pause', 'resume', 'next-question'], true)) {
            $output['response_roster'] = quiz_query($db, 'SELECT p.id, p.display_name, (a.participant_id IS NOT NULL) AS answered
                FROM participants p LEFT JOIN answers a ON a.session_id=p.session_id AND a.participant_id=p.id
                    AND a.question_number=?
                WHERE p.session_id=? AND p.joined_at IS NOT NULL ORDER BY p.id', [$number, $id])->fetchAll();
        }
    }
    if ($action === 'screen' && $session['status'] === 'waiting') {
        $logoId = quiz_query($db, 'SELECT logo_id FROM quiz_session_qr_logos WHERE session_id=?', [$id])->fetchColumn();
        if ($logoId !== false) {
            $output['qr_logo_id'] = (int) $logoId;
        }
    }
    if (($action === 'host' || $action === 'screen') && $session['status'] === 'waiting') {
        quiz_assign_display_codes($db, $id);
        $output['roster'] = quiz_query($db, 'SELECT id,display_name,joined_at,
            CASE WHEN joined_at IS NULL THEN display_code END AS display_code,
            (browser_token_hash IS NOT NULL) AS connected FROM participants WHERE session_id=? ORDER BY id',
            [$id])->fetchAll();
    }
    if ($participant) {
        $output['name'] = $participant['display_name'];
        $answer = quiz_query($db, 'SELECT selected_options FROM answers WHERE session_id=? AND participant_id=? AND question_number=?',
            [$id, $participant['id'], $number])->fetchColumn();
        $output['answered'] = $answer !== false;
        $output['selected'] = $answer === false ? [] : json_decode($answer, true, 64, JSON_THROW_ON_ERROR);
    }
    if ($session['status'] === 'finished') {
        if ($participant) {
            $points = quiz_query($db, 'SELECT COUNT(*) FROM answers WHERE session_id=? AND participant_id=? AND is_correct=1',
                [$id, $participant['id']])->fetchColumn();
            $output['score'] = round(20 * (int) $points / count($questions), 2);
        } else {
            $correction = (int) $session['correction_number'];
            $output['correction_number'] = $correction;
            if ($correction > 0) {
                $question = $questions[$correction - 1];
                $output['correction'] = $action === 'screen' ? $question : ['correct' => $question['correct']];
                $output['review'] = quiz_session_review($db, $id, $correction);
            }
            if ($action !== 'screen') {
                $output['results'] = quiz_session_results($db, $id);
            }
        }
    }
    $db->commit();
    echo json_encode($output, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    if ($error instanceof DomainException || $error instanceof JsonException) {
        if (http_response_code() < 400) {
            http_response_code(422);
        }
        echo json_encode(['error' => $error instanceof DomainException ? $error->getMessage() : 'Données invalides.']);
    } else {
        error_log('Quizz: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Erreur serveur. Réessayez dans un instant.']);
    }
}
