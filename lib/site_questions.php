<?php
declare(strict_types=1);

require_once __DIR__ . '/ssiap.php';

function quiz_site_read_bank(string $file): array
{
    $themes = array_values(array_filter(quiz_ssiap_bank($file, null)));
    if (!$themes) {
        throw new DomainException('Ajoutez au moins une question complète dans un onglet thématique.');
    }
    if (array_sum(array_map('count', $themes)) > 10000) {
        throw new DomainException('La banque peut contenir jusqu’à 10 000 questions.');
    }
    return $themes;
}

function quiz_site_bank(PDO $db, string $owner, mixed $id, bool $lock = false): array
{
    $bankId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $bank = $bankId ? quiz_query($db, 'SELECT original_name,questions FROM quiz_site_banks
        WHERE id=? AND owner_subject=? AND active=1' . ($lock ? ' FOR UPDATE' : ''), [$bankId, $owner])->fetch() : false;
    if (!$bank) {
        http_response_code(404);
        throw new DomainException('Cette banque de questions du site est indisponible.');
    }
    $bank['questions'] = json_decode($bank['questions'], true, 64, JSON_THROW_ON_ERROR);
    return $bank;
}

function quiz_site_draw(array $themes, int|array|null $selection, int $count): array
{
    if ($selection !== null) {
        $selection = (array) $selection;
        if (!$selection || !array_is_list($selection) || count($selection) > count($themes)) {
            throw new DomainException('Choisissez au moins un thème dans la banque.');
        }
        $chosen = [];
        foreach ($selection as $theme) {
            if (!is_int($theme) || !isset($themes[$theme])) {
                throw new DomainException('Ce thème est introuvable dans la banque.');
            }
            $chosen[$theme] = $themes[$theme];
        }
        $themes = $chosen;
    }
    $minimum = count($themes);
    $maximum = array_sum(array_map('count', $themes));
    if ($count < $minimum) {
        throw new DomainException("Prévoyez au moins $minimum questions pour couvrir les thèmes sélectionnés.");
    }
    if (!$count || $count > $maximum) {
        throw new DomainException("Ce tirage dispose de $maximum questions au maximum.");
    }
    $selected = [];
    $remaining = [];
    foreach ($themes as $questions) {
        $picked = array_rand($questions);
        $selected[] = $questions[$picked];
        unset($questions[$picked]);
        array_push($remaining, ...$questions);
    }
    shuffle($remaining);
    array_push($selected, ...array_slice($remaining, 0, $count - $minimum));
    shuffle($selected);
    return $selected;
}
