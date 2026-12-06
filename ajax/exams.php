<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$canManage = quiz_can('quizz.exams.manage');
$isToggle = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle';
if ($isToggle ? !quiz_can('quizz.exams.toggle') : !$canManage) {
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
$db = quiz_db();

if ($method === 'GET') {
    session_write_close();
    $file = $id ? quiz_query($db, 'SELECT original_name,format,contents FROM quiz_exam_files WHERE id=?', [$id])->fetch() : null;
    if (!$file) {
        http_response_code(404);
        exit;
    }
    $format = $file['format'];
    $filename = rawurlencode($file['original_name']);
    header('Content-Type: application/octet-stream');
    header("Content-Disposition: attachment; filename=\"examen-ssiap.$format\"; filename*=UTF-8''$filename");
    echo $file['contents'];
    exit;
}

$token = $_POST['csrf_token'] ?? null;
portal_check_csrf(is_string($token) ? $token : null);

try {
    $action = $_POST['action'] ?? '';
    if ($action === 'upload') {
        $level = filter_var($_POST['level'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 3],
        ]);
        if ($level === false) {
            throw new DomainException('Sélectionnez un niveau SSIAP de 1 à 3.');
        }
        $file = $_FILES['exam'] ?? [];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $file['size'] < 1 || $file['size'] > 2097152) {
            throw new DomainException('Choisissez un fichier de 2 Mo maximum.');
        }
        $name = basename(str_replace('\\', '/', $file['name']));
        $format = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!preg_match('/^[^\x00-\x1F\x7F]{1,255}$/uD', $name) || !in_array($format, ['xlsx', 'xlsxs'], true)) {
            throw new DomainException('Utilisez un nom valide et un fichier .xlsx ou .xlsxs.');
        }
        $contents = file_get_contents($file['tmp_name']);
        if ($contents === false) {
            throw new DomainException('Impossible de lire le fichier.');
        }
        require_once __DIR__ . '/../lib/ssiap.php';
        $themes = quiz_ssiap_read($contents, $level, $format);
        if (!array_filter($themes)) {
            throw new DomainException('La banque doit contenir au moins une question complète.');
        }
        quiz_query($db, 'INSERT INTO quiz_exam_files (level,original_name,format,contents) VALUES (?,?,?,?)',
            [$level, $name, $format, $contents]);
        $message = 'Fichier ajouté.';
    } elseif ($action === 'toggle' && $id) {
        $active = $_POST['active'] ?? null;
        if (!in_array($active, ['0', '1'], true)) {
            throw new DomainException('Choisissez un état valide.');
        }
        quiz_query($db, 'UPDATE quiz_exam_files SET active=? WHERE id=?', [$active, $id]);
        $message = $active === '1' ? 'Banque activée.' : 'Banque désactivée.';
    } elseif ($action === 'delete' && $id) {
        $deleted = quiz_query($db, 'DELETE FROM quiz_exam_files WHERE id=?', [$id])->rowCount();
        $message = $deleted ? 'Fichier supprimé.' : 'Ce fichier a déjà été supprimé.';
    } else {
        throw new DomainException('Action inconnue.');
    }
    $_SESSION['quiz_exam_notice'] = [$message, false];
} catch (DomainException $error) {
    $_SESSION['quiz_exam_notice'] = [$error->getMessage(), true];
} catch (Throwable $error) {
    error_log('Quizz examens SSIAP: ' . $error->getMessage());
    $_SESSION['quiz_exam_notice'] = ['Impossible de modifier les fichiers.', true];
}

header('Location: ../?mode=admin&section=exams', true, 303);
