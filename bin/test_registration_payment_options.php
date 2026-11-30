<?php

function euro($amount) { return (string) $amount; }
function euro_en($amount) { return (string) $amount; }

foreach (['NL', 'EN'] as $language) {
    foreach (['baroque', 'romantic'] as $course) {
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . $language . DIRECTORY_SEPARATOR . $course . DIRECTORY_SEPARATOR . 'aanmelding.php';
        $source = file_get_contents($path);
        if (!preg_match('~<table[^>]*>\\s*<tr>\\s*<td class="linkerkolom"><input type="radio" name="betaling".*?</table>~s', $source, $match)) {
            throw new RuntimeException("Payment options not found in {$path}.");
        }

        foreach (['default' => null, 'transfer' => 'transfer', 'mollie' => 'mollie'] as $case => $choice) {
            $_POST = $choice === null ? [] : ['betaling' => $choice];
            $cursusdata = ['inschrijfgeld' => 300];
            ob_start();
            eval('?>' . $match[0]);
            $html = ob_get_clean();

            $document = new DOMDocument();
            if (!$document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException("Could not parse {$language} {$course} payment options.");
            }
            $xpath = new DOMXPath($document);
            foreach (['mollie', 'transfer'] as $option) {
                $inputs = $xpath->query("//input[@type='radio' and @name='betaling' and @value='{$option}']");
                $labels = $xpath->query("//label[@for='betaling_{$option}']");
                if ($inputs->length !== 1 || $inputs->item(0)->getAttribute('id') !== 'betaling_' . $option
                    || $labels->length !== 1 || trim($labels->item(0)->textContent) === ''
                    || $inputs->item(0)->hasAttribute('checked') !== ($option === ($choice ?? 'mollie'))) {
                    throw new RuntimeException("Incorrect {$option} option for {$language} {$course}, {$case}.");
                }
            }
        }
        echo "PASS: {$language} {$course} payment labels and restored selection\n";
    }
}
