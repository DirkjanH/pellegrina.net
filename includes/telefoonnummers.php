<?php

function telefoonSamenvoegen($telefoon, $mobiel): string
{
    $nummers = [];
    foreach ([$telefoon, $mobiel] as $waarde) {
        foreach (explode(' / ', (string) $waarde) as $nummer) {
            $nummer = trim($nummer);
            if ($nummer !== '' && !in_array($nummer, $nummers, true)) {
                $nummers[] = $nummer;
            }
        }
    }
    return implode(' / ', $nummers);
}

function telefoonFormatteren(string $telefoon): string
{
    $nummers = explode(' / ', $telefoon);
    foreach ($nummers as &$nummer) {
        $digits = preg_replace('/[ .-]/', '', $nummer);
        if (preg_match('/^06[0-9]{8}$/', $digits)) {
            $nummer = rtrim(chunk_split('+31' . substr($digits, 1), 3, ' '));
        } elseif (strlen($digits) === 10 && preg_match('/^0([1-9][0-9]{1,3})[ -]([0-9 .-]+)$/', $nummer, $delen)) {
            $nummer = '+31 (' . $delen[1] . ') ' . $delen[2];
        }
    }
    return implode(' / ', $nummers);
}

function telefoonPastInKolom(string $telefoon, string $tabel): bool
{
    if (!in_array($tabel, ['dlnmr', 'docenten'], true)) {
        throw new InvalidArgumentException('Onbekende telefoontabel.');
    }
    $lengte = select_query(
        "SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tabel}' AND COLUMN_NAME = 'telefoon'",
        0
    );
    if (!is_numeric($lengte)) {
        throw new RuntimeException("De maximale lengte van {$tabel}.telefoon kon niet worden bepaald.");
    }
    return telefoonPastBinnenLengte($telefoon, (int) $lengte);
}

function telefoonPastBinnenLengte(string $telefoon, int $lengte): bool
{
    $aantal = preg_match_all('/./us', $telefoon);
    if ($aantal === false) {
        throw new InvalidArgumentException('Het telefoonnummer bevat ongeldige tekst.');
    }
    return $aantal <= $lengte;
}
