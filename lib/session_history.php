<?php
declare(strict_types=1);

function quiz_history_sessions(
    PDO $db, string $owner, bool $viewAll, bool $animate, bool $deleteOthers, int $page, int $pageSize
): array
{
    $where = $viewAll ? '' : ' WHERE owner_subject=?';
    $parameters = $viewAll ? [] : [$owner];
    $total = (int) quiz_query($db, 'SELECT COUNT(*) FROM sessions' . $where, $parameters)->fetchColumn();
    $pages = max(1, (int) ceil($total / $pageSize));
    $page = min($page, $pages);
    $offset = ($page - 1) * $pageSize;
    $sessions = quiz_query($db, 'SELECT public_code,title,status,created_at,owner_subject,host_name FROM sessions'
        . $where . " ORDER BY id DESC LIMIT $pageSize OFFSET $offset", $parameters)->fetchAll();
    foreach ($sessions as &$session) {
        $own = $session['owner_subject'] === $owner;
        $session['can_manage'] = $animate && $own;
        $session['can_delete'] = $session['can_manage']
            || ($viewAll && $deleteOthers && !$own && $session['status'] === 'finished');
        unset($session['owner_subject']);
        if (!$session['can_manage'] && $session['status'] !== 'finished') {
            unset($session['public_code']);
        }
    }
    return ['sessions' => $sessions, 'page' => $page, 'pages' => $pages, 'total' => $total];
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
