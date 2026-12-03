<?php

require_once dirname(__DIR__) . '/includes/stemsoorten.php';
session_start();

class Kint { public static $enabled_mode; }
class VoiceRegistrationStored extends RuntimeException {}
class TransferRegistrationStored extends RuntimeException {}
function d(...$values) {}
function quote($value, $type = 'text') { return "'" . addslashes((string)$value) . "'"; }
function safestrtotime($format, $date) { return (new DateTimeImmutable($date))->format($format); }
function validate($value, $type, $length) { return filter_var($value, FILTER_VALIDATE_EMAIL) !== false; }
function lastID() { return 42; }
function select_query($query, $index = 2) {
    global $phoneLimit, $existingParticipant;
    if (str_starts_with($query, 'SELECT * FROM instr')) {
        return [
            ['id' => 112, 'nl' => 'traverso', 'en' => 'flute'],
            ['id' => 20, 'nl' => 'mezzosopraan', 'en' => 'mezzosoprano'],
            ['id' => 30, 'nl' => 'alt', 'en' => 'alto'],
        ];
    }
    if (str_starts_with($query, 'SELECT InschId')) return false;
    if (str_starts_with($query, 'SELECT CHARACTER_MAXIMUM_LENGTH')) return $phoneLimit;
    if (str_starts_with($query, 'SELECT DlnmrId FROM dlnmr')) return $existingParticipant;
    if (str_contains($query, 'WHERE d.password')) return $existingParticipant;
    throw new RuntimeException('Unexpected fixture query: ' . $query);
}
function exec_query($query) {
    global $voiceWrites, $testTransfer, $failParticipantInsert;
    $voiceWrites[] = $query;
    if ($failParticipantInsert && str_contains($query, 'INSERT INTO dlnmr ')) return false;
    if (str_contains($query, 'INSERT INTO inschrijving ') && !$testTransfer) throw new VoiceRegistrationStored($query);
    if ($testTransfer && str_contains($query, "UPDATE inschrijving SET betaalstatus = 'transfer'")) {
        throw new TransferRegistrationStored($query);
    }
    return true;
}
function checkVoices($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function registerVoices($language, $selection, $withInstrument = true, $gender = 'V', $transfer = false, $eastern = false, $phonePost = []) {
    global $voiceRoot, $voiceWrites, $testTransfer, $phoneLimit, $existingParticipant, $failParticipantInsert;
    $voiceWrites = [];
    $testTransfer = $transfer;
    $failParticipantInsert = !empty($phonePost['fail_dlnmr']);
    $_GET = [];
    $_SERVER['DOCUMENT_ROOT'] = $voiceRoot;
    $_SERVER['PHP_SELF'] = "/{$language}/romantic/aanmelding.php";
    $_POST = array_fill_keys(['tussenvoegsels', 'telefoon', 'mobiel', 'dieet', 'publiciteit', 'naam_aanbrenger', 'publiciteit_tx', 'stukken_i', 'stukken_z', 'acc_wens'], '');
    $_POST += [
        'submit' => $language === 'NL' ? 'verzenden' : 'submit',
        'voornaam' => 'Test', 'achternaam' => 'Example', 'adres' => 'Test 1',
        'postcode' => '1234 AB', 'plaats' => 'Test', 'geboortedatum' => '2000-02-29',
        'geslacht' => $gender, 'email' => 'test@example.invalid', 'CursusId_FK' => '1',
        'zanger' => 'on', 'voorwaarden' => 'akkoord', 'AdresId' => 2,
        'DlnmrId' => 3, 'taal' => $language, 'instr' => ['112'], 'zangstem' => $selection,
    ];
    $phoneLimit = $phonePost['limit'] ?? 255;
    $existingParticipant = $phonePost['existing'] ?? false;
    if (isset($phonePost['telefoon'])) $_POST['telefoon'] = $phonePost['telefoon'];
    if (isset($phonePost['mobiel'])) $_POST['mobiel'] = $phonePost['mobiel'];
    else unset($_POST['mobiel']);
    if (array_key_exists('existing', $phonePost)) unset($_POST['DlnmrId']);
    if ($transfer) $_POST['betaling'] = 'transfer';
    if ($eastern) $_POST['oost'] = '1';
    if (!$withInstrument) unset($_POST['instr']);
    $maximumleeftijd = 100;
    $minimumleeftijd = 18;
    $ID = $password = $mollie = null;
    $instrumentenlijst = '';
    $stored = false;
    ob_start();
    try {
        require dirname(__DIR__) . "/includes/aanmelding.{$language}.php";
    } catch (VoiceRegistrationStored | TransferRegistrationStored $exception) {
        $stored = true;
    } finally {
        $html = ob_get_clean();
    }
    return ['stored' => $stored, 'selection' => $_POST['zangstem'], 'codes' => $stemsoorten, 'writes' => $voiceWrites, 'html' => $html];
}

function loadOldPhone($language, $telephone, $mobile) {
    global $voiceRoot, $existingParticipant;
    $existingParticipant = [
        'telefoon' => $telephone, 'mobiel' => $mobile, 'instr' => '112',
        'zangstem' => '', 'geboortedatum' => '2000-02-29',
    ];
    $_GET = ['Zoek' => '1', 'pw' => 'test'];
    $_POST = [];
    $_SERVER['DOCUMENT_ROOT'] = $voiceRoot;
    $_SERVER['PHP_SELF'] = "/{$language}/romantic/aanmelding.php";
    $mollie = null;
    ob_start();
    try {
        require dirname(__DIR__) . "/includes/aanmelding.{$language}.php";
    } finally {
        ob_end_clean();
    }
    return $_POST['telefoon'];
}

set_error_handler(static function ($severity, $message, $file, $line) {
    if ($severity === E_WARNING && basename($file) === 'GeneratePassword.php'
        && in_array($message, ['A non-numeric value encountered', 'Undefined variable $pwd'], true)) return true;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

checkVoices(normaliseer_stemsoorten(['30', '20', '30']) === ['30', '20'], 'Multiple choices must be deduplicated without losing their order.');
checkVoices(normaliseer_stemsoorten('60,40') === ['60', '40'], 'Stored comma-separated choices must be supported.');
checkVoices(normaliseer_stemsoorten(20) === ['20'], 'Legacy single integer choices must be supported.');
checkVoices(normaliseer_stemsoorten('0') === [], 'Legacy empty voice choices must remain empty.');

$voiceRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pellegrina-voices-' . bin2hex(random_bytes(6));
mkdir($voiceRoot . DIRECTORY_SEPARATOR . 'includes', 0700, true);
$stub = $voiceRoot . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'mailfuncties.inc.php';
file_put_contents($stub, '<?php');
try {
    foreach (['NL', 'EN'] as $language) {
        checkVoices(loadOldPhone($language, '', '06123') === '', "{$language}: an old mobile-only number must not be loaded as telephone.");
        checkVoices(loadOldPhone($language, '030123', '06123') === '030123', "{$language}: only the old telephone number must be loaded.");
        checkVoices(loadOldPhone($language, '030123 / 06123', '06123') === '030123 / 06123', "{$language}: the telephone field must remain unchanged.");
        foreach ([
            [['30', '20'], '30, 20'],
            [['60', '40'], '60, 40'],
            [['61', '40'], '61, 40'],
            [['21', '31', '40', '60'], '21, 31, 40, 60'],
            ['20', '20'],
            ['20, 30', '20, 30'],
        ] as [$input, $expected]) {
            $result = registerVoices($language, $input);
            checkVoices($result['stored'] && $result['selection'] === $expected, "{$language}: voice choices must be stored as a comma-separated list.");
            $sql = end($result['writes']);
            checkVoices(str_contains($sql, "'112, {$expected}'") && str_contains($sql, "'{$expected}'"), "{$language}: both instr and zangstem must retain every selected voice.");
        }
        foreach ([[], ['999'], [['20']]] as $invalid) {
            $result = registerVoices($language, $invalid);
            checkVoices(!$result['stored'] && $result['writes'] === [] && str_contains($result['html'], 'aanmeldingsprobleem'), "{$language}: missing or invalid voice choices must show an error without writing data.");
        }
        $result = registerVoices($language, ['60', '40'], false);
        $sql = end($result['writes']);
        checkVoices($result['stored'] && substr_count($sql, "'60, 40'") === 2, "{$language}: singers without an instrument must retain both voices in instr and zangstem.");
        $result = registerVoices($language, ['30'], true, 'X');
        checkVoices($result['stored'] && count(array_filter($result['writes'], static fn($sql) => str_contains($sql, "geslacht='X'"))) === 1, "{$language}: gender X must be accepted and stored.");
        foreach ([false, true] as $eastern) {
            $result = registerVoices($language, ['30'], true, 'V', false, $eastern);
            $expected = $eastern ? 'oost=1' : 'oost=0';
            checkVoices($result['stored'] && count(array_filter($result['writes'], static fn($sql) => str_contains($sql, $expected))) === 1, "{$language}: Eastern European discount choice must be stored.");
        }
        $result = registerVoices($language, ['30'], true, 'V', true);
        $sql = end($result['writes']);
        checkVoices($result['stored'] && preg_match("/^UPDATE inschrijving SET betaalstatus = 'transfer', random_id = '[0-9a-f]{8}' WHERE InschId = 42;$/", $sql) === 1,
            "{$language}: bank transfer must store its status and booking reference without calling Mollie.");
        $result = registerVoices($language, ['30'], true, 'V', false, false, ['telefoon' => '030123', 'mobiel' => '06123']);
        checkVoices($result['stored'] && count(array_filter($result['writes'], static fn($sql) => str_contains($sql, "telefoon='030123', email=") && !str_contains($sql, 'mobiel='))) === 1,
            "{$language}: updates must save only telephone and leave the old mobile value unchanged.");
        $result = registerVoices($language, ['30'], true, 'V', false, false, ['telefoon' => '06123', 'existing' => false]);
        checkVoices($result['stored'] && count(array_filter($result['writes'], static fn($sql) => str_contains($sql, 'INSERT INTO dlnmr ') && str_contains($sql, 'telefoon, email') && str_contains($sql, "'06123', 'test@example.invalid'") && !str_contains($sql, 'mobiel'))) === 1,
            "{$language}: a new participant must insert using only the telephone column.");
        $result = registerVoices($language, ['30'], true, 'V', false, false, ['telefoon' => '06123', 'existing' => false, 'fail_dlnmr' => true]);
        checkVoices(!$result['stored']
            && count(array_filter($result['writes'], static fn($sql) => str_contains($sql, 'INSERT INTO dlnmr '))) === 1
            && count(array_filter($result['writes'], static fn($sql) => str_contains($sql, 'INSERT INTO inschrijving '))) === 0
            && str_contains($result['html'], 'aanmelding@pellegrina.net'),
            "{$language}: a failed participant insert must not attempt a registration with a missing foreign key.");
        $result = registerVoices($language, ['30'], true, 'V', false, false, [
            'telefoon' => '06123', 'existing' => ['DlnmrId' => 3, 'telefoon' => '030123', 'mobiel' => '06123'],
        ]);
        checkVoices($result['stored'] && count(array_filter($result['writes'], static fn($sql) => str_contains($sql, "telefoon='06123', email=") && !str_contains($sql, 'mobiel='))) === 1,
            "{$language}: matching an existing participant must use only the submitted telephone.");
        $result = registerVoices($language, ['30'], true, 'V', false, false, ['telefoon' => '123456', 'limit' => 5]);
        checkVoices(!$result['stored'] && $result['writes'] === [] && str_contains($result['html'], 'aanmeldingsprobleem'),
            "{$language}: an oversized telephone value must not be written.");
        $result = registerVoices($language, ['30'], true, 'V', false, false, ['telefoon' => '123', 'limit' => false]);
        checkVoices(!$result['stored'] && $result['writes'] === [] && str_contains($result['html'], 'aanmeldingsprobleem'),
            "{$language}: unavailable column metadata must be reported without writing.");
        $result = registerVoices($language, ['30'], true, 'V', false, false, ['telefoon' => "\xFF"]);
        checkVoices(!$result['stored'] && $result['writes'] === [] && str_contains($result['html'], 'aanmeldingsprobleem'),
            "{$language}: invalid telephone text must be reported without writing.");
        echo "PASS: {$language} multiple voices, mixed solo/choir choices, legacy choices, and validation; no database or mail used.\n";
    }
} finally {
    unlink($stub);
    rmdir($voiceRoot . DIRECTORY_SEPARATOR . 'includes');
    rmdir($voiceRoot);
}
