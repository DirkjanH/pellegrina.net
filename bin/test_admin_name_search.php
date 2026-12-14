<?php

class Kint { public static $enabled_mode; }
function d(...$values) {}

class SearchFixtureDatabase {
    public function prepare($query) { return new SearchFixtureStatement($query); }
}
class SearchFixtureStatement {
    private $query;
    public function __construct($query) { $this->query = $query; }
    public function execute($parameters) {
        global $queries, $queryParameters;
        $queries[] = $this->query;
        $queryParameters[] = $parameters;
    }
    public function fetchAll($mode) {
        global $fixture;
        if (str_starts_with($this->query, 'SELECT DISTINCT DlnmrId')) return $fixture['rows'] ?: [];
        if (str_contains($this->query, 'SELECT CursusId_FK')) return $fixture['courseRows'];
        throw new RuntimeException('Unexpected fixture query: ' . $this->query);
    }
}

function select_query($query, $index = 2) {
    global $fixture, $queries;
    $queries[] = $query;
    if (str_starts_with($query, 'SELECT DISTINCT DlnmrId')) return $fixture['rows'];
    if (str_contains($query, 'SELECT CursusId_FK')) return [['CursusId_FK' => 101]];
    if (str_starts_with($query, 'SELECT * FROM inschrijving')) return [2930 => $fixture['registration']];
    if (str_starts_with($query, 'SELECT CursusId, cursusnaam_nl')) return [$fixture['course']['CursusId'] => $fixture['course']];
    if (str_starts_with($query, 'SELECT naam FROM dlnmr')) return ['naam' => 'Testdeelnemer'];
    throw new RuntimeException('Unexpected fixture query: ' . $query);
}

if (($argv[1] ?? '') === '--request') {
    set_error_handler(static function ($severity, $message, $file, $line) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    });
    $fixture = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $_POST = $fixture['post'];
    $_SESSION = $fixture['session'];
    $_REQUEST = $_POST;
    $_SERVER['PHP_SELF'] = $fixture['page'];
    $eerstecursus = 101;
    $laatstecursus = 102;
    $cursus_offset = 100;
    $aantal_cursussen = 2;
    $cursus = [101 => ['cursusnaam_nl' => 'Testcursus']];
    $queries = [];
    $queryParameters = [];
    $db = new SearchFixtureDatabase();
    ob_start();
    if ($fixture['course'] === null) {
        require dirname(__DIR__) . '/onderhoud/LP_zoeknaam.php';
    } else {
        $page = dirname(__DIR__) . '/onderhoud/LP_inschrijving.php';
        preg_match_all('/\$ins\[\'([^\']+)\'\]/', file_get_contents($page), $fields);
        $fixture['registration'] = array_fill_keys($fields[1], '');
        $fixture['registration'] = array_replace($fixture['registration'], [
            'InschId' => '2930', 'DlnmrId_FK' => '501',
            'CursusId_FK' => (string) $fixture['course']['CursusId'],
        ]);
        $editFormAction = $editFormhref = $_SERVER['PHP_SELF'];
        require dirname(__DIR__) . '/includes/datetime.php';
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pellegrina-admin-' . bin2hex(random_bytes(6));
        mkdir($root . DIRECTORY_SEPARATOR . 'includes', 0700, true);
        $bootstrap = $root . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'includes2027.php';
        file_put_contents($bootstrap, '<?php');
        $_SERVER['DOCUMENT_ROOT'] = $root;
        try {
            require $page;
        } finally {
            unlink($bootstrap);
            rmdir($root . DIRECTORY_SEPARATOR . 'includes');
            rmdir($root);
        }
    }
    $html = ob_get_clean();
    echo json_encode(['html' => $html, 'session' => $_SESSION, 'queries' => $queries, 'parameters' => $queryParameters, 'cursus' => $cursus], JSON_THROW_ON_ERROR);
    exit;
}

