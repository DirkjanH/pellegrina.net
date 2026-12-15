<?php
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$privateConfigPath = '/var/www/vhosts/horringa.net/private/login.php';
$privateConfigRealPath = realpath($privateConfigPath);
$documentRootPrefix = $documentRoot === false
	? ''
	: rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

if (
	$documentRoot === false ||
	$privateConfigRealPath === false ||
	str_starts_with($privateConfigRealPath . DIRECTORY_SEPARATOR, $documentRootPrefix)
) {
	http_response_code(503);
	exit('Mailingbeheer is niet geconfigureerd.');
}

$mailingConfig = require $privateConfigRealPath;
$mailingPasswordHash = is_array($mailingConfig)
	? ($mailingConfig['mailing_password_hash'] ?? null)
	: null;

if (
	!is_string($mailingPasswordHash) ||
	$mailingPasswordHash === '' ||
	password_get_info($mailingPasswordHash)['algoName'] === 'unknown'
) {
	http_response_code(503);
	exit('Mailingbeheer is niet geconfigureerd.');
}

if (session_status() === PHP_SESSION_NONE) {
	ini_set('session.use_strict_mode', '1');
	session_set_cookie_params([
		'httponly' => true,
		'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
		'samesite' => 'Lax',
	]);
	session_start();
}

header('Cache-Control: no-store, private');

if (
	!empty($_SESSION['mailing_authenticated']) &&
	$_SERVER['REQUEST_METHOD'] === 'POST' &&
	($_POST['mailing_action'] ?? '') === 'logout'
) {
	$logoutCsrfToken = $_SESSION['mailing_logout_csrf'] ?? null;
	$submittedCsrfToken = (string) ($_POST['logout_csrf_token'] ?? '');
	if (!is_string($logoutCsrfToken) || !hash_equals($logoutCsrfToken, $submittedCsrfToken)) {
		http_response_code(400);
		exit('Ongeldige uitlogaanvraag.');
	}

	unset(
		$_SESSION['mailing_authenticated'],
		$_SESSION['mailing_login_csrf'],
		$_SESSION['mailing_logout_csrf']
	);
	session_regenerate_id(true);
	header('Location: /mailing/mailing.php');
	exit;
}

if (!empty($_SESSION['mailing_authenticated']) && empty($_SESSION['mailing_logout_csrf'])) {
	$_SESSION['mailing_logout_csrf'] = bin2hex(random_bytes(32));
}

if (empty($_SESSION['mailing_authenticated'])) {
	if (empty($_SESSION['mailing_login_csrf'])) {
		$_SESSION['mailing_login_csrf'] = bin2hex(random_bytes(32));
	}

	$loginError = '';
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		$csrfToken = (string) ($_POST['csrf_token'] ?? '');
		if (
			hash_equals($_SESSION['mailing_login_csrf'], $csrfToken) &&
			password_verify((string) ($_POST['password'] ?? ''), $mailingPasswordHash)
		) {
			session_regenerate_id(true);
			$_SESSION['mailing_authenticated'] = true;
			unset($_SESSION['mailing_login_csrf']);
			header('Location: /mailing/mailing.php');
			exit;
		}

		$loginError = 'Onjuist wachtwoord.';
	}
