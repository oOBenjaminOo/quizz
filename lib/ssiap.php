<?php
declare(strict_types=1);

const QUIZ_SSIAP_WEIGHTS = [
    1 => [4, 5, 1, 1, 3, 3, 4, 4, 5],
    2 => [5, 3, 4, 8, 5, 3, 3, 7, 2],
    3 => [2, 2, 11, 11, 3, 3, 3, 4, 1],
];

function quiz_ssiap_check_archive(ZipArchive $archive): void
{
    if ($archive->numFiles > 512) {
        throw new DomainException('Le classeur contient trop de ressources.');
    }
    $total = 0;
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $entry = $archive->statIndex($index);
        if ($entry === false || $entry['size'] < 0 || $entry['size'] > 32 * 1024 * 1024 - $total) {
            throw new DomainException('Le classeur dépasse la limite de 32 Mo après décompression.');
        }
        $total += $entry['size'];
    }
}

function quiz_ssiap_xml(ZipArchive $archive, string $path): SimpleXMLElement
{
    $entry = $archive->statName($path);
    if (!$entry || $entry['size'] > 4194304) {
        throw new DomainException('Une feuille ou une ressource du classeur est absente ou trop volumineuse.');
    }
    $contents = $archive->getFromName($path, 4194305);
    $xml = $contents === false || strlen($contents) !== $entry['size'] ? false : @simplexml_load_string($contents, SimpleXMLElement::class, LIBXML_NONET);
    if ($xml === false) {
        throw new DomainException('Le classeur contient une feuille ou une ressource illisible.');
    }
    return $xml;
}

function quiz_ssiap_cell_text(SimpleXMLElement $cell): string
{
    return implode('', array_map('strval', $cell->xpath('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]') ?: []));
}

function quiz_ssiap_sheet(SimpleXMLElement $sheet, array $strings, string $theme, bool $includeMedia = false): array
{
    $questions = [];
    $current = null;
    $finish = static function () use (&$current, &$questions, $theme): void {
        if ($current === null || ($current['text'] === '' && !$current['choices'] && !$current['answers'])) {
            return;
        }
        ksort($current['choices']);
        $numbers = array_keys($current['choices']);
        $correct = [];
        foreach ($current['answers'] as $answer) {
            $index = array_search($answer, $numbers, true);
            if ($index === false) {
                throw new DomainException('Une bonne réponse est introuvable dans le thème « ' . $theme . ' ».');
            }
            $correct[] = $index;
        }
        try {
            $questions[] = quiz_questions([[
                'text' => $current['text'],
                'options' => array_values($current['choices']),
                'correct' => $correct,
                'multiple' => count($correct) > 1,
            ]])[0] + ['theme' => $theme] + ($current['media'] ?? []);
        } catch (DomainException) {
            throw new DomainException('Question incomplète ou correction invalide dans le thème « ' . $theme . ' ».');
        }
    };

    $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $sheetData = $sheet->children($namespace)->sheetData;
    foreach ($sheetData->children($namespace)->row as $row) {
        $values = ['A' => '', 'B' => '', 'C' => ''];
        $columns = $includeMedia ? '[ABC]' : '[AB]';
        foreach ($row->children($namespace)->c as $cell) {
            if (!preg_match('/^(' . $columns . ')[0-9]+$/D', (string) $cell->attributes()['r'], $match)) {
                continue;
            }
            $value = $cell->children($namespace);
            $values[$match[1]] = trim(match ((string) $cell->attributes()['t']) {
                's' => $strings[(int) $value->v] ?? '',
                'inlineStr' => quiz_ssiap_cell_text($value->is),
                default => (string) $value->v,
            });
        }
        $label = mb_strtolower($values['A']);
        $value = $values['B'];
        $textRow = false;
        if ($label === 'question') {
            $finish();
            $current = ['text' => '', 'choices' => [], 'answers' => []];
        } elseif ($current !== null) {
            if (preg_match('/^réponse\s+(\d+)\s*:?$/uD', $label, $match) && $value !== '') {
                $current['choices'][(int) $match[1]] = $value;
            } elseif ($label === 'libellé' || str_starts_with($label, 'texte de la question')
                || ($label === '' && $value !== '' && $current['text'] === '' && !$current['choices'] && !$current['answers'])) {
                $current['text'] = $value;
                $textRow = true;
            } elseif (str_starts_with($label, 'la') && str_contains($label, 'bonne') && str_contains($label, 'réponse')) {
                $current['answers'] = preg_match('~^\d+(?:[\s,;/.]+\d+)*$~D', $value)
                    ? array_values(array_unique(array_map('intval', preg_split('~[\s,;/.]+~', $value))))
                    : [];
            }
        }
        if ($current !== null && $values['C'] !== '') {
            $line = (int) $row->attributes()['r'];
            if (!$textRow || isset($current['media'])) {
                throw new DomainException("Onglet « $theme », ligne $line : placez le média en colonne C, sur la ligne du libellé.");
            }
            $current['media'] = ['media_name' => $values['C'], 'media_row' => $line];
        }
    }
    $finish();
    return $questions;
}

