<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

quiz_require_install();

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Resource-Policy: same-origin');
$method = $_SERVER['REQUEST_METHOD'];
$isRead = $method === 'GET' || $method === 'HEAD';
if (!$isRead) {
    header('Content-Type: application/json; charset=UTF-8');
}

try {
    $owner = quiz_host();
    if ($owner === null) {
        http_response_code(401);
        throw new DomainException('Reconnectez-vous à Quizz.');
    }
    $animate = quiz_can('quizz.animate');
    if ($isRead) {
        $id = $_GET['id'] ?? null;
        if (!quiz_media_id($id) || !quiz_media_can_read(quiz_db(), $id, $owner, $animate)) {
            http_response_code(404);
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        quiz_media_send($id, $method === 'HEAD');
        return;
    }
    if ($method !== 'POST' || ($_SERVER['HTTP_X_QUIZ_REQUEST'] ?? '') !== '1') {
        http_response_code(405);
        throw new DomainException('Requête invalide.');
    }
    if (!$animate) {
        http_response_code(403);
        throw new DomainException('Votre compte ne permet pas de modifier les questionnaires.');
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    echo json_encode(['id' => quiz_media_store($_FILES['media'] ?? [], $owner)], JSON_THROW_ON_ERROR);
} catch (DomainException $error) {
    if (http_response_code() < 400) {
        http_response_code(422);
    }
    if (!$isRead) {
        echo json_encode(['error' => $error->getMessage()]);
    }
} catch (Throwable $error) {
    error_log('Quizz question media: ' . $error->getMessage());
    http_response_code(500);
    if (!$isRead) {
        echo json_encode(['error' => 'Impossible de traiter le média. Réessayez dans un instant.']);
    }
}
