<?php
declare(strict_types=1);

const QUIZ_MEDIA_LIMIT = 1900000;
const QUIZ_MEDIA_SECONDS = 10;
const QUIZ_MEDIA_TYPES = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'gif' => 'image/gif',
    'mp4' => 'video/mp4',
];

function quiz_media_path(): string
{
    static $path;
    return $path ??= rtrim(quiz_config()['question_media_path'] ?? dirname(quiz_config_path()) . '/question-media', '/');
}

function quiz_media_id(mixed $id): bool
{
    return is_string($id) && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif|mp4)$/D', $id) === 1;
}

function quiz_media_references(array $questions): array
{
    return array_fill_keys(array_filter(array_column($questions, 'media_id'), 'quiz_media_id'), true);
}

function quiz_media_check_save(array $questions, array $original, string $owner): void
{
    $previous = quiz_media_references($original);
    foreach (quiz_media_references($questions) as $id => $unused) {
        if (isset($previous[$id])) {
            continue;
        }
        $record = quiz_media_path() . '/' . $id;
        if (!is_file($record . '/asset') || @file_get_contents($record . '/owner') !== $owner) {
            throw new DomainException('Le média de la question est introuvable. Sélectionnez de nouveau le fichier.');
        }
    }
}

/** Yield the type and payload bounds of each complete ISO BMFF box. */
function quiz_media_boxes(string $contents, int $start, int $end): Generator
{
    while ($start + 8 <= $end) {
        $size = unpack('N', $contents, $start)[1];
        $header = 8;
        if ($size === 1) {
            if ($start + 16 > $end || unpack('N', $contents, $start + 8)[1] !== 0) {
                return;
            }
            $size = unpack('N', $contents, $start + 12)[1];
            $header = 16;
        } elseif ($size === 0) {
            $size = $end - $start;
        }
        if ($size < $header || $size > $end - $start) {
            return;
        }
        yield substr($contents, $start + 4, 4) => [$start + $header, $start + $size];
        $start += $size;
    }
}

function quiz_media_mp4_duration(string $contents): ?float
{
    $duration = null;
    $video = false;
    $mediaData = false;
    foreach (quiz_media_boxes($contents, 0, strlen($contents)) as $type => [$start, $end]) {
        if ($type === 'mdat' && $end > $start) {
            $mediaData = true;
        }
        if ($type !== 'moov') {
            continue;
        }
        foreach (quiz_media_boxes($contents, $start, $end) as $child => [$from, $to]) {
            if ($child === 'mvhd' && $to - $from >= 20) {
                $version = ord($contents[$from]);
                if ($version === 0) {
                    $info = unpack('Nscale/Nduration', $contents, $from + 12);
                } elseif ($version === 1 && $to - $from >= 32) {
                    $info = unpack('Nscale/Nhigh/Nduration', $contents, $from + 20);
                    if ($info['high'] !== 0) {
                        return null;
                    }
                } else {
                    return null;
                }
                $duration = $info['scale'] ? $info['duration'] / $info['scale'] : null;
            } elseif ($child === 'trak') {
                foreach (quiz_media_boxes($contents, $from, $to) as $part => [$partStart, $partEnd]) {
                    if ($part !== 'mdia') {
                        continue;
                    }
                    foreach (quiz_media_boxes($contents, $partStart, $partEnd) as $tag => [$tagStart, $tagEnd]) {
                        if ($tag === 'hdlr' && $tagEnd - $tagStart >= 12 && substr($contents, $tagStart + 8, 4) === 'vide') {
                            $video = true;
                        }
                    }
                }
            }
        }
    }
    return $video && $mediaData ? $duration : null;
}

function quiz_media_extension(string $contents): string
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);
    if ($mime === 'video/mp4') {
        $duration = quiz_media_mp4_duration($contents);
        if ($duration === null || $duration <= 0 || $duration > QUIZ_MEDIA_SECONDS) {
            throw new DomainException('Choisissez une vidéo MP4 de 10 secondes maximum.');
        }
        return 'mp4';
    }

    $extension = array_search($mime, QUIZ_MEDIA_TYPES, true);
    $image = @getimagesizefromstring($contents);
    if ($extension === false || !$image || $image['mime'] !== $mime
        || $image[0] < 1 || $image[1] < 1 || max($image[0], $image[1]) > 4096) {
        throw new DomainException('Choisissez une image JPEG, PNG, WebP ou GIF de 4 096 pixels maximum par côté, ou une vidéo MP4.');
    }
    return $extension;
}