?>
	<!DOCTYPE html>
	<html lang="nl">

	<head>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<title>Mailing login</title>
		<link rel="stylesheet" href="/css/pellegrina_stijlen.css">
		<link rel="stylesheet" href="/css/mailing-login.css">
	</head>

	<body class="mailing-login-page">
		<a class="mailing-login-logo" href="/"
			aria-label="La Pellegrina - naar de homepage">
			<img src="/Images/Logos/LP_nieuw.png" alt="La Pellegrina">
		</a>
		<main class="mailing-login-card">
			<h1>Mailing login</h1>
			<p class="mailing-login-intro">Meld je aan om verder te gaan.</p>
			<?php if ($loginError !== ''): ?> <p class="mailing-login-error"
					role="alert">
					<?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></p>
			<?php endif; ?> <form method="post">
				<input type="hidden" name="csrf_token"
					value="<?= htmlspecialchars($_SESSION['mailing_login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
				<label for="password">Wachtwoord</label>
				<input id="password" name="password" type="password"
					autocomplete="current-password" required>
				<button type="submit">Aanmelden</button>
			</form>
		</main>
	</body>

	</html> <?php
			exit;
		}

		// Verbindingsdeclaratie
		// stel php in dat deze fouten weergeeft
		//ini_set('display_errors',1);
		error_reporting(E_ALL);

		require_once($_SERVER['DOCUMENT_ROOT'] . '/includes/includes2027.php');
		require_once $_SERVER['DOCUMENT_ROOT'] . '/vendor/autoload.php';
		require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/google_contacts.php';
		require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/mailing_verzenden.php';

		use Pelago\Emogrifier\CssInliner;
		use function \PHP81_BC\strftime;

		Kint::$enabled_mode = false;

		d($GLOBALS, $_POST, $_GET);

		ob_start();

		$voorzetsels = array(' van', ' der', ' den', ' ten', ' de', ' \'t', 'Dr. ', 'Mr. ', 'Drs. ', ' Op', ' ter', ' le', ' von');
		$leeg = '';
		$ctrlf = "\r\n";
		$enclosure = '"';

		$taal[1] = 'LIKE "%XXX%"';
		$taal[2] = 'LIKE "%NL%"';
		$taal[3] = 'NOT LIKE "%NL%"';
		$taal[4] = 'LIKE "%%"';

		$instrzang[1] = '';
		$instrzang[2] = 'AND instrumentalist <=> 1';
		$instrzang[3] = 'AND zanger <=> 1';

		$aantal_kolommen = 5;
		$adressen = [];
		$inschrijving = [];
		$results = [];
		$pcgebieden = [];
		$cursusnaam = [];
		$aantal = 0;
		$nieuwsbrief = [
			'subject' => '',
			'message' => '',
			'afzender' => ''
		];

		// De formulierkeuzes blijven tussen opeenvolgende POST-verzoeken beschikbaar.
		// Daardoor kan een gebruiker eerst adressen selecteren en daarna de nieuwsbrief
		// bewerken zonder dat de ontvangerslijst opnieuw hoeft te worden opgebouwd.
		if (empty($_SESSION['cursusId'])) $_SESSION['cursusId'] = $eerstecursus;
		$cursusJaar = (string) ($_POST['cursusJaar'] ?? $jaar);
		$cursusJaarIds = ['2025' => 60, '2026' => 62, '2027' => 64];
		if (!isset($cursusJaarIds[$cursusJaar])) $cursusJaar = (string) $jaar;
		if (isset($_POST['cursusId']) and $_POST['cursusId'] === "0") {
			$_SESSION['cursusId'] = 0;
			$_POST['selectie'] = 'alles';
		} elseif (isset($_POST['cursusId']) and $_POST['cursusId'] != "") $_SESSION['cursusId'] = $_POST['cursusId'];

		if (empty($_SESSION['messageId'])) $_SESSION['messageId'] = 1;
		if (isset($_POST['messageId']) and $_POST['messageId'] != "") $_SESSION['messageId'] = $_POST['messageId'];
		if (empty($_SESSION['taal'])) $_SESSION['taal'] = 1;
		if (isset($_POST['taal'])) $_SESSION['taal'] = $_POST['taal'];
		if (empty($_SESSION['instrzang'])) $_SESSION['instrzang'] = 1;
		if (isset($_POST['instrzang'])) $_SESSION['instrzang'] = $_POST['instrzang'];

		$_POST['message'] = stripslashes((string) ($_POST['message'] ?? ''));
		$_POST['subject'] = stripslashes((string) ($_POST['subject'] ?? '[subject]'));
		$_POST['afzender'] = (string) ($_POST['afzender'] ?? '');
		$_POST['afzendermail'] = (string) ($_POST['afzendermail'] ?? '');
		$_POST['CC'] = (string) ($_POST['CC'] ?? '');
		$_POST['adressen'] = (string) ($_POST['adressen'] ?? '');
		$_POST['outlook'] = (string) ($_POST['outlook'] ?? '');
		$_POST['postcodegebied'] = (string) ($_POST['postcodegebied'] ?? '');
		$_POST['groep'] = (string) ($_POST['groep'] ?? '');

		d($_POST, $_SESSION);

		// Elke bron wordt hieronder naar dezelfde adresvelden vertaald. De rest van het
		// script hoeft daardoor geen onderscheid meer te maken tussen database-, CSV-,
		// Outlook- en Google-invoer.

		function sort_array($array, $sortby, $direction = 'asc')
		{

			$sortedArr = array();
			$tmp_Array = array();

			foreach ($array as $k => $v) {
				$tmp_Array[] = strtolower($v[$sortby]);
			}

			if ($direction == 'asc') {
				asort($tmp_Array);
			} else {
				arsort($tmp_Array);
			}

			foreach ($tmp_Array as $k => $tmp) $sortedArr[] = $array[$k];
			return $sortedArr;
		} //eind sort_array

		function super_unique($array, $key)
		{
			// De sleutel voorkomt dat dezelfde e-mail meerdere keren wordt ingepland,
			// ook wanneer een adres in meerdere postcodegebieden voorkomt.
			$temp_array = [];
			foreach ($array as &$v) {
				if (!isset($temp_array[$v[$key]]))
					$temp_array[$v[$key]] = &$v;
			}
			$array = array_values($temp_array);
			return $array;
		}

		function lees_gdata($groep = '')
		{
			global $voorzetsels, $leeg;
			try {
				$results = google_contacts_read($groep);
			} catch (Throwable $exception) {
				$errorMessage = 'Google Contacts-fout: ' . $exception->getMessage();
				error_log($errorMessage);
				echo '<script>window.alert(' . json_encode(
					$errorMessage,
					JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
				) . ');</script>';
				echo '<p><strong>Google Contacts-fout:</strong> ' . htmlspecialchars(
					$exception->getMessage(),
					ENT_QUOTES,
					'UTF-8'
				) . '</p>';
				return [];
			}
			foreach ($results as &$adres) {
				$adres['voornaam'] = rtrim(str_replace($voorzetsels, $leeg, $adres['voornaam']));
				if ($adres['postcode'] !== '' && preg_match('/[1-9][0-9]{3} ?(?!sa|sd|ss)[a-z]{2}/i', $adres['postcode'])) {
					$adres['land'] = 'NL';
				}
			}
			unset($adres);
			return sort_array($results, 'postcode');
		}

		function lees_outlook($input)
		{
			global $voorzetsels, $leeg, $ctrlf, $enclosure;
			$adressen = [];
			$witregel = $ctrlf . $ctrlf;
			$lijst = explode($witregel, $input);
			// Outlook scheidt contacten met een lege regel; ontbreekt die scheiding,
			// dan is de invoer waarschijnlijk geen export in het verwachte formaat.

			if (strpos($input, $witregel) === false)
				echo '<script language="javascript">confirm("Dit zijn geen Outlook-adressen. Wil je dit?")</script>;';

			d($lijst);

			//unset($lijst[0]);
			$i = 1;
			foreach ($lijst as $adres) {
				$tmp = explode($ctrlf, $adres);
				foreach ($tmp as $t) {
					$t = rtrim($t);
					if ($t != '')
						$tmp[substr($t, 0, strcspn($t, ':'))] = substr(stristr($t, ':'), 2);
				}
				$a = stripslashes(substr($adres, 0, strcspn($adres, $ctrlf)));
				if (isset($tmp['E-mail']) and strpbrk($tmp['E-mail'], '@.') and strpbrk($a, ',')) {
					$tmp['achternaam'] = substr($a, 0, strpos($a, ','));
					$tmp['voornaam'] = substr(stristr($a, ','), 2);
					$adressen[$i]['voornaam'] = rtrim(str_replace($voorzetsels, $leeg, $tmp['voornaam']));
					$adressen[$i]['naam'] = rtrim($tmp['voornaam'] . ' ' . $tmp['achternaam']);
					$adressen[$i]['email'] = $tmp['E-mail'];
					$i++;
				}
			}
			d($adressen);

			return $adressen;
		}

		function lees_distributielijst($input)
		{
			global $voorzetsels, $leeg, $ctrlf, $enclosure;
			$adressen = [];

			//d($input);

			if (strpos($input, ('Leden:' . "\t " . $ctrlf)) === false)
				echo '<script language="javascript">confirm("Dit is geen Outlook-distributielijst. Wil je dit?")</script>;';

			$lijst = explode($ctrlf, $input);
			// In een distributielijst staat één lid per regel. Regels zonder '@' zijn
			// kopteksten of lege regels en worden daarom genegeerd.

			//d($lijst);

			$i = 0;
			foreach ($lijst as $adres) {
				if (strpos($adres, '@') !== false) {
					$tmp['E-mail'] = ltrim(substr($adres, strrpos($adres, "\t"), strlen($adres)));
					if (strpos($adres, ' (') !== false)
						$a = substr($adres, 0, strrpos($adres, " ("));
					else
						$a = substr($adres, 0, strrpos($adres, "\t"));
					$tmp['achternaam'] = trim(substr($a, strrpos($a, ' '), strlen($adres)));
					$tmp['voornaam'] = trim(substr($a, 0, strrpos($a, ' ')));
					$adressen[$i]['voornaam'] = rtrim(str_replace($voorzetsels, $leeg, $tmp['voornaam']));
					$adressen[$i]['naam'] = rtrim($tmp['voornaam'] . ' ' . $tmp['achternaam']);
					$adressen[$i]['email'] = $tmp['E-mail'];
					$i++;
				}
			}
			d($adressen);
			echo '</pre>';

			return $adressen;
		}

		function lees_access($input)
		{
			global $voorzetsels, $leeg, $ctrlf, $enclosure;
			$adressen = [];
			$delimiter = ',';
			if (strpos($input, '","'))
				$delimiter = ',';
			elseif (strpos($input, '";"'))
				$delimiter = ';';
			else
				echo '<script language="javascript">confirm("Dit is geen CSV. Wil je dit?")</script>;';

			d($input, $delimiter, $enclosure);

			$fp = fopen('php://temp', 'r+');
			// Een tijdelijke stream geeft fgetcsv dezelfde delimiter- en quote-logica
			// als bij een fysiek bestand, zonder de gebruikersinvoer op schijf te zetten.
			// Schrijf $input naar de tijdelijke stream met fwrite().
			fwrite($fp, $input);
			// Spoel de stream terug zodat de zojuist geschreven inhoud kan worden gelezen.
			rewind($fp);
			// Lees de volledige regel in een variabele.
			$adressen = [];
			$i = 0;
			while (!feof($fp)) {
				$tmp = fgetcsv($fp, 1000, $delimiter, $enclosure);
				if (isset($tmp['0']) and strpbrk($tmp['0'], '@.')) {
					$adressen[$i]['email'] = $tmp[0];
					$adressen[$i]['naam'] = $tmp[1];
					$adressen[$i]['voornaam'] = rtrim(str_replace($voorzetsels, $leeg, $tmp['2']));
					$i++;
				}
			}
			// Sluit de tijdelijke stream.
			fclose($fp);

			//d($adressen);

			return $adressen;
		}

		function lees_google($input)
		{
			global $voorzetsels, $leeg, $enclosure;
			$adressen = [];
			$lijst = [];
			$regelscheiding = ', ';
			if (strpos($input, $regelscheiding) === false)
				echo '<script language="javascript">confirm("Dit zijn geen Google-adressen. Wil je dit?")</script>;';
			else $lijst = explode($regelscheiding, $input);
			// Het Google-formaat bevat naam en adres als "Naam <adres>"; beide worden
			// hier gescheiden zodat de vervolgcode één uniforme structuur ontvangt.

			d($lijst);

			//	unset($lijst[0]);
			$i = 0;
			foreach ($lijst as $adres) {
				$tmp = explode(' <', $adres, 2);
				if (!isset($tmp[1])) continue;
				$tmp[0] = trim($tmp[0], '"<> ');
				$tmp[1] = mailingNormaliseerEmail($tmp[1]);
				$tmp['voornaam'] = substr($tmp[0], 0, strpos($tmp[0], ' '));
				$tmp['achternaam'] = substr(stristr($tmp[0], ' '), 1);
				if ($tmp[1] != '') {
					$adressen[$i]['voornaam'] = rtrim(str_replace($voorzetsels, $leeg, $tmp['voornaam']));
					$adressen[$i]['naam'] = rtrim($tmp['voornaam'] . ' ' . $tmp['achternaam']);
					$adressen[$i]['email'] = $tmp[1];
					$i++;
				}
			}

			//d($adressen);

			return $adressen;
		}

		// Omgekeerd zoeken, vergelijkbaar met strrchr.
		function strrrchr($haystack, $needle)
		{
			// Geeft alles vóór $needle terug.
			return substr($haystack, 0, strpos($haystack, $needle));
		}

		// Taal 1 is de veilige testmodus: er worden uitsluitend vaste testadressen
		// klaargezet en er wordt geen productiedoelgroep uit de database geladen.
		if (isset($_SESSION['taal']) and $_SESSION['taal'] == 1) { // test-adressen
			$adressen[0]['verzenden'] = 'on';
			$adressen[0]['naam'] =  "test-adres Outlook";
			$adressen[0]['voornaam'] =  "...";
			$adressen[0]['password'] =  "xxxx";
			$adressen[0]['email'] =  "dirkjanhorringa@outlook.com";
			$adressen[0]['DlnmrId'] =  "737";
			$adressen[1]['verzenden'] = 'off';
			$adressen[1]['naam'] =  "test-adres Google";
			$adressen[1]['voornaam'] =  "....";
			$adressen[1]['password'] =  "xxxx";
			$adressen[1]['email'] =  "dhorringa@gmail.com";
			$adressen[1]['DlnmrId'] =  "737";
			$aantal = 2;
		}

		if (isset($_POST['selectie']) and isset($_SESSION['taal']) and $_SESSION['taal'] > 1) {

			// De selectie bepaalt alleen hoe de kandidaten worden verzameld. Het
			// feitelijke verzenden gebeurt pas later, nadat de gebruiker de vinkjes heeft
			// gecontroleerd en expliciet voor "Verzend" kiest.
			switch ($_POST['selectie']) {

				case 'alles':

					$adressen = [];

					$query_inschrijving = sprintf(
						"SELECT DISTINCT
										  naam,
										  voornaam,
										  `password`,
										  email,
										  CursusId_FK,
										  DlnmrId
									FROM dlnmr d
									  join inschrijving i
										on d.DlnmrId = i.DlnmrId_FK
									  left join zwartelijst z
										on d.DlnmrId = z.DlnmrId_FK
									WHERE z.DlnmrId_FK is null
										AND NOT(toehoorder <=> 1)
										AND NOT(email <=> \"\")
										AND achternaam NOT LIKE \"%%XXX%%\"
										AND achternaam NOT LIKE \"%%YYY%%\"
										AND achternaam NOT LIKE \"%%ZZZ%%\"
										AND taal %s %s
									ORDER BY achternaam ASC",
						$taal[$_SESSION['taal']],
						$instrzang[$_SESSION['instrzang']]
					);

					// echo 'query_inschrijving: ' . $query_inschrijving . "<br>\n";

					$inschrijving = select_query($query_inschrijving);
					$aantal = count($inschrijving);
					d($inschrijving);
					break;

				case 'niet-ingeschreven':

					$adressen = [];

					$query_inschrijving = sprintf(
						"SELECT DISTINCT
									  naam,
									  voornaam,
									  `password`,
										  email,
										  CursusId_FK,
										  DlnmrId
									FROM dlnmr d
									  join inschrijving i
										on d.DlnmrId = i.DlnmrId_FK
									  left join zwartelijst z
										on d.DlnmrId = z.DlnmrId_FK
									WHERE z.DlnmrId_FK is null
										And NOT EXISTS(select
														 d.DlnmrId
													   from inschrijving
													   where d.DlnmrId = DlnmrId_FK
																	   and CursusId_FK >= %s)
										AND NOT(toehoorder <=> 1)
										AND NOT(email <=> \"\")
										AND achternaam NOT LIKE \"%%XXX%%\"
										AND achternaam NOT LIKE \"%%YYY%%\"
										AND achternaam NOT LIKE \"%%ZZZ%%\"
										AND taal %s %s
									ORDER BY achternaam ASC",
						GetSQLValueString($eerstecursus, "int"),
						$taal[$_SESSION['taal']],
						$instrzang[$_SESSION['instrzang']]
					);

					d($query_inschrijving);

					$inschrijving = select_query($query_inschrijving);
					$aantal = count($inschrijving);
					break;

				case 'outlook':
					$adressen = lees_outlook(stripslashes($_POST['outlook']));
					$aantal = count($adressen);
					// echo "joehoe!<br>Aantal = {$aantal}<br>";
					break;

				case 'google':
					$adressen = lees_google(stripslashes($_POST['outlook']));
					$aantal = count($adressen);
					// echo "joehoe!<br>Aantal = {$aantal}<br>";
					break;

				case 'lp-nl':
					$adressen = lees_gdata('LaPel NL');
					$aantal = count($adressen);
					//	echo "joehoe!<br>Aantal = {$aantal}<br>";
					break;

				case 'lp-eng':
					$adressen = lees_gdata('LaPel ENG');
					$aantal = count($adressen);
					//	echo "joehoe!<br>Aantal = {$aantal}<br>";
					break;

				case 'utrecht':

					$adressen = [];
					unset($_SESSION['adressen']);

					$results = lees_gdata();
					$aantal_r = count($results);
					$adressen = array();
					foreach ($results as $r) {
						if ((($r['postcode'] > '1000' and $r['postcode'] < '1400')
								or ($r['postcode'] > '2500' and $r['postcode'] < '4300'))
							and $r['land'] == 'NL'
						)
							$adressen[] = $r;
					}
					$aantal = count($adressen);
					d($aantal_r, $aantal);
					break;

				case 'culemborg':

					$adressen = [];
					unset($_SESSION['adressen']);

					$results = lees_gdata();
					$aantal_r = count($results);
					$adressen = array();
					foreach ($results as $r) {
						if ((($r['postcode'] > 3400 and $r['postcode'] < 4300))
							and $r['land'] == 'NL'
						)
							$adressen[] = $r;
					}
					$aantal = count($adressen);
					break;

				case 'arnhem':

					$adressen = [];
					unset($_SESSION['adressen']);

					$results = lees_gdata();
					$aantal_r = count($results);
					$adressen = array();
					foreach ($results as $r) {
						if ((($r['postcode'] > 6500 and $r['postcode'] < 8000))
							and $r['land'] == 'NL'
						)
							$adressen[] = $r;
					}
					$aantal = count($adressen);
					break;

				case 'afoort':

					$adressen = [];
					unset($_SESSION['adressen']);

					$results = lees_gdata();
					$aantal_r = count($results);
					$adressen = array();
					foreach ($results as $r) {
						if ((($r['postcode'] >= 3700 and $r['postcode'] <= 4000)
								or ($r['postcode'] >= 1200 and $r['postcode'] <= 1400))
							and $r['land'] == 'NL'
						)
							$adressen[] = $r;
					}
					$aantal = count($adressen);
					d($adressen, $aantal);
					break;

				case 'postcodegebied':

					$adressen = [];
					unset($_SESSION['adressen']);
					$pcgebieden = [];

					d($_POST['postcodegebied']);
					function viercijfers($code)
					{
						// Vergelijkingen met postcodebereiken zijn betrouwbaar wanneer elk
						// invoerelement eerst exact vier cijfers krijgt.
						$code = strval($code);
						if (!ctype_digit($code)) echo "Deze postcode $code bestaat niet geheel uit cijfers<br>";
						if (strlen($code) > 4) echo $code = substr($code, 0, 4);
						elseif (strlen($code) < 4) $code = str_pad($code, 4, '0');
						d($code);
						return $code;
					}

					if (isset($_POST['postcodegebied']) and $_POST['postcodegebied'] != '') {
						$pcg = str_replace(' ', '', $_POST['postcodegebied']);
						if (strpos($pcg, ';')) $gebieden = explode(';', $pcg);
						else $gebieden[0] = $pcg;
						// var_dump($gebieden);
						foreach ($gebieden as $gebied) {
							$pc = ['', ''];
							if (strpos($gebied, '-')) $pc = explode('-', $gebied);
							// var_dump($pc);
							$pc[0] = viercijfers($pc[0]);
							$pc[1] = viercijfers($pc[1]);
							if ($pc[0] < $pc[1]) {
								$geb['begin'] = $pc[0];
								$geb['eind'] = $pc[1];
							} else {
								$geb['begin'] = $pc[1];
								$geb['eind'] = $pc[0];
							}
							$pcgebieden[] = $geb;
						}
					}
					d($pcgebieden);
					$results = lees_gdata();
					d($results);
					$aantal_r = count($results);
					$adressen = array();
					foreach ($pcgebieden as $pcgebied) {
						foreach ($results as $r) {
							if ($r['land'] == 'NL' and $r['postcode'] >= $pcgebied['begin'] and $r['postcode'] <= $pcgebied['eind'])
								$adressen[] = $r;
						}
					}
					$adressen = super_unique($adressen, 'email');
					$aantal = count($adressen);
					break;

				case 'groep':
					d($_POST['groep']);
					if (isset($_POST['groep']) and $_POST['groep'] != '') $adressen = lees_gdata(stripslashes($_POST['groep']));
					$aantal = count($adressen);
					break;

				case 'distributielijst':
					// echo 'joehoe!<br>';
					$adressen = lees_distributielijst(stripslashes($_POST['outlook']));
					$aantal = count($adressen);
					break;

				case 'access':
					// echo 'joehoe!<br>';
					$adressen = lees_access(stripslashes($_POST['outlook']));
					$aantal = count($adressen);
					break;

				case 'csv':
					$adressen = str_getcsv(stripslashes($_POST['outlook']));
					$aantal = count($adressen);
					break;

				case 'emails':
					$adressen = [];

					$adr = explode("\n", stripslashes($_POST['outlook']));
					$adres = array_unique($adr);
					foreach ($adres as $a) {
						if ($a != '' and strpos($a, '@')) {
							$row['email'] = $a;
							$row['naam'] = $a;
							$adressen[] = $row;
						}
					}
					if (isset($adressen) && is_array($adressen)) {
						$aantal = count($adressen);
					}

					d($adressen);

					break;

				case 'cursus':

					$adressen = [];
					$geselecteerdCursusnummer = (int) $_SESSION['cursusId'];
					if (isset($cursusJaarIds[$cursusJaar]) && in_array($geselecteerdCursusnummer, [1, 2], true)) {
						$geselecteerdCursusnummer = $cursusJaarIds[$cursusJaar] + $geselecteerdCursusnummer - 1;
					} else {
						$geselecteerdCursusnummer += $cursus_offset;
					}

					$query_inschrijving = sprintf(
						"SELECT DISTINCT naam, voornaam, password, email, CursusId_FK, DlnmrId
		FROM inschrijving, dlnmr 
		WHERE DlnmrId = DlnmrId_FK 
		AND aangenomen = 1 
		AND NOT (toehoorder <=> 1) 
		AND NOT (afgewezen <=> 1) 
		AND achternaam NOT LIKE \"%%XXX%%\" 
		AND achternaam NOT LIKE \"%%YYY%%\" 
		AND achternaam NOT LIKE \"%%ZZZ%%\" 
		AND NOT(email <=> \"\")
		AND cursusId_FK = %s 
		AND taal %s %s
		ORDER BY achternaam ASC",
						GetSQLValueString($geselecteerdCursusnummer, "int"),
						$taal[$_SESSION['taal']],
						$instrzang[$_SESSION['instrzang']]
					);

					d($query_inschrijving);

					$inschrijving = select_query($query_inschrijving);
					if (isset($inschrijving) && is_array($inschrijving)) {
						$aantal = count($inschrijving);
					}
					break;

				case 'project':

					$adressen = [];

					$query_inschrijving = sprintf(
						"SELECT naam, voornaam, password, email, CursusId_FK, DlnmrId FROM project_aanmelding, dlnmr 
		WHERE DlnmrId = DlnmrId_FK AND NOT (afgewezen <=> 1) 
		AND cursusId_FK = %s AND taal %s %s ORDER BY achternaam ASC",
						GetSQLValueString($_SESSION['cursusId'], "int"),
						$taal[$_SESSION['taal']],
						$instrzang[$_SESSION['instrzang']]
					);

					d($query_inschrijving);

					$inschrijving = select_query($query_inschrijving);
					if (isset($inschrijving) && is_array($inschrijving)) {
						$aantal = count($inschrijving);
					}
					break;
			} // einde switch
		}

		if (isset($inschrijving)) {
			// Database-resultaten krijgen dezelfde velden als handmatig aangeleverde
			// adressen, zodat de opslag- en verzendstappen één codepad kunnen gebruiken.
			foreach ($inschrijving as $i => $insch) {
				$adressen[$i]['verzenden'] = 'on';
				$adressen[$i]['naam'] =  $insch['naam'];
				$adressen[$i]['voornaam'] =  $insch['voornaam'];
				$adressen[$i]['password'] =  $insch['password'] ?? '';
				$adressen[$i]['cursus'] =  $insch['CursusId_FK'] ?? 0;
				$adressen[$i]['email'] =  $insch['email'];
				$adressen[$i]['DlnmrId'] =  $insch['DlnmrId'] ?? 0;
			}
			$adressen = super_unique($adressen, 'email');
			$aantal = count($adressen);
		}

		foreach ($adressen as &$adres) {
			$adres['verzenden'] = $adres['verzenden'] ?? 'on';
			$adres['naam'] = (string) ($adres['naam'] ?? $adres['email'] ?? '');
			$adres['voornaam'] = (string) ($adres['voornaam'] ?? '');
			$adres['email'] = (string) ($adres['email'] ?? '');
			$adres['postcode'] = (string) ($adres['postcode'] ?? '');
			$adres['cursus'] = (int) ($adres['cursus'] ?? 0);
			$adres['password'] = (string) ($adres['password'] ?? '');
			$adres['DlnmrId'] = (int) ($adres['DlnmrId'] ?? 0);
		}
		unset($adres);

		if (isset($adressen) and count($adressen) > 0) {
			$_SESSION['adressen'] = $adressen;
		}

		if (empty($_POST['selectie']) or $_POST['selectie'] == '') {
			// Bij een volgende formulieractie zijn de checkboxen de bron van waarheid;
			// niet-aangevinkte adressen blijven in de sessie maar worden niet verzonden.
			if (isset($_SESSION['adressen'])) foreach ($_SESSION['adressen'] as $key => &$adres) {
				if (empty($_POST["C{$key}"]) or $_POST["C{$key}"] != 'on') $adres['verzenden'] = 'off';
				else $adres['verzenden'] = 'on';
			}
		}
		// Einde van recordset inschrijving

		d($_POST, $_SESSION, $adressen, $inschrijving);

		// Cursusnamen worden één keer opgehaald en in beide talen voorbereid, zodat de
		// formulierkeuzes later alleen nog uit deze geheugenstructuur hoeven te lezen.
		$query_cursussen = sprintf(
			"SELECT * FROM cursus WHERE cursusId BETWEEN %s AND %s ORDER BY cursusId ASC",
			$eerstecursus,
			$laatstecursus
		);

		$cursussen = select_query($query_cursussen);
		$totaal_cursussen = count($cursussen);

		foreach ($cursussen as $cursus) {
			$begindatum = strftime('%A %e %B %Y', strtotime($cursus['datum_begin']), 'nl_NL');
			$einddatum = strftime('%A %e %B %Y', strtotime($cursus['datum_eind']), 'nl_NL');
			$datum = $begindatum . ' - ' . $einddatum;
			$cursusnaam[$cursus['CursusId']]['NL'] = $cursus['cursusnaam_nl']
				. ' (' . $cursus['cursusplaats_nl'] . ', ' . $datum . ')';
			$begindatum = strftime('%A %B %e, %Y', strtotime($cursus['datum_begin']), 'en_GB');
			$einddatum = strftime('%A %B %e, %Y', strtotime($cursus['datum_eind']), 'en_GB');
			$datum = $begindatum . ' - ' . $einddatum;
			$cursusnaam[$cursus['CursusId']]['EN'] = $cursus['cursusnaam_en']
				. ' (' . $cursus['cursusplaats_en'] . ', ' . $datum . ')';
		}

		d($totaal_cursussen, $cursusnaam);

		// Een nieuwsbrief is een opgeslagen concept. De knoppen hieronder maken een
		// nieuw concept, werken het huidige concept bij, laden het opnieuw of wissen het.

		if (empty($_POST["submitten"])) {
			$query_messages = "SELECT * FROM messages WHERE messageId = {$_SESSION['messageId']}";
			$nieuwsbrief = select_query($query_messages, 1);

			$afz = explode('#', $nieuwsbrief['afzender']);
			$_POST['afzender'] = $afz[0];
			if (isset($afz[1])) $_POST['afzendermail'] = $afz[1];
		}

		if ($_POST['afzender'] != ''  and $_POST['afzendermail'] != '') $afzender = $_POST['afzender'] . '#' . $_POST['afzendermail'];
		else $afzender = '';

		$subject_warning = false;
		$save_actions = ["Voeg toe", "Update", "Verzend"];
		if (
			isset($_POST["submitten"])
			&& in_array($_POST["submitten"], $save_actions, true)
			&& (!isset($_POST['subject']) || !is_string($_POST['subject']) || trim($_POST['subject']) === '')
		) {
			$subject_warning = true;
			$nieuwsbrief = [
				'subject' => '',
				'message' => is_string($_POST['message'] ?? null) ? $_POST['message'] : '',
			];
		} elseif (isset($_POST["submitten"])) switch ($_POST["submitten"]) {
			case "Voeg toe":
				$insertSQL = sprintf(
					"INSERT INTO messages (subject, message, afzender, datum, adressen, cursusId, taal) 
		VALUES (%s, %s, %s, now(), %s, %s, %s)",
					GetSQLValueString($_POST['subject'], "text"),
					GetSQLValueString($_POST['message'], "text"),
					GetSQLValueString($afzender, "text"),
					GetSQLValueString($_POST['adressen'], "text"),
					GetSQLValueString($_SESSION['cursusId'], "int"),
					GetSQLValueString($_SESSION['taal'], "int")
				);

				exec_query($insertSQL);

				$_SESSION['messageId'] = $db->lastInsertId();
				$_POST['messageId'] = $_SESSION['messageId'];
				$query_messages = "SELECT * FROM messages WHERE messageId = {$_SESSION['messageId']}";
				d($query_messages);
				$nieuwsbrief = select_query($query_messages, 1);
				break;

			case "Update":
				$updateSQL = sprintf(
					"UPDATE messages SET subject=%s, message=%s, afzender=%s, cursusId=%s, taal=%s WHERE messageId=%s",
					GetSQLValueString(stripslashes($_POST['subject']), "text"),
					GetSQLValueString(stripslashes($_POST['message']), "text"),
					GetSQLValueString($afzender, "text"),
					GetSQLValueString($_SESSION['cursusId'], "int"),
					GetSQLValueString($_SESSION['taal'], "int"),
					GetSQLValueString($_SESSION['messageId'], "int")
				);

				d($updateSQL);
				exec_query($updateSQL);

				$query_messages = "SELECT * FROM messages WHERE messageId = {$_SESSION['messageId']}";
				$nieuwsbrief = select_query($query_messages, 1);
				break;

			case "Bewerken":
				$query_messages = "SELECT * FROM messages WHERE messageId = {$_SESSION['messageId']}";
				$nieuwsbrief = select_query($query_messages, 1);
				break;

			case "Maak leeg":
				$query_messages = "SELECT * FROM messages WHERE messageId = -1";
				$nieuwsbrief = select_query($query_messages);
				break;

			case "Wis nieuwsbrief":
				$query_messages = "DELETE FROM messages WHERE messageId = {$_SESSION['messageId']}";
				exec_query($query_messages);

				$query_messages = "SELECT * FROM messages WHERE messageId = -1";
				$nieuwsbrief = select_query($query_messages, 1);
				break;

			case "Verzend":
				// Verzenden bestaat uit twee fasen: eerst wordt de gerenderde mail als
				// opdracht opgeslagen, daarna worden de gekozen ontvangers eraan gekoppeld.
				d($_POST, $_SESSION, $adressen);
				if (empty($_POST['header']) or $_POST['header'] != 'uit') {
					if ($_SESSION['taal'] == 2 or $_SESSION['taal'] == 1) {
						$mail_text_file = ($_SERVER['DOCUMENT_ROOT'] . '/bevestiging/briefhoofd_NL.htm');
						$taalinstelling = 'NL';
					} else {
						$mail_text_file = ($_SERVER['DOCUMENT_ROOT'] . '/bevestiging/briefhoofd_EN.htm');
						$taalinstelling = 'EN';
					}
				} else {
					$mail_text_file = ($_SERVER['DOCUMENT_ROOT'] . '/bevestiging/briefhoofd_leeg.htm');
				}

				$mail_text = file_get_contents($mail_text_file);

				$mail_text = str_replace("</html>", $_POST['message'] . "</body></html>", $mail_text);

				$css = file_get_contents($_SERVER["DOCUMENT_ROOT"] . '/css/w3.css') . PHP_EOL;
				$css .= file_get_contents($_SERVER["DOCUMENT_ROOT"] . '/css/mailing.css');

				$mail_text = CssInliner::fromHtml(stripslashes($mail_text))->inlineCss($css)->render();

				d($mail_text);
				$mailing_namen = [];

				if (isset($_SESSION['adressen'])) {

					if (isset($_POST['test']) and $_POST['test'] == 'test') {
						$adr['verzenden'] = 'on';
						$adr['naam'] =  "test-kopie";
						$adr['voornaam'] =  "...";
						$adr['password'] =  "xxxx";
						$adr['email'] =  "dirkjanhorringa@outlook.com";
						$adr['cursus'] = 0;
						$adr['DlnmrId'] = 0;

						$_SESSION['adressen'][] = $adr;
						/* 			end($_SESSION['adressen']);
			$index = key($_SESSION['adressen']);
			$_POST["C{$index}"] = 'on';
 */
					}

					d($_POST, $_SESSION, $adressen);

					// De mailingtekst wordt inline gestyled voordat de achtergrondtaak hem
					// verstuurt; zo is de HTML-mail niet afhankelijk van externe CSS-bestanden.
					// Daarna wordt de opdracht apart van de adressen vastgelegd.
					$mail_text = $db->quote($mail_text);
					$subject = $db->quote($_POST['subject']);
					$fromMail = $db->quote($_POST['afzendermail']);
					$fromName = $db->quote($_POST['afzender']);
					$cc = $db->quote($_POST['CC']);

					$Query = " 
				INSERT INTO mailing_opdrachten 
				( 
					`message`, 
					`subject`, 
					`From`, 
					`FromName`,
					`CC`, 
					`verzonden_mails`,
					`tijd_aanmaak`,
					`log`
				) 
				VALUES 
				( 
					{$mail_text},
					{$subject}, 
					{$fromMail},
					{$fromName},
					{$cc},
					0,
					NOW(),
					''
				)  
			";

					d($_POST, $_SESSION, $mail_text, $Query);

					exec_query($Query);

					// Haal de ID op:
					echo 'Mailing nr. ' . ($mailingId_FK = $db->lastInsertId()) . ' is klaargezet.<br>';

					// Elke ontvanger krijgt een eigen kenmerk. Dat kenmerk maakt individuele
					// tracking of afmeldlinks mogelijk zonder de mailingtekst te dupliceren.
					$sQueryAdressen = " 
		INSERT INTO mailing_adressen 
		( 
			mailingId_FK, 
			naam, 
			voornaam, 
			email,
			cursus, 
			password,
			DlnmrId,
			kenmerk
		) 
		VALUES 
		( 
			:mailingId_FK, 
			:naam, 
			:voornaam, 
			:email, 
			:cursus, 
			:password,
			:DlnmrId,
			:kenmerk
		)  
	";

					$oStmt = $db->prepare($sQueryAdressen);
					$oStmt->bindParam(':mailingId_FK', $smailingId_FK, PDO::PARAM_INT);
					$oStmt->bindParam(':naam', $snaam, PDO::PARAM_STR);
					$oStmt->bindParam(':voornaam', $svoornaam, PDO::PARAM_STR);
					$oStmt->bindParam(':email', $semail, PDO::PARAM_STR);
					$oStmt->bindParam(':cursus', $scursus, PDO::PARAM_INT);
					$oStmt->bindParam(':password', $spassword, PDO::PARAM_STR);
					$oStmt->bindParam(':kenmerk', $skenmerk, PDO::PARAM_STR);
					$oStmt->bindParam(':DlnmrId', $sid, PDO::PARAM_INT);

					$mailing_aantal = 0;

					//d($_SESSION['adressen']);
					foreach ($_SESSION['adressen'] as $key => &$adres) {
						// Alleen adressen die niet expliciet zijn uitgezet, worden gekoppeld
						// aan de opdracht; de overige blijven beschikbaar voor hergebruik.
						if ($adres['verzenden'] != 'off') {
							$mailing_namen[] = $adres['naam'];
							$smailingId_FK = $mailingId_FK;
							$snaam = $adres['naam'];
							$svoornaam = $adres['voornaam'];
							$semail = mailingNormaliseerEmail((string) $adres['email']);
							$scursus = $adres['cursus'];
							$spassword = $adres['password'];
							$sid = $adres['DlnmrId'];
							$skenmerk = bin2hex(random_bytes(8));
							//d($sid, $adres, $oStmt);
							$oStmt->execute();
							$mailing_aantal++;
						} else unset($adres);
					}
				} // if (isset($_SESSION['adressen']))

				$updateSQL = sprintf(
					"UPDATE messages SET subject=%s, message=%s, afzender=%s, datum=NOW() 
	WHERE messageId=%s",
					GetSQLValueString($_POST['subject'], "text"),
					GetSQLValueString($_POST['message'], "text"),
					GetSQLValueString($afzender, "text"),
					GetSQLValueString($_SESSION['messageId'], "int")
				);

				exec_query($updateSQL);

				$query_messages = "SELECT * FROM messages WHERE messageId = {$_SESSION['messageId']}";
				$nieuwsbrief = select_query($query_messages, 1);

				if (isset($mailingId_FK)) {
					$mailingId_FK = (int) $mailingId_FK;
					mailingInWachtrij($db, $mailingId_FK);
					header('Location: /mailing/verzend_voortgang.php?mailing=' . $mailingId_FK, true, 303);
					exit;
				}
				break; // einde verzend mailing
		}

		// Toon standaard alleen recente nieuwsbrieven; een ingevulde zoekterm vervangt
		// dit tijdsfilter zodat ook oudere concepten op onderwerp terug te vinden zijn.

		$where = 'DATE(datum) > SUBDATE(CURDATE(), INTERVAL 2 YEAR)';
		if (isset($_POST['zoek_subject']) and is_string($_POST['zoek_subject']) and $_POST['zoek_subject'] != '') $where = 'subject LIKE ' . GetSQLValueString('%' . $_POST['zoek_subject'] . '%', 'text');
		$berichten_open = isset($_POST['zoek_nieuwsbrieven']);

			?>
<!DOCTYPE HTML>
<html>

<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="apple-touch-icon" sizes="180x180"
		href="https://pellegrina.net/mailing/apple-touch-icon.png">
	<link rel="icon" type="image/png" sizes="32x32"
		href="https://pellegrina.net/mailing/favicon-32x32.png">
	<link rel="icon" type="image/png" sizes="16x16"
		href="https://pellegrina.net/mailing/favicon-16x16.png">
	<link rel="mask-icon"
		href="https://pellegrina.net/mailing/safari-pinned-tab.svg"
		color="#5bbad5">
	<link rel="shortcut icon" href="https://pellegrina.net/mailing/favicon.ico">
	<meta name="msapplication-TileColor" content="#da532c">
	<meta name="msapplication-config"
		content="https://pellegrina.net/mailing/browserconfig.xml">
	<meta name="theme-color" content="#ffffff">
	<title>LP message mailer</title>
	<link rel="stylesheet" href="/css/pellegrina_stijlen.css" type="text/css">
	<script src="https://cdn.ckeditor.com/4.22.1/full-all/ckeditor.js"></script>
	<script src="./main.js"></script>
	<script type="text/javascript">
		function initializeMessageEditor() {
			var message = document.querySelector('#message');
			if (!message) return;
			var form = document.getElementById('formulier');
			var originalHtml = message.value;
			var editor = CKEDITOR.replace(message, {
				language: 'nl',
				versionCheck: false,
				allowedContent: true,
				disallowedContent: '',
				extraPlugins: 'uploadimage',
				removePlugins: 'easyimage,exportpdf,scayt,wsc',
				// Geplakte of gesleepte afbeeldingen worden naar /mailing-img/
				// geüpload en als absolute URL in de mail opgenomen.
				uploadUrl: '/mailing/upload_image.php?responseType=json',
				filebrowserImageUploadUrl: '/mailing/upload_image.php',
				toolbarCanCollapse: true,
				toolbar: [{
					name: 'document',
					items: ['Source', '-', 'Save', 'NewPage',
						'Preview', 'Print', 'Templates'
					]
				}, {
					name: 'clipboard',
					items: ['Cut', 'Copy', 'Paste', 'PasteText',
						'PasteFromWord', '-', 'Undo', 'Redo'
					]
				}, {
					name: 'editing',
					items: ['Find', 'Replace', '-', 'SelectAll']
				}, {
					name: 'forms',
					items: ['Form', 'Checkbox', 'Radio',
						'TextField', 'Textarea', 'Select',
						'Button', 'ImageButton', 'HiddenField'
					]
				}, '/', {
					name: 'basicstyles',
					items: ['Bold', 'Italic', 'Underline', 'Strike',
						'Subscript', 'Superscript', '-',
						'RemoveFormat', 'CopyFormatting'
					]
				}, {
					name: 'paragraph',
					items: ['NumberedList', 'BulletedList', '-',
						'Outdent', 'Indent', '-', 'Blockquote',
						'CreateDiv', '-', 'JustifyLeft',
						'JustifyCenter', 'JustifyRight',
						'JustifyBlock', '-', 'BidiLtr',
						'BidiRtl', 'Language'
					]
				}, {
					name: 'links',
					items: ['Link', 'Unlink', 'Anchor']
				}, {
					name: 'insert',
					items: ['Image', 'Table', 'HorizontalRule',
						'Smiley', 'SpecialChar', 'PageBreak',
						'Iframe'
					]
				}, '/', {
					name: 'styles',
					items: ['Styles', 'Format', 'Font', 'FontSize']
				}, {
					name: 'colors',
					items: ['TextColor', 'BGColor']
				}, {
					name: 'tools',
					items: ['Maximize', 'ShowBlocks', 'ShowBorders']
				}, {
					name: 'about',
					items: ['About']
				}]
			});
			editor.on('instanceReady', function() {
				editor.resetDirty();

				function updateMessageBeforeSubmit() {
					if (!editor.checkDirty()) message.value = originalHtml;
					else editor.updateElement();
				}
				form.addEventListener('submit', updateMessageBeforeSubmit);
				form.submit = function() {
					updateMessageBeforeSubmit();
					HTMLFormElement.prototype.submit.call(form);
				};
			});
		}
		document.addEventListener('DOMContentLoaded', initializeMessageEditor);
		var afmeldTaal = 'nl';

		function wisselAfmeldTaal() {
			afmeldTaal = afmeldTaal === 'nl' ? 'en' : 'nl';
			document.getElementById('afmeld_taal').textContent = 'Afmeldlink: ' + (
				afmeldTaal === 'nl' ? 'Nederlands' : 'English');
		}

		function voegAfmeldlinkToe() {
			var tekst = afmeldTaal === 'nl' ? 'Afmelden voor mailings' :
				'Unsubscribe from mailings';
			var html =
				'<p><a href="https://pellegrina.net/algemeen/afmelden.php?token={afmeldtoken}&amp;lang=' +
				afmeldTaal + '">' + tekst + '</a></p>';
			var editor = typeof CKEDITOR !== 'undefined' && CKEDITOR.instances
				.message;
			if (editor && editor.status !== 'ready') {
				window.alert(
					'De editor wordt nog geladen. Probeer het zo opnieuw.');
				return;
			}
			if (editor) {
				if (editor.mode === 'wysiwyg') editor.insertHtml(html);
				else editor.setData(editor.getData() + html);
			} else {
				document.getElementById('message').value += html;
			}
		}

		function toggleEditorFullscreen() {
			var messageArea = document.getElementById('message_area');
			var button = document.getElementById('message_fullscreen_toggle');
			var fullscreen = messageArea.classList.toggle('editor-fullscreen');
			button.setAttribute('aria-pressed', fullscreen ? 'true' : 'false');
			button.textContent = fullscreen ? 'Terug naar overzicht' :
				'Editor volledig scherm';
		}
		document.addEventListener('keydown', function(event) {
			var messageArea = document.getElementById('message_area');
			if (event.key === 'Escape' && messageArea && messageArea
				.classList.contains('editor-fullscreen')) {
				toggleEditorFullscreen();
			}
		});

		function Selecteer(code, Nr) {
			switch (code) {
				case 'a':
					document.getElementById('selectie').value = 'alles';
					document.getElementById('formulier').submit();
					break;
				case 'n':
					document.getElementById('selectie').value = 'niet-ingeschreven';
					document.getElementById('formulier').submit();
					break;
				case 'g':
					document.getElementById('selectie').value = 'google';
					document.getElementById('outlook').className = '';
					document.getElementById('formulier').submit();
					break;
				case 'o':
					document.getElementById('selectie').value = 'outlook';
					document.getElementById('outlook').className = '';
					document.getElementById('formulier').submit();
					break;
				case 'v':
					document.getElementById('selectie').value = 'csv';
					document.getElementById('outlook').className = '';
					document.getElementById('formulier').submit();
					break;
				case 'l':
					document.getElementById('selectie').value = 'distributielijst';
					document.getElementById('outlook').className = '';
					document.getElementById('formulier').submit();
					break;
				case 'f':
					document.getElementById('selectie').value = 'emails';
					document.getElementById('outlook').className = '';
					document.getElementById('formulier').submit();
					break;
				case 'd':
					document.getElementById('selectie').value = 'access';
					document.getElementById('outlook').className = '';
					document.getElementById('formulier').submit();
					break;
				case 'lp-nl':
					document.getElementById('selectie').value = 'lp-nl';
					document.getElementById('formulier').submit();
					break;
				case 'lp-eng':
					document.getElementById('selectie').value = 'lp-eng';
					document.getElementById('formulier').submit();
					break;
				case 'utrecht':
					document.getElementById('selectie').value = 'utrecht';
					document.getElementById('formulier').submit();
					break;
				case 'culemborg':
					document.getElementById('selectie').value = 'culemborg';
					document.getElementById('formulier').submit();
					break;
				case 'arnhem':
					document.getElementById('selectie').value = 'arnhem';
					document.getElementById('formulier').submit();
					break;
				case 'afoort':
					document.getElementById('selectie').value = 'afoort';
					document.getElementById('formulier').submit();
					break;
				case 'postcodegebied':
					document.getElementById('selectie').value = 'postcodegebied';
					document.getElementById('formulier').submit();
					break;
				case 'groep':
					var taal = document.querySelector('input[name="taal"]:checked');
					if (taal && taal.value === '1') {
						alert(
							'Kies eerst NL, niet NL of alles; taalkeuze "test" gebruikt geen Contacts-groepen.');
						return;
					}
					document.getElementById('selectie').value = 'groep';
					document.getElementById('formulier').submit();
					break;
				case 'p':
					document.getElementById('cursusId').value = Nr;
					document.getElementById('selectie').value = 'project';
					document.getElementById('formulier').submit();
					break;
				case 'c':
					document.getElementById('cursusId').value = Nr;
					document.getElementById('selectie').value = 'cursus';
					document.getElementById('formulier').submit();
					break;
			}
		}

		function selecteerCursusJaar(jaar) {
			document.getElementById('cursusJaar').value = jaar;
		}

		function messageZoek(Nr) {
			document.getElementById('messageId').value = Nr;
			document.getElementById('formulier').submit();
		}

		function switchAll() {
			for (var j = 0; j < <?php echo ($aantal > 0 ? $aantal : 0); ?>; j++) {
				box = eval("document.formulier.C" + j);
				box.checked = !box.checked;
			}
		}

		function GP_popupConfirmMsg(msg) { //v1.0
			document.MM_returnValue = confirm(msg);
		}

		function klapdiensten(id) {
			if (document.getElementById(id)) {
				var cont = document.getElementById(id).style;
				if (cont.display == "block") {
					cont.display = "none";
				} else {
					cont.display = "block";
				}
				return false;
			} else {
				return true;
			}
		}

		function toggleBerichten() {
			var wrapper = document.getElementById('berichten_wrapper');
			var knop = document.getElementById('berichten_openen');
			var kop = document.getElementById('berichten_header');
			var geopend = wrapper.classList.toggle('berichten_open');
			knop.setAttribute('aria-expanded', geopend ? 'true' : 'false');
			kop.setAttribute('aria-expanded', geopend ? 'true' : 'false');
			if (geopend) {
				positioneerBerichten();
			}
		}

		function wisNieuwsbriefZoekterm() {
			var zoekveld = document.getElementById('zoek_subject');
			zoekveld.value = '';
			zoekveld.focus();
		}

		function positioneerBerichten() {
			var wrapper = document.getElementById('berichten_wrapper');
			var knop = document.getElementById('berichten_openen');
			var knopPositie = knop.getBoundingClientRect();
			var afmetingen = wrapper.getBoundingClientRect();
			wrapper.style.top = Math.max(10, Math.min(knopPositie.bottom + 4, window.innerHeight - afmetingen.height - 10)) + 'px';
			wrapper.style.left = Math.max(10, Math.min(knopPositie.left, window.innerWidth - afmetingen.width - 10)) + 'px';
		}
		document.addEventListener('DOMContentLoaded', function() {
			if (document.getElementById('berichten_wrapper').classList
				.contains('berichten_open')) {
				positioneerBerichten();
			}
		});

		function sluitMailingResultaat() {
			var resultaat = document.querySelector('.mailing-result');
			if (resultaat) resultaat.remove();
		}
	</script>
	<link
		href='https://fonts.googleapis.com/css?family=Ubuntu:400,700,400italic,700italic&subset=latin,latin-ext'
		rel='stylesheet' type='text/css'> <?php include_once($_SERVER['DOCUMENT_ROOT'] . '/includes/jquery_opdrachten.php');
											?> <style type="text/css">
		<!--
		html,
		body {
			height: 100%;
			overflow: hidden;
		}

		body {
			padding: 0 10px;
		}

		#mailing_logout_form {
			display: flex;
			justify-content: flex-end;
			gap: 8px;
			margin-bottom: 8px;
		}

		#mailing_logout_form a,
		#mailing_logout_form button {
			padding: 6px 12px;
			border: 1px solid #378dbf;
			border-radius: 4px;
			background: #d1e5f1;
			color: #003465;
			font: inherit;
			cursor: pointer;
			text-decoration: none;
		}

		#mailing_logout_form a:hover,
		#mailing_logout_form a:focus-visible,
		#mailing_logout_form button:hover,
		#mailing_logout_form button:focus-visible {
			background: #82bada;
		}

		.google-contacts-status {
			display: inline-block;
			padding: 0 0.3em;
			border-radius: 50%;
			background: #18752d;
			color: #fff;
			font-size: 0.85em;
		}

		.mailing-result {
			position: fixed;
			top: 10px;
			left: 10px;
			right: 10px;
			z-index: 20;
			max-width: 1100px;
			max-height: calc(100vh - 20px);
			margin: 0 auto;
			background: #fff;
			border: 1px solid #999;
			box-shadow: 0 2px 8px rgba(0, 0, 0, .25);
		}

		.mailing-result-actions {
			display: flex;
			align-items: center;
			flex-wrap: wrap;
			gap: 12px;
			padding: 12px 96px 12px 12px;
			background: #eee;
			border-bottom: 1px solid #999;
		}

		.mailing-result-actions a {
			white-space: nowrap;
		}

		.mailing-result-close {
			position: absolute;
			top: 10px;
			right: 10px;
			z-index: 1;
		}

		.mailing-result-names {
			display: grid;
			grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
			gap: 4px 16px;
			max-height: calc(100vh - 84px);
			overflow-y: auto;
			padding: 12px;
		}

		.mailing-result-names span {
			overflow-wrap: anywhere;
		}

		@media (max-width: 600px) {
			.mailing-result-actions {
				flex-wrap: wrap;
			}

			.mailing-result-names {
				grid-template-columns: 1fr;
				max-height: calc(100vh - 132px);
			}
		}

		#links {
			float: left;
			width: 50%;
			overflow: hidden;
		}

		.toets {
			font-size: 70%;
			color: #FF0000;
		}

		.kolom {
			float: left;
			margin-left: 2px;
			width: 19%;
			font-size: 65%;
		}

		div#outlookveld {
			display: none;
		}

		div#attachments {
			display: none;
		}

		table#berichten {
			width: 100%;
		}

		.wis-zoekterm {
			color: #c00;
			font-size: 1.2em;
			font-weight: bold;
			line-height: 1;
		}

		div#berichten_wrapper {
			display: none;
			position: fixed;
			z-index: 10;
			width: min(600px, calc(100vw - 20px));
			max-height: calc(100vh - 20px);
			background: #fff;
			border: 1px solid #999;
			box-shadow: 0 2px 8px rgba(0, 0, 0, .25);
		}

		#berichten_header {
			display: block;
			width: 100%;
			padding: 8px;
			border: 0;
			background: #eee;
			color: inherit;
			font: inherit;
			font-weight: bold;
			text-align: left;
			cursor: pointer;
		}

		#berichten_inhoud {
			display: none;
			max-height: 80vh;
			overflow: auto;
		}

		#berichten_wrapper.berichten_open #berichten_inhoud {
			display: block;
		}

		#berichten_wrapper.berichten_open {
			display: block;
		}

		@media (max-width: 600px) {
			div#berichten_wrapper {
				width: calc(100vw - 20px);
			}

			#berichten_inhoud {
				max-height: calc(100vh - 100px);
			}
		}

		div#message_area {
			z-index: 1;
			display: block;
			width: 100%;
			height: 100vh;
			box-sizing: border-box;
			overflow-x: hidden;
			overflow-y: auto;
		}

		#message_area .ck-editor {
			display: flex;
			flex-direction: column;
			width: 100%;
			height: calc(100vh - 260px);
			min-height: 300px;
		}

		#message_area .ck-editor__main {
			min-height: 0;
			flex: 1;
		}

		#message_area .ck-editor__editable_inline {
			height: 100%;
			min-height: 0;
			overflow-y: auto;
		}

		#message_area.editor-fullscreen {
			position: fixed;
			inset: 0;
			z-index: 1000;
			display: flex;
			flex-direction: column;
			gap: 8px;
			width: auto;
			height: 100vh;
			height: 100dvh;
			padding: 8px;
			background: #fff;
			overflow: hidden;
		}

		#message_area.editor-fullscreen> :not(#message_fullscreen_toggle):not(#afmeld_controls):not(.cke) {
			display: none;
		}

		#message_area.editor-fullscreen>#message_fullscreen_toggle {
			align-self: flex-start;
			flex: none;
		}

		#message_area.editor-fullscreen>.cke {
			display: flex;
			flex: 1;
			flex-direction: column;
			width: 100%;
			min-height: 0;
		}

		#message_area.editor-fullscreen .cke_inner {
			display: flex;
			flex: 1;
			flex-direction: column;
			min-height: 0;
		}

		#message_area.editor-fullscreen .cke_contents {
			flex: 1;
			height: auto !important;
			min-height: 0;
		}

		#message_area.editor-fullscreen .cke_contents iframe {
			height: 100% !important;
		}

		@media (max-width: 700px) {
			html,
			body {
				height: auto;
				overflow-x: hidden;
				overflow-y: auto;
			}

			#mailing_logout_form {
				flex-wrap: wrap;
			}

			#message_area:not(.editor-fullscreen) {
				height: auto;
				overflow: visible;
			}

			#message_area input[type="text"],
			#message_area input[type="file"],
			#message_area textarea {
				max-width: 100%;
				box-sizing: border-box;
			}

			#message_area #subject,
			#message_area #outlook {
				width: 100%;
			}

			#message_area button,
			#message_area input[type="submit"] {
				min-height: 36px;
				margin-block: 2px;
			}

			#message_area .cke {
				max-width: 100%;
			}

			#message_area .cke_top {
				max-width: 100%;
				overflow-x: auto;
			}

			#message_area.editor-fullscreen .cke_top {
				max-height: 35vh;
				max-height: 35dvh;
				overflow: auto;
			}

			.ontvanger-selectie,
			.ontvanger-selectie tbody {
				display: block;
				width: 100%;
			}

			.ontvanger-selectie tr {
				display: flex;
				flex-wrap: wrap;
			}

			.ontvanger-selectie td {
				display: block;
			}

			.ontvanger-selectie td:last-child {
				flex: 1 1 100%;
				min-width: 0;
			}

			#outlookveld table,
			#attachments table {
				width: 100%;
				table-layout: fixed;
			}

			#attachments th:first-child {
				width: 25%;
			}

			#attachments input[type="file"] {
				width: 100%;
			}

			.kolom {
				float: none;
				width: 100%;
				font-size: 90%;
				overflow-wrap: anywhere;
			}
		}
		-->
	</style>