function checkSearch($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

function searchRequest($session, $post, $page, $rows, $course = null, $courseRows = [['CursusId_FK' => 101]]) {
    $process = proc_open([PHP_BINARY, __FILE__, '--request'], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start name-search fixture.');
    fwrite($pipes[0], json_encode(compact('session', 'post', 'page', 'rows', 'course', 'courseRows'), JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    checkSearch($status === 0 && $errors === '', "Name-search fixture failed:\n" . $errors . $output);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

$rows = [['DlnmrId' => 501, 'naam' => 'Voorbeeld & Test']];
$post = ['zoek' => 'zoek', 'zoeknaam' => 'Voorbeeld & Test', 'oude_dlnrs' => '1', 'cursus' => 'alles', 'DlnmrId' => '501'];
$result = searchRequest([], $post, '/onderhoud/LP_persoonlijk.php', $rows);
checkSearch($result['session']['LP_zoeknaam']['oude_dlnrs'] === '1', 'Historical-participant search must be saved.');
checkSearch($result['session']['Inschr'] === $rows, 'Historical search results must replace the saved list.');
checkSearch($result['cursus'] === [101 => ['cursusnaam_nl' => 'Testcursus']], 'Historical name searches must not overwrite the enclosing page course lookup.');

foreach (['LP_inschrijving.php', 'LP_financieel.php', 'LP_rekening.php'] as $page) {
    $result = searchRequest($result['session'], [], '/onderhoud/' . $page, $rows);
    checkSearch(str_contains($result['html'], 'value="Voorbeeld &amp; Test"'), $page . ': search text must remain visible and escaped.');
    checkSearch((bool) preg_match('/id="oude_dlnrs"[^>]*checked/s', $result['html']), $page . ': historical-participant checkbox must remain selected.');
    checkSearch(str_contains($result['html'], 'ToonId(501)'), $page . ': matching participant must remain in the list.');
    checkSearch($result['session']['DlnmrId'] === '501', $page . ': selected participant must be retained.');
    checkSearch(str_contains($result['queries'][0], 'FROM dlnmr WHERE naam LIKE ?') && $result['parameters'][0] === ['%Voorbeeld & Test%'], $page . ': search must use a bound historical-participant name.');
}
echo "PASS: historical search, results and selected participant survive three page changes.\n";

$result = searchRequest($result['session'], ['bewerk' => 'bewerk', 'zoeknaam' => 'Anders', 'cursus' => '1'], '/onderhoud/LP_persoonlijk.php', $rows);
checkSearch($result['session']['LP_zoeknaam'] === ['zoeknaam' => 'Voorbeeld & Test', 'oude_dlnrs' => '1', 'cursus' => 'alles'], 'An unrelated form submission must not overwrite search settings.');
echo "PASS: unrelated form submissions preserve the search.\n";

$currentRows = [['DlnmrId' => 502, 'naam' => 'Huidige testdeelnemer', 'voorl_bev' => null]];
$result = searchRequest($result['session'], ['zoek' => 'zoek', 'zoeknaam' => 'Huidige', 'cursus' => '2'], '/onderhoud/LP_inschrijving.php', $currentRows);
$result = searchRequest($result['session'], [], '/onderhoud/LP_rekening.php', $currentRows);
checkSearch($result['session']['LP_zoeknaam']['oude_dlnrs'] === '', 'An unchecked historical-participant checkbox must clear the saved option.');
checkSearch(!(bool) preg_match('/id="oude_dlnrs"[^>]*checked/s', $result['html']), 'The historical-participant checkbox must remain unchecked after navigation.');
checkSearch(str_contains($result['html'], 'value="Huidige"'), 'A changed search term must replace the previous term.');
checkSearch(str_contains($result['queries'][0], 'CursusId_FK=?') && $result['parameters'][0][1] === 102, 'The chosen course must also survive navigation.');
echo "PASS: changed search, unchecked option and course filter survive navigation.\n";

$result = searchRequest($result['session'], ['zoek' => 'zoek', 'zoeknaam' => 'Geen resultaat', 'oude_dlnrs' => '1', 'cursus' => 'alles'], '/onderhoud/LP_persoonlijk.php', false);
$result = searchRequest($result['session'], [], '/onderhoud/LP_inschrijving.php', false);
checkSearch($result['session']['Inschr'] === [], 'No matches must clear the previous result list.');
checkSearch(!str_contains($result['html'], 'ToonId(' . 502 . ')'), 'No matches must not redisplay stale results.');
checkSearch(str_contains($result['html'], '(totaal:0)'), 'No matches must show a zero count.');
echo "PASS: an empty historical search remains empty after navigation.\n";

$result = searchRequest([], $post, '/onderhoud/LP_persoonlijk.php', $rows, null, []);
checkSearch(str_contains($result['html'], 'ToonId(501)'), 'A participant without registrations must remain visible in historical search results.');
checkSearch(!str_contains($result['html'], 'Geen namen gevonden'), 'A participant without registrations must not trigger a no-names message.');
echo "PASS: historical participants without registrations appear without a misleading message.\n";

$result = searchRequest($result['session'], ['zoek' => 'zoek', 'zoeknaam' => '', 'cursus' => 'alles'], '/onderhoud/LP_persoonlijk.php', $currentRows);
$result = searchRequest($result['session'], [], '/onderhoud/LP_rekening.php', $currentRows);
checkSearch($result['session']['LP_zoeknaam']['zoeknaam'] === '', 'An explicitly cleared search must remain empty.');
checkSearch($result['parameters'][0] === ['%%'], 'An explicitly cleared search must not restore the old term.');
echo "PASS: clearing the search remains effective after navigation.\n";

$result = searchRequest(['cursuskeuze' => '2'], [], '/onderhoud/LP_persoonlijk.php', []);
checkSearch(str_contains($result['queries'][0], 'CursusId_FK=?') && $result['parameters'][0][1] === 102, 'Existing saved course choices must remain supported.');
echo "PASS: first use with a previously saved course filter works without warnings.\n";

$attack = '" OR 1=1 --';
$result = searchRequest([], ['zoek' => 'zoek', 'zoeknaam' => $attack, 'oude_dlnrs' => '1', 'cursus' => 'alles'], '/onderhoud/LP_persoonlijk.php', [['DlnmrId' => 501, 'naam' => '<script>alert(1)</script>']]);
checkSearch($result['parameters'][0] === ['%' . $attack . '%'] && !str_contains($result['queries'][0], $attack), 'The search term must be bound, not interpolated into SQL.');
checkSearch($result['parameters'][1] === ['<script>alert(1)</script>'], 'Participant names must also be bound in the course query.');
checkSearch(str_contains($result['html'], '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($result['html'], '<script>alert(1)</script>'), 'Participant names must be HTML-escaped.');
echo "PASS: historical search binds SQL input and escapes participant names.\n";

foreach ([
    [['zoek' => 'zoek', 'zoeknaam' => ['x']], 'Ongeldige zoekopdracht.'],
    [['DlnmrId' => '1 OR 1=1'], 'Ongeldig deelnemersnummer.'],
] as [$invalidPost, $message]) {
    $process = proc_open([PHP_BINARY, __FILE__, '--request'], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start invalid-input fixture.');
    fwrite($pipes[0], json_encode(['session' => [], 'post' => $invalidPost, 'page' => '/onderhoud/LP_bezettingen.php', 'rows' => [], 'course' => null], JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    checkSearch(proc_close($process) === 0 && $output === $message && $errors === '', 'Invalid input must be rejected explicitly without warnings.');
}
echo "PASS: invalid search input and participant IDs are rejected.\n";

foreach ([
    [
        ['CursusId' => 101, 'cursusnaam_nl' => 'Mendelssohns Elias & kamermuziek', 'datum_begin' => '2027-07-22', 'datum_eind' => '2027-08-01'],
        ['22-07-2027', '01-08-2027'],
    ],
    [
        ['CursusId' => 99, 'cursusnaam_nl' => 'Historische cursus', 'datum_begin' => '2026-07-30', 'datum_eind' => '2026-08-09'],
        ['30-07-2026', '09-08-2026'],
    ],
] as [$course, $dates]) {
    $result = searchRequest([], $post + ['InschId' => '2930', 'alles' => 'on'], '/onderhoud/LP_inschrijving.php', $rows, $course);
    checkSearch((bool) preg_match('/Cursus:<\/td>\s*<td[^>]*>(.*?)<\/td>/s', $result['html'], $match), 'Registration must show a course-details cell.');
    checkSearch(str_contains($match[1], htmlspecialchars($course['cursusnaam_nl'], ENT_QUOTES, 'UTF-8')), 'The Dutch course name must be visible after a historical-participant search.');
    $range = '(' . implode(' t/m ', $dates) . ')';
    checkSearch((bool) preg_match('/<\/b>\s*' . preg_quote($range, '/') . '/', preg_replace('/\s+/', ' ', $match[1])), 'The numeric date range must appear in parentheses immediately after the course name, without a line break.');
    checkSearch((bool) preg_match('/' . preg_quote($range, '/') . '\s*Nr\.\s*<input name="InschId"[^>]*value="2930"/s', preg_replace('/\s+/', ' ', $match[1])), 'The registration number must follow the date range without a line break.');
}
echo "PASS: current and historical registrations show the Dutch course name and their own date range.\n";
