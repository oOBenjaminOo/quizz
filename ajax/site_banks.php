<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/site_bank_import.php';

quiz_require_install();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$owner = quiz_host();
if ($owner === null || !quiz_can('quizz.animate')) {
    http_response_code(403);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$id = filter_var(($method === 'GET' ? $_GET : $_POST)['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($method === 'GET') {
    session_write_close();
    $template = match ($_GET['download'] ?? '') {
        'template' => 'trame-questions-du-site.xlsx',
        'template-media' => 'trame-questions-du-site-avec-medias.zip',
        default => null,
    };
    if ($template !== null) {
        $name = $template;
        $contents = file_get_contents(__DIR__ . '/../ops/' . $name);
        if ($contents === false) {
            http_response_code(404);
            exit;
        }
    } else {
        $bank = $id ? quiz_query(quiz_db(), 'SELECT original_name,contents FROM quiz_site_banks
            WHERE id=? AND owner_subject=?', [$id, $owner])->fetch() : false;
        if (!$bank) {
            http_response_code(404);
            exit;
        }
        $name = $bank['original_name'];
        $contents = $bank['contents'];
    }
    $isZip = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'zip';
    header('Content-Type: ' . ($isZip ? 'application/zip' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
    $filename = $isZip ? 'questions-du-site.zip' : 'questions-du-site.xlsx';
    header("Content-Disposition: attachment; filename=\"$filename\"; filename*=UTF-8''" . rawurlencode($name));
    echo $contents;
    exit;
}

$token = $_POST['csrf_token'] ?? null;
portal_check_csrf(is_string($token) ? $token : null);

$action = $_POST['action'] ?? '';
$preview = $action === 'preview';
if ($preview) {
    header('Content-Type: application/json; charset=utf-8');
}

try {
    $db = quiz_db();
    if ($action === 'upload' || $preview) {
        $file = $_FILES['exam'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $file['size'] < 1
            || $file['size'] > QUIZ_SITE_UPLOAD_LIMIT || !is_uploaded_file($file['tmp_name'])) {
            throw new DomainException('Choisissez un fichier .xlsx ou .zip de 2 Mo maximum.');
        }
        $name = basename(str_replace('\\', '/', $file['name']));
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!preg_match('/^[^\x00-\x1F\x7F]{1,255}$/uD', $name) || !in_array($extension, ['xlsx', 'zip'], true)) {
            throw new DomainException('Choisissez un fichier .xlsx ou .zip non chiffré.');
        }
        $contents = file_get_contents($file['tmp_name']);
        if ($contents === false || !str_starts_with($contents, "PK\x03\x04")) {
            throw new DomainException('Le fichier doit être un classeur .xlsx ou un ZIP lisible.');
        }
        $import = quiz_site_import_data($file['tmp_name'], $extension);
        if ($preview) {
            echo json_encode([
                'questions' => array_sum(array_map('count', $import['themes'])),
                'linked' => $import['linked'],
            ], JSON_THROW_ON_ERROR);
            exit;
        }
        quiz_site_save_import($db, $owner, $name, $contents, $import);
        $message = 'Banque ajoutée.';
    } elseif ($action === 'toggle' && $id) {
        if (!quiz_can('quizz.exams.toggle')) {
            http_response_code(403);
            exit;
        }
        $active = $_POST['active'] ?? null;
        if (!in_array($active, ['0', '1'], true)) {
            throw new DomainException('Choisissez un état valide.');
        }
        quiz_query($db, 'UPDATE quiz_site_banks SET active=? WHERE id=? AND owner_subject=?', [$active, $id, $owner]);
        $message = $active === '1' ? 'Banque activée.' : 'Banque désactivée.';
    } elseif ($action === 'delete' && $id) {
        $deleted = quiz_query($db, 'DELETE FROM quiz_site_banks WHERE id=? AND owner_subject=?', [$id, $owner])->rowCount();
        $message = $deleted ? 'Banque supprimée.' : 'Cette banque est indisponible.';
    } else {
        throw new DomainException('Action inconnue.');
    }
    $_SESSION['quiz_site_bank_notice'] = [$message, false];
} catch (DomainException $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    if ($preview) {
        http_response_code(422);
        echo json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR);
        exit;
    }
    $_SESSION['quiz_site_bank_notice'] = [$error->getMessage(), true];
} catch (Throwable $error) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Quizz questions du site: ' . $error->getMessage());
    if ($preview) {
        http_response_code(500);
        echo json_encode(['error' => 'Impossible de vérifier la banque.']);
        exit;
    }
    $_SESSION['quiz_site_bank_notice'] = ['Impossible de modifier les banques.', true];
}
header('Location: ../?mode=admin&section=exams#site-banks', true, 303);