</head>

<body>
	<form id="mailing_logout_form" method="post" action="/mailing/mailing.php">
		<input type="hidden" name="logout_csrf_token"
			value="<?= htmlspecialchars($_SESSION['mailing_logout_csrf'], ENT_QUOTES, 'UTF-8') ?>">
		<a href="statistiek_mailing.php" target="_blank" rel="noopener">Mailingstatistieken</a>
		<button type="submit" name="mailing_action"
			value="logout">Uitloggen</button>
	</form>
	<form action="<?php echo $editFormAction; ?>" method="post" name="formulier"
		id="formulier" enctype='multipart/form-data'>
		<?php if ($subject_warning) { ?> <p role="alert"
				class="subject-warning"> De nieuwsbrief is niet opgeslagen: vul
				eerst een onderwerp in. </p> <?php } ?> <div id="message_area">
			<strong>Subject:</strong>
			<input name="subject" type="text" id="subject" size="70"
				value="<?php echo htmlspecialchars(stripslashes($nieuwsbrief['subject']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
			<button type="button" id="berichten_openen"
				aria-expanded="<?php echo $berichten_open ? 'true' : 'false'; ?>"
				aria-controls="berichten_inhoud"
				onclick="toggleBerichten()">Opgeslagen nieuwsbrieven</button>
			<button type="button" id="message_fullscreen_toggle"
				aria-pressed="false" onclick="toggleEditorFullscreen()">Editor
				volledig scherm</button>
			<br>
			<textarea name="message"
				id="message"><?php echo htmlspecialchars(stripslashes($nieuwsbrief['message']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>
			<p id="afmeld_controls">
				<button type="button" id="afmeld_taal"
					onclick="wisselAfmeldTaal()">Afmeldlink: Nederlands</button>
				<button type="button" onclick="voegAfmeldlinkToe()">Afmeldlink
					invoegen</button>
			</p>
			<p>
				<input type="submit" name="submitten" value="Voeg toe">
				<input name="submitten" type="submit" id="submitten"
					value="Update">
				<input
					onClick="GP_popupConfirmMsg('Kan deze nieuwsbrief werkelijk verzonden worden?'); return document.MM_returnValue"
					name="submitten" type="submit" id="submitten"
					value="Verzend">
				<input name="submitten" type="submit" id="submitten"
					value="Maak leeg">
				<input
					onClick="GP_popupConfirmMsg('Kan deze nieuwsbrief werkelijk gewist worden?'); return document.MM_returnValue"
					name="submitten" type="submit" id="submitten"
					value="Wis nieuwsbrief">
				<input type="hidden" name="messageId" id="messageId"
					value="<?php echo $_POST['messageId']; ?>">
				<br>
				<input name="verzenden" type="checkbox" id="verzenden"
					value="Verzenden"> Daadwerkelijk verzenden <input name="CC"
					type="checkbox" id="CC" value="CC"
					<?php
					if (isset($_POST['CC']) and $_POST['CC'] == 'CC') echo 'checked'; ?>> met CC <input name="test"
					type="checkbox" id="test" value="test"
					<?php
					if (isset($_POST['test']) and $_POST['test'] == 'test') echo 'checked'; ?>> kopie naar "test" <input
					name="header" type="checkbox" id="header" value="uit"
					<?php
					if (isset($_POST['header']) and $_POST['header'] == 'uit') echo 'checked'; ?>> zonder header <label><br> Afzender: <input
						name="afzender" type="text" id="afzender" value="<?php if (isset($_POST['afzender']) and $_POST['afzender'] != '') echo $_POST['afzender'];
																			else echo 'La Pellegrina'; ?>">
				</label> ; <label>Mail-adres afzender: <input
						name="afzendermail" type="text" id="afzendermail" value="<?php if (isset($_POST['afzendermail']) and $_POST['afzendermail'] != '') echo $_POST['afzendermail'];
																					else echo 'info@pellegrina.net'; ?>">
				</label>
			</p>
			<hr>
			<h2>Verzend mailing aan deelnemers <small>[<a
						href="/mailing/google_contacts_callback.php">Google
						Contacts koppelen</a><?php if (google_contacts_is_linked()): ?>
						<span class="google-contacts-status" role="img"
							aria-label="Google Contacts-koppeling opgeslagen in deze sessie"
							title="Koppeling opgeslagen in deze sessie; toegang wordt bij gebruik gecontroleerd.">&#10003;</span>
					<?php endif; ?>]</small></h2>
			<table width="100%" class="w3-table-all ontvanger-selectie" border=1>
				<tr>
					<td><strong>taalkeuze:</strong></td>
					<td><input name="taal" type="radio" value="1" <?php if (isset($_POST['taal']) and ($_POST['taal'] == "1"))
																		echo 'checked';
																	elseif (empty($_POST['taal'])) echo 'checked'; ?>> test</td>
					<td><input type="radio" name="taal" value="2" <?php if (isset($_POST['taal']) and ($_POST['taal'] == "2"))
																		echo 'checked'; ?>> NL</td>
					<td><input type="radio" name="taal" value="3" <?php if (isset($_POST['taal']) and ($_POST['taal'] == "3"))
																		echo 'checked'; ?>> niet NL</td>
					<td><input type="radio" name="taal" value="4" <?php if (isset($_POST['taal']) and ($_POST['taal'] == "4"))
																		echo 'checked'; ?>> alles</td>
					<td><button ACCESSKEY="a" name="cursusNr" type="button"
							onClick="Selecteer('a')">alle deelnemers</button>
						<button ACCESSKEY="k" name="cursusNr" type="button"
							onClick="Selecteer('c', 1)">Cursus 1</button>
						<button name="cursusNr" type="button"
							onClick="Selecteer('c', 2)">Cursus 2</button>
						<button name="cursusJaarKnop" type="button"
							onClick="selecteerCursusJaar('2027')">2027</button>
						<button name="cursusJaarKnop" type="button"
							onClick="selecteerCursusJaar('2026')">2026</button>
						<button name="cursusJaarKnop" type="button"
							onClick="selecteerCursusJaar('2025')">2025</button>
						<button name="cursusNr" type="button"
							onClick="Selecteer('c', 3)">Cursus 3</button>
						<button ACCESSKEY="i" name="cursusNr" type="button"
							onClick="Selecteer('n')">nog niet ingeschreven
						</button>
						<button ACCESSKEY="s" name="cursusNr" type="button"
							onClick="Selecteer('lp-nl')">LaPel NL</button>
						<button name="cursusNr" type="button"
							onClick="Selecteer('lp-eng')">LaPel ENG</button>
						<button name="cursusNr" type="button"
							onClick="Selecteer('utrecht')">Utrecht e.o.</button>
						<button name="cursusNr" type="button"
							onClick="Selecteer('culemborg')">Culemborg
							e.o.</button>
						<button name="cursusNr" type="button"
							onClick="Selecteer('arnhem')">Arnhem e.o.</button>
						<button name="cursusNr" type="button"
							onClick="Selecteer('afoort')">A'foort e.o.</button>
					</td>
				</tr>
				<tr>
					<td><strong>instr./zang</strong></td>
					<td><input name="instrzang" type="radio" value="1" <?php if (isset($_POST['instrzang']) and ($_POST['instrzang'] == "1"))
																			echo 'checked';
																		elseif (empty($_POST['instrzang'])) echo 'checked'; ?>> alles
					</td>
					<td><input type="radio" name="instrzang" value="2" <?php if (isset($_POST['instrzang']) and ($_POST['instrzang'] == "2"))
																			echo 'checked'; ?>> instr.</td>
					<td><input type="radio" name="instrzang" value="3" <?php if (isset($_POST['instrzang']) and ($_POST['instrzang'] == "3"))
																			echo 'checked'; ?>> zang</td>
					<td> </td>
					<td><button name="cursusNr" type="button"
							onClick="Selecteer('postcodegebied')">Postcodegebied</button>,
						n.l. <input name="postcodegebied" type="text"
							id="postcodegebied"
							value="<?php echo $_POST['postcodegebied']; ?>"
							size="10">
						<span class="nadruk">*)</span>
						<button name="cursusNr" type="button"
							onClick="Selecteer('groep')">Contacts
							groep</button>, n.l. <input name="groep" type="text"
							id="groep" value="<?php echo $_POST['groep']; ?>"
							size="10">
						<button name="cursusNr" type="button"
							onclick="klapdiensten('outlookveld');">andere
							bestanden</button>
						<span class="nadruk">*) = gebied = xx-yy;
							xx2-yy2</span><br>
						<input type="hidden" name="cursusId" id="cursusId"
							value="<?php echo $_POST['cursusId']; ?>">
						<input type="hidden" name="cursusJaar" id="cursusJaar"
							value="<?php echo htmlspecialchars($cursusJaar, ENT_QUOTES, 'UTF-8'); ?>">
						<input type="hidden" name="selectie" id="selectie">
					</td>
				</tr>
			</table>
			<div id="outlookveld">
				<table width="50%" border="0" cellpadding="0">
					<tr>
						<td>plak hier de selectie:<br>
							<textarea name="outlook" id="outlook" cols="100"
								rows="6"><?php echo stripslashes($_POST['outlook']); ?></textarea>
						</td>
					</tr>
					<tr>
						<td><button ACCESSKEY="g" name="cursusNr" type="button"
								onClick="Selecteer('g')">selectie uit Google
								"Aan-veld"</button>
							<br>
							<button ACCESSKEY="o" name="cursusNr" type="button"
								onClick="Selecteer('o')">selectie uit Outlook
								rechtstreeks </button>
							<br>
							<button ACCESSKEY="v" name="cursusNr" type="button"
								onClick="Selecteer('v')">selectie uit Outlook
								CSV</button>
							<br>
							<button ACCESSKEY="l" name="cursusNr" type="button"
								onClick="Selecteer('l')">distributielijst uit
								Outlook</button>
							<br>
							<button ACCESSKEY="d" name="cursusNr" type="button"
								onClick="Selecteer('d')">CSV Email, naam,
								voornaam (Access)</button>
							<br>
							<button ACCESSKEY="f" name="cursusNr" type="button"
								onClick="Selecteer('f')">file met
								emails</button>
						</td>
					</tr>
				</table>
			</div>
			<p>In totaal <?php if (isset($aantal)) echo $aantal; ?>
				mail-adressen</p> <?php
									if (isset($aantal) and $aantal > 0) {
										$kolomlengte = intval(ceil($aantal / $aantal_kolommen));
										$key = 0;
										d($aantal, $aantal_kolommen, $kolomlengte);
										echo '<div class="kolom">';
										while ($key < $aantal) {
											$i = 0;
											while ($i < $kolomlengte and $key < $aantal) {
												echo '<input name="C' . $key . '" type="checkbox" ';
												if ($adressen[$key]['verzenden'] != 'off') echo 'checked';
												echo ' >&nbsp;' . $adressen[$key]['naam'] . '&nbsp;(' . $adressen[$key]['postcode'] . ' ' . $key . ')<br>';
												$i++;
												$key++;
												//d($i,$key);
											}
											if ($key < $aantal) echo "</div>{$ctrlf}<div class=\"kolom\">";
											else echo "</div>{$ctrlf}<p STYLE=\"clear: both\">&nbsp;</p>";
										}
									}
									?> <p>
				<label>
					<input name="alle" type="checkbox" id="alle" value="1"
						OnClick="switchAll()"> (de)selecteer alle namen</label>
			</p>
			<h2>
				<input type="checkbox" OnClick="klapdiensten('attachments')"
					name="attach_switch" id="attach_switch"> Attachments
				versturen
			</h2>
			<p>&nbsp;</p>
			<div id="attachments">
				<table border="1" cellpadding="4">
					<tr>
						<th scope="col">Naam:</th>
						<th scope="col">Bestand:</th>
					</tr> <?php $max_no_files = 5; // Hier wordt het maximumaantal afbeeldingen ingesteld.
							for ($i = 1; $i <= $max_no_files; $i++) {
								echo "<tr><td>File $i: </td><td>
<input type=file name='files[]' class='bginput'></td></tr>";
							}
							?>
				</table>
			</div>
		</div>
		</div>
		<div id="berichten_wrapper"
			class="<?php echo $berichten_open ? 'berichten_open' : ''; ?>">
			<button type="button" id="berichten_header"
				aria-expanded="<?php echo $berichten_open ? 'true' : 'false'; ?>"
				aria-controls="berichten_inhoud" onclick="toggleBerichten()">
				Opgeslagen nieuwsbrieven </button>
			<div id="berichten_inhoud">
				<table border="1" cellpadding="4" class="tablesorter"
					id="berichten">
					<thead>
						<tr>
							<th><label for="zoek_subject">Subject <span class="nadruk">(kies =
										Sh-Alt F)</span>:</label> <input type="text"
									name="zoek_subject" id="zoek_subject"
									accesskey="F"
									value="<?php
											if (isset($_POST['zoek_subject']) and is_string($_POST['zoek_subject']) and $_POST['zoek_subject'] != '') echo htmlspecialchars($_POST['zoek_subject'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
								<button type="button" class="wis-zoekterm"
									aria-label="Zoekterm wissen" title="Zoekterm wissen"
									onclick="wisNieuwsbriefZoekterm()">&times;</button>
									<input name="zoek_nieuwsbrieven"
										type="submit" id="zoek_nieuwsbrieven"
										value="zoek">
							</th>
							<th width="13%">Datum:</th>
							<th width="22%">Afzender:</th>
						</tr>
					</thead>
					<tbody> <?php
							$query_messages = "SELECT * FROM messages WHERE {$where} order by datum desc";
							$nieuwsbrieven = $db->Query($query_messages);
							foreach ($nieuwsbrieven as $nieuwsbrief_x) {
								$afzender = strrrchr($nieuwsbrief_x['afzender'], '#');
								$datum = strrrchr($nieuwsbrief_x['datum'], ' ');
							?> <tr>
								<td><a
										onClick="messageZoek(<?php echo $nieuwsbrief_x['messageId']; ?>)">
										<?php echo stripslashes($nieuwsbrief_x['subject']); ?></a>&nbsp;
								</td>
								<td><?php echo $datum; ?>&nbsp;</td>
								<td><?php echo $afzender; ?>&nbsp;</td>
							</tr> <?php
								}
									?> </tbody>
				</table>
			</div>
		</div>
	</form>
	<p><a href="https://pellegrina.net/privacyverklaring_website.htm">Privacy
			policy & Terms of Service</a></p>
</body>

</html> <?php ob_end_flush(); ?>