function quiz_ssiap_bank(string $file, ?int $level): array
{
    if (!class_exists(ZipArchive::class) || !function_exists('simplexml_load_string')) {
        throw new DomainException('Activez les extensions PHP zip et SimpleXML pour lire les banques SSIAP.');
    }
    $archive = new ZipArchive();
    if ($archive->open($file, ZipArchive::RDONLY) !== true) {
        throw new DomainException('La banque SSIAP doit être un classeur .xlsx lisible.');
    }
    try {
        quiz_ssiap_check_archive($archive);
        if ($level !== null && $archive->locateName('docProps/custom.xml') !== false) {
            $metadata = quiz_ssiap_xml($archive, 'docProps/custom.xml');
            foreach ($metadata->xpath('/*/*[local-name()="property"][@name="NUM_EXAMEN"]/*') ?: [] as $exam) {
                if ((int) $exam !== $level) {
                    throw new DomainException('Le niveau du classeur ne correspond pas au niveau choisi dans l’administration.');
                }
            }
        }
        $book = quiz_ssiap_xml($archive, 'xl/workbook.xml');
        $sheetNamespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $sheets = $book->children($sheetNamespace)->sheets->sheet;
        $sheetCount = is_countable($sheets) ? count($sheets) : 0;
        if ($level === null && ($sheetCount < 1 || $sheetCount > 50)) {
            throw new DomainException('Utilisez de 1 à 50 onglets thématiques.');
        }
        if ($level !== null && $sheetCount !== 9) {
            throw new DomainException('La banque SSIAP doit contenir neuf feuilles thématiques, dans l’ordre du barème.');
        }
        $relations = [];
        foreach (quiz_ssiap_xml($archive, 'xl/_rels/workbook.xml.rels')->children() as $relation) {
            $relations[(string) $relation['Id']] = (string) $relation['Target'];
        }
        $strings = [];
        if ($archive->locateName('xl/sharedStrings.xml') !== false) {
            foreach (quiz_ssiap_xml($archive, 'xl/sharedStrings.xml')->children($sheetNamespace)->si as $text) {
                $strings[] = quiz_ssiap_cell_text($text);
            }
        }
        $themes = [];
        $usedSheets = [];
        foreach ($sheets as $sheet) {
            $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $target = $relations[$id] ?? '';
            if (!preg_match('~^(?:/xl/)?(worksheets/[^/]+\.xml)$~D', $target, $match)) {
                throw new DomainException('Une feuille thématique est introuvable.');
            }
            $path = 'xl/' . $match[1];
            if (isset($usedSheets[$path])) {
                throw new DomainException('Plusieurs onglets font référence à la même ressource.');
            }
            $usedSheets[$path] = true;
            $themes[] = quiz_ssiap_sheet(quiz_ssiap_xml($archive, $path), $strings, (string) $sheet->attributes()['name'], $level === null);
        }
        return $themes;
    } finally {
        $archive->close();
    }
}

