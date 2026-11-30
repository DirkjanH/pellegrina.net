<?php

function inschrijvingFormulierToken(): string
{
    $token = $_POST['inschrijving_token'] ?? null;
    return is_string($token) && preg_match('/\A[a-f0-9]{32}\z/', $token)
        ? $token
        : bin2hex(random_bytes(16));
}

function inschrijvingHerhaaldeBestemming($token): ?string
{
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) {
        return null;
    }

    foreach ($_SESSION['inschrijving_bestemmingen'] ?? [] as $key => $entry) {
        if ($entry['tijd'] <= time() - 120) {
            unset($_SESSION['inschrijving_bestemmingen'][$key]);
        }
    }
    return $_SESSION['inschrijving_bestemmingen'][$token]['url'] ?? null;
}

function inschrijvingBewaarBestemming($token, string $url): void
{
    if (is_string($token) && preg_match('/\A[a-f0-9]{32}\z/', $token)) {
        inschrijvingHerhaaldeBestemming($token);
        $_SESSION['inschrijving_bestemmingen'][$token] = ['tijd' => time(), 'url' => $url];
    }
}
