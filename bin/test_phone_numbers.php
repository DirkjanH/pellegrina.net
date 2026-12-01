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
    global $phoneMax, $lijstFixture, $busFixture;
    if (str_starts_with($query, 'SELECT CHARACTER_MAXIMUM_LENGTH')) return $phoneMax;
    if (!empty($busFixture)) {
        if (str_contains($query, 'd.mobiel')) throw new RuntimeException('Bus list must not query mobile numbers.');
        if (str_starts_with($query, 'SELECT cursusid')) return [['cursusid' => 1, 'cursusnaam_en' => 'Test', 'plaats' => 'Test']];
        if (str_starts_with($query, 'SELECT d.naam')) return [
            ['naam' => 'Passenger', 'telefoon' => '<030>', 'mobiel' => '06123',
                'busheen' => 1, 'busterug' => 0, 'bus_bijzonderheden' => ''],
        ];
        if (str_starts_with($query, 'SELECT count(*)')) return 1;
    }
    if (!empty($lijstFixture)) {
        if (str_contains($query, 'mobiel')) throw new RuntimeException('Participant list must not query mobile numbers.');
        if (str_starts_with($query, 'SELECT d.naam')) return [
            ['naam' => 'Participant', 'achternaam' => 'Participant', 'adres' => 'City', 'telefoon' => '<030>', 'mobiel' => '06',
                'email' => 'p@example.invalid', 'instr' => '112', 'zangstem' => '30', 'vervoer' => '', 'aangenomen' => 1, 'afgewezen' => 0],
            ['naam' => 'Mobile only', 'achternaam' => 'Mobile only', 'adres' => 'City', 'telefoon' => '', 'mobiel' => '<06>',
                'email' => 'm@example.invalid', 'instr' => '112', 'zangstem' => '30', 'vervoer' => '', 'aangenomen' => 1, 'afgewezen' => 0],
        ];
        if (str_starts_with($query, 'SELECT count(*)')) return 0;
        if (str_starts_with($query, 'SELECT cursusnaam_en')) return ['cursusnaam_en' => 'Test'];
        if (str_starts_with($query, 'SELECT naam, CONCAT')) return [
            ['naam' => 'Tutor', 'adres' => 'City', 'telefoon' => '020', 'mobiel' => '07',
                'email' => 't@example.invalid', 'vak' => 'Music'],
        ];
        if (str_starts_with($query, 'SELECT * FROM instr')) return [
            ['id' => 112, 'en' => 'Violin'], ['id' => 30, 'en' => 'Alto'],
        ];
    }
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
$metatagsStub = $root . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'metatags+javascript.EN.php';
$oldIncludesStub = $root . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'includes2022.php';
file_put_contents($includesStub, '<?php');
file_put_contents($autoloadStub, '<?php');
file_put_contents($metatagsStub, '<?php');
file_put_contents($oldIncludesStub, '<?php');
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
        checkPhone(str_contains($exception->getMessage(), "telefoon='030 / 06', email=")
            && !str_contains($exception->getMessage(), 'mobiel='), 'Participant updates must leave the mobile column unchanged.');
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

    $lijstFixture = true;
    $jaar = 2027;
    $cursus_offset = 0;
    $eerstecursus = 1;
    $_GET = ['cursus' => 2, 'niet_aangenomen' => 0, 'gecanceld' => 0, 'gepostuleerd' => 0];
    $_REQUEST = $_POST = [];
    ob_start();
    require dirname(__DIR__) . '/part_list.php';
    $html = ob_get_clean();
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($dom);
    checkPhone($xpath->query("//th[normalize-space(.)='Mobile:']")->length === 0, 'Participant and tutor lists must not have a mobile column.');
    checkPhone($xpath->query("//th[normalize-space(.)='Telephone:']")->length === 2, 'Both lists must retain their telephone column.');
    checkPhone(trim(str_replace("\xC2\xA0", '', $xpath->query('(//table)[1]//tr[2]/td[3]')->item(0)->textContent)) === '<030>',
        'Participant telephone must be shown without the mobile number.');
    checkPhone(trim(str_replace("\xC2\xA0", '', $xpath->query('(//table)[1]//tr[3]/td[3]')->item(0)->textContent)) === '',
        'A mobile-only participant must have an empty telephone cell.');
    checkPhone(trim(str_replace("\xC2\xA0", '', $xpath->query('(//table)[2]//tr[2]/td[3]')->item(0)->textContent)) === '020',
        'Tutor telephone must be shown without the mobile number.');
    checkPhone(!str_contains($html, '<030>'), 'Telephone values must be HTML-escaped.');

    $lijstFixture = false;
    $busFixture = true;
    foreach (['bus.php', 'bus_bech.php'] as $page) {
        ob_start();
        require dirname(__DIR__) . '/' . $page;
        $html = ob_get_clean();
        checkPhone(str_contains($html, '<th>Telephone:</th>') && str_contains($html, '&lt;030&gt;')
            && !str_contains($html, '06123') && !str_contains($html, '<th>Mobile:</th>'),
            "{$page}: the bus list must use only the escaped telephone number.");
    }
} finally {
    unlink($includesStub);
    unlink($autoloadStub);
    unlink($metatagsStub);
    unlink($oldIncludesStub);
    rmdir($root . DIRECTORY_SEPARATOR . 'includes');
    rmdir($root . DIRECTORY_SEPARATOR . 'vendor');
    rmdir($root);
}
echo "PASS: telephone merging, validation, forms and maintenance updates.\n";
