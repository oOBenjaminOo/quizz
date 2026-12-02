<?php
declare(strict_types=1);

function quiz_history_sessions(PDO $db, string $owner, bool $viewAll, bool $animate): array
{
    $sessions = quiz_query($db, 'SELECT public_code,title,status,created_at,owner_subject,host_name FROM sessions'
        . ($viewAll ? '' : ' WHERE owner_subject=?') . ' ORDER BY id DESC', $viewAll ? [] : [$owner])->fetchAll();
    foreach ($sessions as &$session) {
        $session['can_manage'] = $animate && $session['owner_subject'] === $owner;
        unset($session['owner_subject']);
        if (!$session['can_manage'] && $session['status'] !== 'finished') {
            unset($session['public_code']);
        }
    }
    return $sessions;
}

function quiz_history_result(PDO $db, string $code, string $owner, bool $viewAll, ?int $number = null): array
{
    $sql = "SELECT id,title,host_name,created_at,finished_at,questions FROM sessions WHERE public_code=? AND status='finished'";
    $session = $viewAll ? quiz_query($db, $sql, [$code])->fetch()
        : quiz_query($db, $sql . ' AND owner_subject=?', [$code, $owner])->fetch();
    if (!$session) {
        http_response_code(404);
        throw new DomainException('Séance terminée introuvable.');
    }

    $questions = json_decode($session['questions'], true, 64, JSON_THROW_ON_ERROR);
    $session['total'] = count($questions);
    if ($number === null) {
        $session['results'] = quiz_session_results($db, (int) $session['id']);
    } else {
        if ($number < 1 || !isset($questions[$number - 1])) {
            http_response_code(404);
            throw new DomainException('Question introuvable.');
        }
        $session['correction'] = $questions[$number - 1];
        $session['review'] = quiz_session_review($db, (int) $session['id'], $number);
    }
    unset($session['id'], $session['questions']);
    return $session;
}
