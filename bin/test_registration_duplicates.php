<?php

if (PHP_SAPI === 'cli-server') {
    session_start();
    require_once dirname(__DIR__) . '/includes/inschrijving_herhaling.php';

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        echo inschrijvingFormulierToken();
        return;
    }

    class Kint { public static $enabled_mode; }
    class_alias(RuntimeException::class, 'Mollie\Api\Exceptions\ApiException');
    class TestPayment {
        public $status = 'open';
        public $id = 'test-payment';
        public function update() { return $this; }
        public function getCheckoutUrl() { return 'https://checkout.example.invalid/test'; }
    }
    class TestPayments {
        public function create($details) {
            file_put_contents(getenv('LP_TEST_LOG'), "mollie\n", FILE_APPEND);
            if (isset($_POST['fail_mollie'])) throw new \Mollie\Api\Exceptions\ApiException('Test failure');
            return new TestPayment();
        }
    }
    function d(...$values) {}
    function quote($value, $type = 'text') { return "'" . addslashes((string)$value) . "'"; }
    function safestrtotime($format, $date) { return (new DateTimeImmutable($date))->format($format); }
    function validate($value, $type, $length) { return filter_var($value, FILTER_VALIDATE_EMAIL) !== false; }
    function lastID() { return 42; }
    function select_query($query, $index = 2) {
        if (str_starts_with($query, 'SELECT * FROM instr')) {
            return [['id' => 112, 'nl' => 'traverso', 'en' => 'flute']];
        }
        if (str_starts_with($query, 'SELECT InschId')) return false;
        if (str_starts_with($query, 'SELECT CHARACTER_MAXIMUM_LENGTH')) return 255;
        throw new RuntimeException('Unexpected query: ' . $query);
    }
    function exec_query($query) {
        file_put_contents(getenv('LP_TEST_LOG'), $query . "\n", FILE_APPEND);
        if (isset($_POST['fail_insert']) && str_starts_with($query, 'INSERT INTO inschrijving ')) {
            echo 'Database error';
            return false;
        }
        if (isset($_POST['fail_update']) && str_starts_with($query, 'UPDATE inschrijving SET betaalstatus = ')) {
            echo 'Database error';
            return false;
        }
        return true;
    }
    $_SERVER['DOCUMENT_ROOT'] = getenv('LP_TEST_ROOT');
    $minimumleeftijd = 18;
    $maximumleeftijd = 100;
    $ID = $password = null;
    $instrumentenlijst = '';
    $mollie = (object) ['payments' => new TestPayments()];
    $language = $_GET['lang'] === 'EN' ? 'EN' : 'NL';
    require dirname(__DIR__) . "/includes/aanmelding.{$language}.php";
    return;
}

require_once dirname(__DIR__) . '/includes/inschrijving_herhaling.php';