function quiz_ssiap_allocate(array $capacities, int $level, int $count): array
{
    $weights = QUIZ_SSIAP_WEIGHTS[$level];
    $totalWeight = array_sum($weights);
    $quotas = array_map(static fn (int $capacity): int => (int) ($capacity > 0), $capacities);
    $minimum = array_sum($quotas);
    if ($count < 1 || $count > array_sum($capacities)) {
        throw new DomainException('Nombre de questions disponible dans cette banque : ' . array_sum($capacities) . '.');
    }
    if ($count < $minimum) {
        throw new DomainException("Prévoyez au moins $minimum questions pour couvrir tous les thèmes de cette banque SSIAP.");
    }
    for ($remaining = $count - $minimum; $remaining > 0; --$remaining) {
        $bestScore = PHP_INT_MIN;
        $bestTheme = 0;
        foreach ($weights as $index => $weight) {
            $score = $count * $weight - $quotas[$index] * $totalWeight;
            if ($quotas[$index] < $capacities[$index] && $score > $bestScore) {
                $bestScore = $score;
                $bestTheme = $index;
            }
        }
        ++$quotas[$bestTheme];
    }
    return $quotas;
}

function quiz_ssiap_decode(string $contents, string $format): string
{
    if ($format === 'xlsxs') {
        $path = dirname(quiz_config_path()) . '/ssiap.key';
        $hex = is_readable($path) ? @file_get_contents($path, false, null, 0, 128) : false;
        if ($hex === false || !preg_match('/^[0-9a-f]{32}$/iD', trim($hex))) {
            throw new DomainException('La lecture des banques .xlsxs doit être configurée sur le serveur.');
        }
        if (!function_exists('openssl_decrypt')) {
            throw new DomainException('Activez l’extension PHP OpenSSL pour lire les banques .xlsxs.');
        }
        $parameter = hex2bin(trim($hex));
        $decoded = $contents !== '' && strlen($contents) % 16 === 0
            ? openssl_decrypt($contents, 'aes-128-cbc', $parameter, OPENSSL_RAW_DATA, $parameter)
            : false;
        if ($decoded === false || !str_starts_with($decoded, "PK\x03\x04")) {
            throw new DomainException('Impossible de lire cette banque .xlsxs.');
        }
        return $decoded;
    }
    if ($format !== 'xlsx' || !str_starts_with($contents, "PK\x03\x04")) {
        throw new DomainException('Le fichier doit être une banque SSIAP .xlsxs ou un classeur .xlsx lisible.');
    }
    return $contents;
}

function quiz_ssiap_session_bank(PDO $db, int $id, bool $lock = false): array
{
    $bank = quiz_query($db, "SELECT level,format,contents FROM quiz_exam_files
        WHERE id=? AND active=1 AND format IN ('xlsxs','xlsx')" . ($lock ? ' FOR UPDATE' : ''), [$id])->fetch();
    if (!$bank || !isset(QUIZ_SSIAP_WEIGHTS[(int) $bank['level']])) {
        throw new DomainException('Cette banque SSIAP est indisponible.');
    }
    return $bank;
}

function quiz_ssiap_read(string $contents, int $level, string $format): array
{
    $contents = quiz_ssiap_decode($contents, $format);
    $file = tmpfile();
    if ($file === false) {
        throw new RuntimeException('Impossible de préparer le classeur SSIAP.');
    }
    try {
        if (fwrite($file, $contents) !== strlen($contents) || !fflush($file)) {
            throw new RuntimeException('Impossible de lire le classeur SSIAP.');
        }
        return quiz_ssiap_bank(stream_get_meta_data($file)['uri'], $level);
    } finally {
        fclose($file);
    }
}

function quiz_ssiap_draw(string $contents, int $level, int $count, string $format = 'xlsx'): array
{
    $themes = quiz_ssiap_read($contents, $level, $format);
    $quotas = quiz_ssiap_allocate(array_map('count', $themes), $level, $count);
    $selected = [];
    foreach ($themes as $index => $questions) {
        shuffle($questions);
        array_push($selected, ...array_slice($questions, 0, $quotas[$index]));
    }
    return $selected;
}
