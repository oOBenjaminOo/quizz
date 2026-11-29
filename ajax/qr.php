<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';
quiz_require_install();
header('Cache-Control: no-store');
$canEdit = quiz_can('quizz.config.qr');
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    if (!$canEdit && !quiz_can('quizz.animate')) {
        http_response_code(403);
        exit;
    }

    $logo = quiz_query(quiz_db(), 'SELECT mime,image FROM quiz_qr_logos WHERE id=?', [(int) ($_GET['id'] ?? 0)])->fetch();
    if (!$logo) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $logo['mime']);
    header('X-Content-Type-Options: nosniff');
    echo $logo['image'];
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
try {
    if (!$canEdit) {
        http_response_code(403);
        throw new DomainException('Votre compte ne peut pas modifier le QR code.');
    }
    if ($method !== 'POST' || ($_SERVER['HTTP_X_QUIZ_REQUEST'] ?? '') !== '1') {
        http_response_code(405);
        throw new DomainException('Requête invalide.');
    }

    session_write_close();
    $db = quiz_db();
    $action = $_POST['action'] ?? '';
    $logoId = filter_var($_POST['logo_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($action === 'upload') {
        $file = $_FILES['logo'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $file['size'] > 1048576) {
            throw new DomainException('Choisissez une image de 1 Mo maximum.');
        }
        $info = @getimagesize($file['tmp_name']);
        $mime = $info['mime'] ?? '';
        if (!$info || !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)
            || $info[0] > 1500 || $info[1] > 1500) {
            throw new DomainException('Utilisez un PNG, JPEG ou WebP de 1 500 pixels maximum par côté.');
        }
        $name = quiz_text($_POST['name'] ?? null, 150);
        $image = file_get_contents($file['tmp_name']);
        $canonical = @imagecreatefromstring($image);
        if (!$canonical) {
            throw new DomainException('Impossible de lire cette image.');
        }
        imagealphablending($canonical, false);
        imagesavealpha($canonical, true);
        ob_start();
        imagepng($canonical);
        $image = ob_get_clean();
        if ($image === '' || strlen($image) > 4194304) {
            throw new DomainException('Cette image est trop volumineuse après conversion.');
        }
        quiz_query($db, 'INSERT INTO quiz_qr_logos (name,mime,image) VALUES (?, ?, ?)', [$name, 'image/png', $image]);
    } elseif ($action === 'configure' && ($_POST['logo_id'] ?? '') === 'default') {
        // The absence of a saved choice enables the built-in icon.
        quiz_query($db, 'DELETE FROM quiz_qr_config WHERE id=1');
    } elseif ($action === 'configure') {
        $selection = $_POST['logo_id'] ?? '';
        $size = $selection === '' ? 22 : filter_var($_POST['logo_size'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 10, 'max_range' => 30]]);
        if ($size === false || ($selection !== '' && !$logoId)) {
            throw new DomainException('Choisissez un logo et une taille de 10 à 30 %.');
        }
        if ($logoId && !quiz_query($db, 'SELECT 1 FROM quiz_qr_logos WHERE id=?', [$logoId])->fetchColumn()) {
            throw new DomainException('Ce logo est introuvable.');
        }
        quiz_query($db, 'INSERT INTO quiz_qr_config (id,logo_id,logo_size) VALUES (1,?,?)
            ON DUPLICATE KEY UPDATE logo_id=VALUES(logo_id), logo_size=VALUES(logo_size)', [$logoId ?: null, $size]);
    } elseif ($action === 'delete' && $logoId) {
        quiz_query($db, 'DELETE FROM quiz_qr_logos WHERE id=?', [$logoId]);
    } else {
        throw new DomainException('Action de logo invalide.');
    }
    echo '{}';
} catch (DomainException $error) {
    if (http_response_code() < 400) {
        http_response_code(422);
    }
    echo json_encode(['error' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('Quizz QR: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Impossible de modifier le logo.']);
}