function quiz_media_store(array $file, string $owner): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $file['size'] < 1
        || $file['size'] > QUIZ_MEDIA_LIMIT || !is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('Choisissez un fichier de 1,9 Mo maximum.');
    }
    $contents = file_get_contents($file['tmp_name']);
    if ($contents === false) {
        throw new RuntimeException('Lecture du fichier téléversé impossible.');
    }
    return quiz_media_write($contents, quiz_media_extension($contents), $owner);
}

function quiz_media_write(string $contents, string $extension, string $owner): string
{
    $directory = quiz_media_path();
    if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        throw new RuntimeException('Le répertoire privé des médias est indisponible.');
    }
    $id = bin2hex(random_bytes(16)) . '.' . $extension;
    $record = $directory . '/' . $id;
    if (!mkdir($record, 0700)) {
        throw new RuntimeException('Création du dossier du média impossible.');
    }
    try {
        if (file_put_contents($record . '/owner', $owner) !== strlen($owner)
            || file_put_contents($record . '/asset', $contents) !== strlen($contents)) {
            throw new RuntimeException('Écriture du média impossible.');
        }
    } catch (Throwable $error) {
        quiz_media_discard($id);
        throw $error;
    }
    return $id;
}

function quiz_media_discard(string $id): void
{
    $record = quiz_media_path() . '/' . $id;
    foreach (['owner', 'asset'] as $name) {
        if (is_file($record . '/' . $name)) {
            unlink($record . '/' . $name);
        }
    }
    rmdir($record);
}

function quiz_media_can_read(PDO $db, string $id, string $owner, bool $animate): bool
{
    $code = $_GET['code'] ?? null;
    $questionnaire = $_GET['questionnaire'] ?? null;
    if ($questionnaire !== null && $animate && is_string($questionnaire)
        && preg_match('/^[1-9][0-9]{0,9}$/D', $questionnaire)) {
        $manageAll = quiz_can('quizz.questionnaires.manage_all');
        $questions = quiz_query($db, "SELECT questions FROM questionnaires
            WHERE id=? AND deleted_at IS NULL AND (owner_subject=? OR visibility='public' OR ?=1)",
            [$questionnaire, $owner, (int) $manageAll])->fetchColumn();
    } elseif (is_string($code) && preg_match('/^[A-F0-9]{12}$/D', $code)) {
        $history = quiz_can('quizz.history.view_all');
        $questions = quiz_query($db, "SELECT questions FROM sessions WHERE public_code=?
            AND ((owner_subject=? AND ?=1) OR (status='finished' AND ?=1))",
            [$code, $owner, (int) $animate, (int) $history])->fetchColumn();
    } else {
        return false;
    }
    return $questions !== false && isset(quiz_media_references(json_decode($questions, true, 64, JSON_THROW_ON_ERROR))[$id]);
}

function quiz_media_send(string $id, bool $head): void
{
    $file = quiz_media_path() . '/' . $id . '/asset';
    if (!is_file($file)) {
        http_response_code(404);
        return;
    }
    $size = filesize($file);
    $start = 0;
    $end = $size - 1;
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '' && preg_match('/^bytes=(\d{0,12})-(\d{0,12})$/D', $range, $matches)
        && ($matches[1] !== '' || $matches[2] !== '')) {
        if ($matches[1] === '') {
            $start = max(0, $size - (int) $matches[2]);
        } else {
            $start = (int) $matches[1];
            if ($matches[2] !== '') {
                $end = min($end, (int) $matches[2]);
            }
        }
        if ($start > $end) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            return;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Type: ' . QUIZ_MEDIA_TYPES[pathinfo($id, PATHINFO_EXTENSION)]);
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($end - $start + 1));
    if (!$head) {
        echo file_get_contents($file, false, null, $start, $end - $start + 1);
    }
}
