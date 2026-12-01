<?php

require_once dirname(__DIR__) . '/includes/telefoonnummers.php';

class Kint { public static $enabled_mode; }
class PhoneWrite extends RuntimeException {}
function d(...$values) {}
function quote($value) { return "'" . addslashes((string) $value) . "'"; }
function GetSQLValueString($value, $type) { return quote($value); }
function euro($value) { return $value; }
function euro_en($value) { return $value; }
function select_query($query, $index = 2) {
    global $phoneMax;
    if (str_starts_with($query, 'SELECT CHARACTER_MAXIMUM_LENGTH')) return $phoneMax;
    if (str_starts_with($query, 'SELECT * FROM cursus')) return [];
    throw new RuntimeException('Unexpected query: ' . $query);
}
function exec_query($query) { throw new PhoneWrite($query); }
function checkPhone($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

foreach ([
    ['', '', ''],
    ['030', '', '030'],
    ['', '06', '06'],
    ['030', '06', '030 / 06'],
    ['030 / 06', '06', '030 / 06'],
    ['030', '030', '030'],
    ['+31 (0)30/123', '06', '+31 (0)30/123 / 06'],
] as [$telephone, $mobile, $expected]) {
    checkPhone(telefoonSamenvoegen($telephone, $mobile) === $expected, 'Telephone merging failed.');
}
checkPhone(telefoonFormatteren('030-1234567 / 06-12345678') === '+31 (30) 1234567 / +31 612 345 678',
    'Formatting must preserve both fixed and mobile numbers.');
checkPhone(telefoonFormatteren('+44 20 1234 5678 / 123') === '+44 20 1234 5678 / 123',
    'Formatting must leave unsupported numbers unchanged.');
$phoneMax = 5;
checkPhone(telefoonPastInKolom('12345', 'dlnmr'), 'A value at the column limit must fit.');
checkPhone(!telefoonPastInKolom('123456', 'dlnmr'), 'A value above the column limit must be rejected.');
checkPhone(telefoonPastInKolom('é1234', 'docenten'), 'The limit must count characters, not UTF-8 bytes.');
$phoneMax = false;
try {
    telefoonPastInKolom('123', 'dlnmr');
    throw new RuntimeException('Missing column metadata was accepted.');
} catch (RuntimeException $exception) {
    checkPhone(str_contains($exception->getMessage(), 'kon niet worden bepaald'), 'Missing metadata must be reported.');
}

$cursusdata = array_fill_keys(['inschrijfgeld', 'beslisdatum', 'cursusnaam_nl', 'cursusnaam_en',
    'cursusplaats_nl', 'cursusplaats_en', 'datum', 'prijs_volledig', 'prijs_student', 'korting_vroeg', 'CursusId'], '');
$filenaam = [6 => 'test'];
$editFormAction = '';
$_SERVER['PHP_SELF'] = '/test';
$_GET = ['pw' => ''];
foreach (['NL', 'EN'] as $language) {
    $_POST = array_fill_keys(['eerste_inschrijving', 'DlnmrId', 'DlnmrId_FK', 'AdresId_FK', 'AdresId'], '');
    $_POST['telefoon'] = '030 / 06 "test"';
    ob_start();
    require dirname(__DIR__) . "/includes/NAW_{$language}.php";
    $html = ob_get_clean();
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($dom);
    $inputs = $xpath->query("//input[@name='telefoon']");
    checkPhone($inputs->length === 1 && $inputs->item(0)->getAttribute('value') === $_POST['telefoon'],
        "{$language}: the form must display one escaped telephone input.");
    checkPhone($xpath->query("//input[@name='mobiel']")->length === 0, "{$language}: the separate mobile input must be absent.");
}

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pellegrina-phone-' . bin2hex(random_bytes(6));
mkdir($root);
mkdir($root . DIRECTORY_SEPARATOR . 'includes');
mkdir($root . DIRECTORY_SEPARATOR . 'vendor');
$includesStub = $root . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'includes2027.php';
$autoloadStub = $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
file_put_contents($includesStub, '<?php');
file_put_contents($autoloadStub, '<?php');
try {
    $_SERVER['DOCUMENT_ROOT'] = $root;
    $_SERVER['REQUEST_URI'] = '/test';
    $_SESSION = ['DlnmrId' => 3, 'DocId' => 4, 'cursusId' => 1];
    $phoneMax = 255;
    $editFormAction = '';
    $eerstecursus = $laatstecursus = 1;
    $cursusnaam = [];
    $_POST = array_fill_keys(['voornaam', 'tussenvoegsels', 'achternaam', 'naam', 'geboortedatum',
        'geslacht', 'taal', 'email', 'dieet', 'eerste_inschrijving', 'AdresId', 'password'], '');
    $_POST += ['Wijzigdlnmr' => 'Wijzig dlnmr', 'telefoon' => '030 / 06'];
    try {
        require dirname(__DIR__) . '/onderhoud/LP_persoonlijk.php';
        throw new RuntimeException('Participant update was not executed.');
    } catch (PhoneWrite $exception) {
        checkPhone(str_contains($exception->getMessage(), "telefoon='030 / 06', mobiel=''"), 'Participant numbers must be saved together.');
    }

    $_POST = array_fill_keys(['code', 'naam', 'achternaam', 'adres', 'PC', 'plaats', 'land',
        'email', 'vak', 'cursus', 'bio_NL', 'bio_EN', 'foto'], '');
    $_POST += ['submitten' => 'Update', 'telefoon' => '030 / 06'];
    try {
        require dirname(__DIR__) . '/onderhoud/onderhoud_docenten.php';
        throw new RuntimeException('Tutor update was not executed.');
    } catch (PhoneWrite $exception) {
        checkPhone(str_contains($exception->getMessage(), "telefoon='030 / 06', mobiel=''"), 'Tutor numbers must be saved together.');
    }
} finally {
    unlink($includesStub);
    unlink($autoloadStub);
    rmdir($root . DIRECTORY_SEPARATOR . 'includes');
    rmdir($root . DIRECTORY_SEPARATOR . 'vendor');
    rmdir($root);
}
echo "PASS: telephone merging, validation, forms and maintenance updates.\n";
