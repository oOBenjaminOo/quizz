<?php
declare(strict_types=1);

date_default_timezone_set('UTC');
require_once __DIR__ . '/question_media.php';

require_once __DIR__ . '/standalone.php';
require_once __DIR__ . '/auth.php';

function quiz_db(): PDO
{
    static $db;
    return $db ??= quiz_connect(quiz_config());
}

function quiz_host(): ?string
{
    $user = portal_auth_current_user();
    return portal_auth_is_logged_in() && !empty($user['id']) ? (string) $user['id'] : null;
}

function quiz_can(string $permission): bool
{
    return quiz_host() !== null && portal_auth_has_permission($permission);
}

function quiz_lock_active_owner(PDO $db, string $owner): void
{
    // Account deletion takes the same lock before transferring questionnaires and sessions.
    if (!quiz_query($db, 'SELECT id FROM users WHERE id=? AND active=1 FOR UPDATE', [$owner])->fetchColumn()) {
        http_response_code(403);
        throw new DomainException('Votre compte n’est plus actif.');
    }
}

function quiz_public_url(): string
{
    $configured = quiz_query(quiz_db(), "SELECT public_url FROM quiz_settings WHERE id=1")->fetchColumn();
    return $configured === false ? (quiz_config()['public_url'] ?? '') : (string) $configured;
}

function quiz_validate_public_url(mixed $value): string
{
    if (!is_string($value) || strlen($value) > 2048) {
        throw new DomainException('Saisissez une adresse HTTPS valide.');
    }
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $parts = parse_url($value);
    if (!filter_var($value, FILTER_VALIDATE_URL) || !$parts
        || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        throw new DomainException('Saisissez l’adresse HTTPS complète de Quizz, sans identifiant, paramètres ni fragment.');
    }
    return $value;
}

function quiz_query(PDO $db, string $sql, array $parameters = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    return $statement;
}

function quiz_text(mixed $value, int $limit): string
{
    if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > $limit) {
        throw new DomainException('Un champ obligatoire est vide ou trop long.');
    }
    return trim($value);
}

function quiz_questions(mixed $input): array
{
    if (!is_array($input) || !$input) {
        throw new DomainException('Ajoutez au moins une question.');
    }

    $questions = [];
    foreach ($input as $question) {
        $options = array_map(fn ($option) => quiz_text($option, 300), array_values($question['options'] ?? []));
        $correct = array_values(array_unique($question['correct'] ?? []));
        $multiple = ($question['multiple'] ?? false) === true;
        if (count($options) < 2 || !$correct || (!$multiple && count($correct) !== 1)) {
            throw new DomainException('Vérifiez les choix et les bonnes réponses de chaque question.');
        }
        foreach ($correct as $index) {
            if (!is_int($index) || !array_key_exists($index, $options)) {
                throw new DomainException('Une bonne réponse ne correspond à aucun choix.');
            }
        }
        sort($correct);
        $questions[] = ['text' => quiz_text($question['text'] ?? null, 1000), 'options' => $options,
            'correct' => $correct, 'multiple' => $multiple];
        $mediaId = $question['media_id'] ?? null;
        if ($mediaId !== null) {
            if (!quiz_media_id($mediaId)) {
                throw new DomainException('Média de question invalide.');
            }
            $questions[array_key_last($questions)]['media_id'] = $mediaId;
        }
    }
    return $questions;
}

function quiz_code(): string
{
    return strtoupper(bin2hex(random_bytes(6)));
}

function quiz_count(PDO $db, int $id, int $number): array
{
    return quiz_query($db, 'SELECT
        (SELECT COUNT(*) FROM participants WHERE session_id = ? AND joined_at IS NOT NULL) AS joined,
        (SELECT COUNT(*) FROM answers WHERE session_id = ? AND question_number = ?) AS answered',
        [$id, $id, $number])->fetch();
}

function quiz_session_review(PDO $db, int $sessionId, int $number): array
{
    return quiz_query($db, 'SELECT p.display_name, a.selected_options, a.is_correct
        FROM participants p LEFT JOIN answers a ON a.session_id=p.session_id AND a.participant_id=p.id AND a.question_number=?
        WHERE p.session_id=? AND p.joined_at IS NOT NULL ORDER BY p.id', [$number, $sessionId])->fetchAll();
}

function quiz_session_results(PDO $db, int $sessionId): array
{
    return quiz_query($db, 'SELECT p.display_name, COALESCE(SUM(a.is_correct),0) AS points
        FROM participants p LEFT JOIN answers a ON a.session_id=p.session_id AND a.participant_id=p.id
        WHERE p.session_id=? AND p.joined_at IS NOT NULL GROUP BY p.id,p.display_name ORDER BY p.id', [$sessionId])->fetchAll();
}

function quiz_remaining(array $session): float
{
    if ($session['paused_remaining_us'] !== null) {
        return (int) $session['paused_remaining_us'] / 1_000_000;
    }
    return $session['question_deadline']
        ? (float) (new DateTimeImmutable($session['question_deadline']))->format('U.u') - microtime(true)
        : 0;
}

function quiz_advance(PDO $db, array $session, array $questions, ?float $overdueSeconds = null): void
{
    $duration = (int) $session['question_seconds'];
    $steps = $overdueSeconds === null ? 1 : 1 + (int) floor($overdueSeconds / $duration);
    $next = (int) $session['question_number'] + $steps;
    if ($next > count($questions)) {
        quiz_query($db, "UPDATE sessions SET status='finished', question_deadline=NULL, finished_at=UTC_TIMESTAMP(6) WHERE id=?", [$session['id']]);
        return;
    }
    if ($overdueSeconds === null) {
        quiz_query($db, 'UPDATE sessions SET question_number=?, question_deadline=TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP(6)), advance_reason=NULL WHERE id=?',
            [$next, $duration, $session['id']]);
        return;
    }
    quiz_query($db, "UPDATE sessions SET question_number=?, question_deadline=TIMESTAMPADD(SECOND, ?, question_deadline), advance_reason='timeout' WHERE id=?",
        [$next, $steps * $duration, $session['id']]);
}


function quiz_qr_config(PDO $db): array
{
    return quiz_query($db, 'SELECT logo_id,logo_size FROM quiz_qr_config WHERE id=1')->fetch()
        ?: ['logo_id' => 'default', 'logo_size' => 22];
}

function quiz_new_display_code(array $used): string
{
    if (count($used) >= 900000) {
        throw new DomainException('Il n’y a plus de code participant disponible pour cette séance.');
    }
    do {
        $code = (string) random_int(100000, 999999);
    } while (isset($used[$code]));
    return $code;
}

function quiz_assign_display_codes(PDO $db, int $sessionId): void
{
    $participants = quiz_query($db, 'SELECT id,display_code FROM participants WHERE session_id=?', [$sessionId])->fetchAll();
    $used = array_fill_keys(array_filter(array_column($participants, 'display_code')), true);
    foreach ($participants as $participant) {
        if ($participant['display_code'] !== null) {
            continue;
        }
        $code = quiz_new_display_code($used);
        $used[$code] = true;
        quiz_query($db, 'UPDATE participants SET display_code=? WHERE session_id=? AND id=?',
            [$code, $sessionId, $participant['id']]);
    }
}