function checkDuplicates($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
function requestDuplicates($port, $language, $cookie = '', $post = null) {
    $headers = $cookie === '' ? '' : "Cookie: {$cookie}\r\n";
    if ($post !== null) $headers .= "Content-Type: application/x-www-form-urlencoded\r\n";
    $context = stream_context_create(['http' => [
        'method' => $post === null ? 'GET' : 'POST',
        'header' => $headers,
        'content' => $post === null ? '' : http_build_query($post),
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 5,
    ]]);
    $response = fopen("http://127.0.0.1:{$port}/?lang={$language}", 'r', false, $context);
    if ($response === false) throw new RuntimeException('Fixture server request failed.');
    $body = stream_get_contents($response);
    $headers = stream_get_meta_data($response)['wrapper_data'];
    fclose($response);
    $result = ['body' => $body, 'status' => $headers[0], 'location' => null, 'cookie' => null];
    foreach ($headers as $header) {
        if (stripos($header, 'Location: ') === 0) $result['location'] = substr($header, 10);
        if (stripos($header, 'Set-Cookie: ') === 0) $result['cookie'] = explode(';', substr($header, 12))[0];
    }
    return $result;
}

$_SESSION = [];
$token = str_repeat('a', 32);
inschrijvingBewaarBestemming($token, 'https://example.invalid/first');
$_SESSION['inschrijving_bestemmingen'][$token]['tijd'] = time() - 119;
checkDuplicates(inschrijvingHerhaaldeBestemming($token) === 'https://example.invalid/first', 'A destination must remain available for 119 seconds.');
$_SESSION['inschrijving_bestemmingen'][$token]['tijd'] = time() - 120;
checkDuplicates(inschrijvingHerhaaldeBestemming($token) === null, 'A destination must expire at 120 seconds.');
checkDuplicates(inschrijvingHerhaaldeBestemming(['invalid']) === null, 'Invalid tokens cannot be treated as successful.');
$_POST = ['inschrijving_token' => $token];
checkDuplicates(inschrijvingFormulierToken() === $token, 'The token must survive validation errors.');
$_POST = ['inschrijving_token' => 'invalid'];
checkDuplicates((bool) preg_match('/\A[a-f0-9]{32}\z/', inschrijvingFormulierToken()), 'Invalid posted tokens must not be rendered.');

$root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pellegrina-duplicates-' . bin2hex(random_bytes(6));
mkdir($root);
mkdir($root . DIRECTORY_SEPARATOR . 'includes');
mkdir($root . DIRECTORY_SEPARATOR . 'sessions');
$stub = $root . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'mailfuncties.inc.php';
$log = $root . DIRECTORY_SEPARATOR . 'writes.log';
$output = $root . DIRECTORY_SEPARATOR . 'server.log';
file_put_contents($stub, '<?php');
file_put_contents($log, '');
putenv('LP_TEST_ROOT=' . $root);
putenv('LP_TEST_LOG=' . $log);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) throw new RuntimeException("Cannot reserve a test port: {$error}");
$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
fclose($socket);
$process = proc_open(
    [PHP_BINARY, '-d', 'session.save_path=' . $root . DIRECTORY_SEPARATOR . 'sessions', '-S', "127.0.0.1:{$port}", __FILE__],
    [0 => ['pipe', 'r'], 1 => ['file', $output, 'a'], 2 => ['file', $output, 'a']],
    $pipes
);
if (!is_resource($process)) throw new RuntimeException('Cannot start the fixture server.');
fclose($pipes[0]);
try {
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $connection = @fsockopen('127.0.0.1', $port, $errno, $error, 0.1);
        if ($connection !== false) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    checkDuplicates($ready, 'Fixture server did not start: ' . file_get_contents($output));
    foreach (['NL', 'EN'] as $language) {
        $form = requestDuplicates($port, $language);
        $cookie = $form['cookie'];
        checkDuplicates($cookie !== null && preg_match('/\A[a-f0-9]{32}\z/', $form['body']) === 1, "{$language}: missing session or token.");
        $base = array_fill_keys(['tussenvoegsels', 'telefoon', 'mobiel', 'dieet', 'publiciteit', 'naam_aanbrenger', 'publiciteit_tx', 'stukken_i', 'stukken_z', 'acc_wens'], '');
        $base += [
            'submit' => $language === 'NL' ? 'verzenden' : 'submit',
            'voornaam' => 'Test', 'achternaam' => 'Example', 'adres' => 'Test 1',
            'postcode' => '1234 AB', 'plaats' => 'Test', 'geboortedatum' => '2000-02-29',
            'geslacht' => 'V', 'email' => 'test@example.invalid', 'CursusId_FK' => '1',
            'zanger' => 'on', 'voorwaarden' => 'akkoord', 'AdresId' => 2, 'DlnmrId' => 3,
            'taal' => $language, 'instr' => ['112'], 'zangstem' => ['30'],
            'inschrijving_token' => $form['body'], 'betaling' => 'transfer',
        ];
        $invalid = $base;
        $invalid['voornaam'] = '';
        $response = requestDuplicates($port, $language, $cookie, $invalid);
        checkDuplicates($response['location'] === null && str_contains($response['body'], 'aanmeldingsprobleem'), "{$language}: validation must not redirect.");
        $before = file_get_contents($log);
        $first = requestDuplicates($port, $language, $cookie, $base);
        checkDuplicates(str_contains($first['status'], '303') && preg_match("~^https://pellegrina\\.net/{$language}/dank\\.php\\?res=[0-9a-f]{8}$~", $first['location'] ?? '') === 1, "{$language}: transfer must redirect to the thank-you page: " . $first['body']);
        $after = file_get_contents($log);
        checkDuplicates(substr_count(substr($after, strlen($before)), 'INSERT INTO inschrijving ') === 1, "{$language}: transfer must insert exactly once.");
        $repeat = requestDuplicates($port, $language, $cookie, $base);
        checkDuplicates(str_contains($repeat['status'], '303') && $repeat['location'] === $first['location'] && file_get_contents($log) === $after, "{$language}: duplicate transfer must reuse the destination without writes.");

        $otherForm = requestDuplicates($port, $language, $cookie);
        checkDuplicates($otherForm['body'] !== $form['body'], "{$language}: separate forms need independent tokens.");
        $mollie = $base;
        $mollie['inschrijving_token'] = $otherForm['body'];
        $mollie['betaling'] = 'mollie';
        $first = requestDuplicates($port, $language, $cookie, $mollie);
        $afterMollie = file_get_contents($log);
        checkDuplicates(str_contains($first['status'], '303') && $first['location'] === 'https://checkout.example.invalid/test' && substr_count(substr($afterMollie, strlen($after)), "mollie\n") === 1, "{$language}: Mollie must be called once and return checkout.");
        $repeat = requestDuplicates($port, $language, $cookie, $mollie);
        checkDuplicates($repeat['location'] === $first['location'] && file_get_contents($log) === $afterMollie, "{$language}: duplicate Mollie submission must reuse checkout without writes.");
        $repeat = requestDuplicates($port, $language, $cookie, $base);
        checkDuplicates($repeat['location'] !== $first['location'] && file_get_contents($log) === $afterMollie, "{$language}: independent tokens must retain their own destinations.");

        $failed = $base;
        $failed['inschrijving_token'] = requestDuplicates($port, $language, $cookie)['body'];
        $failed['fail_insert'] = '1';
        $response = requestDuplicates($port, $language, $cookie, $failed);
        $afterFailure = file_get_contents($log);
        checkDuplicates($response['location'] === null && str_contains($response['body'], 'Database error'), "{$language}: failed insert must not be treated as successful.");
        $response = requestDuplicates($port, $language, $cookie, $failed);
        checkDuplicates($response['location'] === null && strlen(file_get_contents($log)) > strlen($afterFailure), "{$language}: failed insert must not cache a destination.");
        foreach (['fail_update', 'fail_mollie'] as $failure) {
            $failed = $mollie;
            $failed['inschrijving_token'] = requestDuplicates($port, $language, $cookie)['body'];
            $failed[$failure] = '1';
            $response = requestDuplicates($port, $language, $cookie, $failed);
            checkDuplicates($response['location'] === null && str_contains($response['body'], 'aanmelding@pellegrina.net'), "{$language}: {$failure} must explain that help is needed.");
            $afterFailure = file_get_contents($log);
            $response = requestDuplicates($port, $language, $cookie, $failed);
            checkDuplicates($response['location'] === null && strlen(file_get_contents($log)) > strlen($afterFailure), "{$language}: {$failure} must not cache a destination.");
        }
        echo "PASS: {$language} validation, bank transfer, Mollie, repeated submissions, independent forms, and failures.\n";
    }
} finally {
    proc_terminate($process);
    proc_close($process);
    foreach (glob($root . DIRECTORY_SEPARATOR . 'sessions' . DIRECTORY_SEPARATOR . 'sess_*') as $sessionFile) unlink($sessionFile);
    unlink($stub);
    unlink($log);
    unlink($output);
    rmdir($root . DIRECTORY_SEPARATOR . 'sessions');
    rmdir($root . DIRECTORY_SEPARATOR . 'includes');
    rmdir($root);
}
