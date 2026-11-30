<?php

require_once dirname(__DIR__) . '/includes/functies.php';

function checkEasternPrices($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

foreach (['EN', 'NL'] as $language) {
    foreach (['baroque', 'romantic'] as $course) {
        $form = file_get_contents(dirname(__DIR__) . "/{$language}/{$course}/aanmelding.php");
        $student = strpos($form, $language === 'EN' ? 'I am a full-time student or up to 35 years' : 'Ik ben student en/of jonger dan 36 jaar');
        $includePath = "/includes/oost_korting_{$language}.php";
        $choice = strpos($form, $includePath);
        $other = strpos($form, 'name="info_korting"', $student);
        checkEasternPrices($student !== false && $choice > $student && $choice < $other
            && substr_count($form, $includePath) === 1
            && !str_contains($form, 'name="oost"'), "{$language} {$course}: the Eastern European option must occur once, immediately after the student option.");
    }
}

$cursusdata = [
    'prijs_ce' => 1300, 'prijs_ce_student' => 900, 'korting_vroeg' => 100,
    'prijs_cr' => 24000, 'prijs_cr_student' => 16000, 'korting_vroeg_cr' => 2000,
];
foreach (['EN', 'NL'] as $language) {
  $include = dirname(__DIR__) . "/includes/oost_korting_{$language}.php";
  foreach ([false, true] as $checked) {
    $_POST = $checked ? ['oost' => '1'] : [];
    ob_start();
    require $include;
    $html = ob_get_clean();
    $document = new DOMDocument();
    checkEasternPrices($document->loadHTML('<?xml encoding="UTF-8"><table>' . $html . '</table>', LIBXML_NOERROR | LIBXML_NOWARNING), 'Cannot parse the discount option.');
    $xpath = new DOMXPath($document);
    $inputs = $xpath->query("//input[@type='checkbox' and @name='oost' and @id='oost' and @value='1']");
    $labels = $xpath->query("//label[@for='oost']");
    checkEasternPrices($inputs->length === 1 && $inputs->item(0)->hasAttribute('checked') === $checked, 'The discount checkbox must preserve its submitted state.');
    $label = $language === 'EN'
        ? 'I am an Eastern European citizen and would like to apply for the reduced price.'
        : 'Ik ben burger van een Oost-Europees land en wil graag het gereduceerde tarief aanvragen.';
    checkEasternPrices($labels->length === 1 && trim($labels->item(0)->textContent) === $label, 'The checkbox must have the requested label.');
    $details = $xpath->query("//span[@class='nadruk']");
    checkEasternPrices($details->length === 1, 'Prices must use the existing small red text style.');
    $text = preg_replace('/\s+/u', ' ', $details->item(0)->textContent);
    $currency = $language === 'EN' ? 'EUR' : '€';
    foreach (["{$currency} 1.300", "{$currency} 900", 'CZK 24.000', 'CZK 16.000', "{$currency} 1.200", "{$currency} 800", 'CZK 22.000', 'CZK 14.000'] as $price) {
        checkEasternPrices(str_contains($text, $price), "Missing price {$price}.");
    }
    checkEasternPrices($xpath->query("//a[@href='/algemeen/CE_prijzen.php' or @href='/algemeen/CZ_prijzen.php']")->length === 2, 'Both pricing details links must remain available.');
  }
}
echo "PASS: English and Dutch forms, restored checkbox, and CE/CZ standard, student and early-registration prices.\n";
