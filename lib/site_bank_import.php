<?php
declare(strict_types=1);

require_once __DIR__ . '/site_questions.php';

const QUIZ_SITE_UPLOAD_LIMIT = 2097152;

function quiz_site_media_filename(string $name): bool
{
    return preg_match('~^[^/\\\\\x00-\x1F\x7F]{1,250}\.(?:jpe?g|png|webp|gif|mp4)$~iuD', $name) === 1;
}

function quiz_site_import_data(string $file, string $extension): array
{
    if ($extension === 'xlsx') {
        return quiz_site_resolve_media(quiz_site_read_bank($file), null, []);
    }

    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::RDONLY) !== true) {
        throw new DomainException('Impossible de lire le ZIP de la banque.');
    }
    $workbookPath = null;
    try {
        $mediaEntries = [];
        $workbook = null;
        $total = 0;
        if ($zip->numFiles > 128) {
            throw new DomainException('Le ZIP peut contenir un classeur et jusqu’à 127 médias.');
        }
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);
            if (!$entry || $entry['size'] < 1 || ($entry['encryption_method'] ?? 0) !== 0) {
                throw new DomainException('Le ZIP contient un fichier vide, chiffré ou illisible.');
            }
            $name = $entry['name'];
            $total += $entry['size'];
            if ($total > 12 * 1024 * 1024) {
                throw new DomainException('Le contenu décompressé du ZIP dépasse 12 Mio.');
            }
            if (preg_match('~^[^/\\\\\x00-\x1F\x7F]{1,250}\.xlsx$~iuD', $name)) {
                if ($workbook !== null || $entry['size'] > QUIZ_SITE_UPLOAD_LIMIT) {
                    throw new DomainException('Placez un seul classeur .xlsx de 2 Mo maximum à la racine du ZIP.');
                }
                $workbook = $zip->getFromIndex($index, QUIZ_SITE_UPLOAD_LIMIT + 1);
            } elseif (quiz_site_media_filename($name)) {
                if (isset($mediaEntries[$name]) || $entry['size'] > QUIZ_MEDIA_LIMIT) {
                    throw new DomainException("Fichier en double ou de plus de 1,9 Mo : « $name ».");
                }
                $mediaEntries[$name] = $index;
            } else {
                throw new DomainException('Placez le classeur et les médias côte à côte, directement à la racine du ZIP.');
            }
        }
        if (!is_string($workbook) || !str_starts_with($workbook, "PK\x03\x04")) {
            throw new DomainException('Ajoutez un classeur .xlsx lisible à la racine du ZIP.');
        }
        $workbookPath = tempnam(sys_get_temp_dir(), 'quizz-site-');
        if ($workbookPath === false || file_put_contents($workbookPath, $workbook) !== strlen($workbook)) {
            throw new RuntimeException('Impossible de préparer le classeur du ZIP.');
        }
        return quiz_site_resolve_media(quiz_site_read_bank($workbookPath), $zip, $mediaEntries);
    } finally {
        if (is_string($workbookPath)) {
            unlink($workbookPath);
        }
        $zip->close();
    }
}

function quiz_site_resolve_media(array $themes, ?ZipArchive $zip, array $entries): array
{
    $assets = [];
    $linked = [];
    foreach ($themes as $questions) {
        foreach ($questions as $question) {
            $name = $question['media_name'] ?? null;
            if ($name === null) {
                continue;
            }
            $place = '« ' . $question['theme'] . ' », ligne ' . $question['media_row'];
            if (!$zip) {
                throw new DomainException("Onglet $place : importez le classeur avec ses médias dans un ZIP.");
            }
            if (!quiz_site_media_filename($name) || !isset($entries[$name])) {
                throw new DomainException("Onglet $place : média « $name » introuvable à la racine du ZIP.");
            }
            if (!isset($assets[$name])) {
                $bytes = $zip->getFromIndex($entries[$name], QUIZ_MEDIA_LIMIT + 1);
                if (!is_string($bytes) || $bytes === '' || strlen($bytes) > QUIZ_MEDIA_LIMIT) {
                    throw new DomainException("Onglet $place : média « $name » illisible ou trop volumineux.");
                }
                try {
                    $extension = quiz_media_extension($bytes);
                    $namedExtension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (($namedExtension === 'jpeg' ? 'jpg' : $namedExtension) !== $extension) {
                        throw new DomainException('Le format du fichier ne correspond pas à son extension.');
                    }
                } catch (DomainException $error) {
                    throw new DomainException("Onglet $place, média « $name » : " . $error->getMessage());
                }
                $assets[$name] = ['bytes' => $bytes, 'extension' => $extension];
            }
            $linked[] = [
                'theme' => $question['theme'], 'row' => $question['media_row'], 'name' => $name, 'text' => $question['text'],
            ];
        }
    }
    return ['themes' => $themes, 'assets' => $assets, 'linked' => $linked];
}

function quiz_site_save_import(PDO $db, string $owner, string $name, string $contents, array $import): void
{
    $ids = [];
    $db->beginTransaction();
    try {
        quiz_lock_active_owner($db, $owner);
        foreach ($import['assets'] as $nameInZip => $asset) {
            $ids[$nameInZip] = quiz_media_write($asset['bytes'], $asset['extension'], $owner);
        }
        $themes = $import['themes'];
        foreach ($themes as &$questions) {
            foreach ($questions as &$question) {
                if (isset($question['media_name'])) {
                    $question['media_id'] = $ids[$question['media_name']];
                    unset($question['media_name'], $question['media_row']);
                }
            }
            unset($question);
        }
        unset($questions);
        quiz_query($db, 'INSERT INTO quiz_site_banks (owner_subject,original_name,contents,questions) VALUES (?,?,?,?)',
            [$owner, $name, $contents, json_encode($themes, JSON_THROW_ON_ERROR)]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($ids as $id) {
            quiz_media_discard($id);
        }
        throw $error;
    }
}
