<?php
// stel php in dat deze fouten weergeeft
//ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once($_SERVER['DOCUMENT_ROOT'] . '/includes/includes2027.php');
require_once dirname(__DIR__) . '/includes/telefoonnummers.php';
require_once $_SERVER["DOCUMENT_ROOT"] . '/vendor/autoload.php';

use Pelago\Emogrifier\CssInliner;

require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/mailfuncties.inc.php';

Kint::$enabled_mode = false;

$locale = 'nl';

d($_REQUEST);

$booking_reference = $confirmation_reference ?? ($_GET['res'] ?? '');
if (!is_string($booking_reference) || !preg_match('/^[A-Za-z0-9_-]+$/', $booking_reference)) {
	http_response_code(400);
	exit('Ongeldige boekingsreferentie.');
}
$reference_sql = quote($booking_reference);
$deelnemer_query = "SELECT * FROM dlnmr d, adres a, inschrijving i WHERE i.random_id = {$reference_sql} AND d.AdresId_FK = a.AdresId AND d.DlnmrId = i.DlnmrId_FK";
d($deelnemer_query);
$dlnmr = select_query($deelnemer_query, 1);
d($dlnmr);
if (!$dlnmr) {
	http_response_code(404);
	exit('Inschrijving niet gevonden.');
}
if (preg_match('/^tr_[A-Za-z0-9]+$/', (string) ($dlnmr['Mollie_ID'] ?? ''))
	&& !in_array($dlnmr['betaalstatus'], ['paid', 'failed', 'expired', 'canceled'], true)) {
	if (!empty($confirmation_internal)) return;
	header('Refresh: 5');
	echo 'De betalingsstatus wordt verwerkt. Deze pagina wordt automatisch vernieuwd.';
	exit;
}

$adres_query = "SELECT CONCAT(a.adres, ', ', a.postcode, ' ', a.plaats, ', ', a.land) as adres FROM dlnmr d, adres a, inschrijving i WHERE i.random_id = {$reference_sql} AND d.AdresId_FK = a.AdresId AND d.DlnmrId = i.DlnmrId_FK";
$dlnmr['adres'] = select_query($adres_query, 0);
d($adres_query, $dlnmr['adres']);
$naam = $dlnmr['naam'];
$dlnmr['aanbetaling'] = euro($dlnmr['aanbet_bedrag']);

if (isset($dlnmr['CursusId_FK']) and $dlnmr['CursusId_FK'] != '') $cursus_query = "SELECT * FROM cursus WHERE CursusId = {$dlnmr['CursusId_FK']}";
else exit('Geen cursus geselecteerd');
$cursus = select_query($cursus_query, 1);

$cursus['datum_begin'] = format_datum_noyear($cursus['datum_begin'], $locale);
$cursus['datum_eind'] = format_datum($cursus['datum_eind'], $locale);
$cursus['datum_beslissing'] = format_datum_short($cursus['datum_beslissing'], $locale);
$cursus['datum_betaling'] = format_datum_short($cursus['datum_betaling'], $locale);
$cursus['inschrijfgeld'] = euro($cursus['inschrijfgeld']);

$instrumenten = select_query("SELECT * FROM instr ORDER BY id ASC");
foreach ($instrumenten as $row) {
	$instrumententabel[$row['id']] = $row['nl'];
}

$ins = explode(', ', trim($dlnmr['instr']));
$zangst = explode(', ', trim($dlnmr['zangstem']));
unset($instr);
unset($zangstem);
foreach ($ins as $in) if ($in >= 100) $instr[] = $instrumententabel[$in];
foreach ($zangst as $zangs) if ($zangs < 100) $zangstem[] = $instrumententabel[$zangs];
if (isset($instr)) $instrumentenlijst = implode(', ', $instr);
if (isset($zangstem)) $zangstem = implode(', ', $zangstem);

d($instrumenten, $instrumentenlijst, $deelnemer_query, $dlnmr, $cursus_query, $cursus, $instrumententabel, $ins, $zangstem, $cursus_offset);

// gegevens voor het mailtje:
$to = stripslashes($dlnmr['email']);
$subject = "Inschrijving voor La Pellegrina zomercursus '{$cursus['cursusnaam_nl']}'";
$telefoon = telefoonSamenvoegen($dlnmr['telefoon'] ?? '', $dlnmr['mobiel'] ?? '');

// maak de tekst van het emailbericht aan:
$message =
	<<<MESSAGE
	<p>Beste {$dlnmr['voornaam']},</p>
	<p>Bedankt voor je inschrijving voor de zomerschool <strong>{$cursus['cursusnaam_nl']}</strong>, die zal plaatsvinden op {$cursus['cursusplaats_nl']}, van {$cursus['datum_begin']} tot en met {$cursus['datum_eind']}. De volgende gegevens zijn geregistreerd:</p>\n
	<ul>
		<li>Naam: {$dlnmr['naam']}</li>
		<li>Inschrijving nr.: {$dlnmr['InschId']}</li>
		<li>Adres: {$dlnmr['adres']}</li>
		<li>Tel. {$telefoon}</li>
MESSAGE;

if (!empty($dlnmr['oost'])) {
	$message .= "<li>Je hebt je aangemeld voor het gereduceerde CE/CZ-tarief.</li>\n";
}

if (!empty($dlnmr['student'])) {
	$message .= "<li>Je hebt aangegeven dat je student en/of jonger dan 36 jaar bent.</li>\n";
}

if (isset($dlnmr['instrumentalist']) and $dlnmr['instrumentalist'] > 0) {
	$message .= "<li>Je hebt je geregistreerd als instrumentalist, met instrument(en): {$instrumentenlijst}.</li>\n";
}

if (isset($dlnmr['zanger']) and $dlnmr['zanger'] > 0) {
	$message .= "<li>Je hebt je geregistreerd als zanger, met stemsoort {$zangstem}.</li>\n";
}

if (isset($dlnmr['solozanger']) and $dlnmr['solozanger'] > 0) {
	$message .= "<li>Je hebt je geregistreerd als solozanger, met stemsoort  {$zangstem}.</li>\n";
}

if (isset($dlnmr['toehoorder']) and $dlnmr['toehoorder'] > 0) {
	$message .= "<li>Je hebt je geregistreerd als toehoorder.</li>\n";
}

if (isset($dlnmr['eenpersoons']) and $dlnmr['eenpersoons'] > 0 && $dlnmr['CursusId_FK'] - $cursus_offset == 1) {
	$message .= "<li>Je hebt een eenpersoonskamer in het conservatorium gereserveerd. Het aantal is er beperkt. Ze zullen worden toegewezen na de definitieve toelating op {$cursus['datum_beslissing']}, in volgorde van inschrijving.</li>\n";
}

if (isset($dlnmr['eenpersoons']) and $dlnmr['eenpersoons'] > 0 && $dlnmr['CursusId_FK'] - $cursus_offset == 2) {
	$message .= "<li>Je hebt een eenpersoonskamer in het Gastenverblijf gereserveerd. Het aantal is er beperkt. Ze zullen worden toegewezen na de definitieve toelating op {$cursus['datum_beslissing']}, in volgorde van inschrijving.</li>\n";
}

if (isset($dlnmr['hotel_1pp']) and $dlnmr['hotel_1pp'] > 0) {
	$message .= "<li>Je hebt een eenpersoonskamer in het Poortgebouw gereserveerd. Het aantal is er beperkt. Ze zullen worden toegewezen na de definitieve toelating op {$cursus['datum_beslissing']}, in volgorde van inschrijving.</li>\n";
}

if (isset($dlnmr['hotel_2pp']) and $dlnmr['hotel_2pp'] > 0) {
	$message .= "<li>Je hebt een plaats in een tweepersoonskamer met eigen sanitair in het Poortgebouw gereserveerd. Het aantal kamers is er beperkt. Ze zullen worden toegewezen na de definitieve toelating op {$cursus['datum_beslissing']}, in volgorde van inschrijving.</li>\n";
}

if (isset($dlnmr['kamperen']) and $dlnmr['kamperen'] > 0) {
	$message .= "<li>Je wilt kamperen in de kloostertuin. Het aantal plekken is beperkt. Ze zullen worden toegewezen na de definitieve toelating op {$cursus['datum_beslissing']}, in volgorde van aanmelding.</li>\n";
}

if (isset($dlnmr['eigen_acc']) and $dlnmr['eigen_acc'] > 0) {
	$message .= "<li>Je hebt aangegeven dat je zelf je accommodatie wilt regelen. Neem hiervoor zelf contact op met een accommodatie. Het is raadzaam niet te lang te wachten.</li>\n";
}

if (isset($dlnmr['diner']) and $dlnmr['diner'] > 0) {
	$message .= "<li>Je hebt aangegeven dat je zelf je accommodatie regelt en gebruik wilt maken van het gezamenlijke avondeten.</li>\n";
}

if (isset($dlnmr['acc_wens']) and $dlnmr['acc_wens'] > 0) {
	$tmp = stripslashes($dlnmr['acc_wens']);
	$message .= "<li>Je speciale wensen voor accommodatie zijn: {$tmp}</li>\n";
}

if (isset($dlnmr['opmerkingen']) and $dlnmr['opmerkingen'] > 0) {
	$tmp = stripslashes($dlnmr['opmerkingen']);
	$message .= "<li>Je overige opmerkingen zijn: {$tmp}</li>\n";
}

$message .= "</ul>";

switch ($dlnmr['betaalstatus']) {
	case 'paid':
		$message .= "<p>We hebben je aanbetaling ontvangen op onze rekening. Als die betaling is gedaan met een bankrekening is het volledige bedrag van {$cursus['inschrijfgeld']} ontvangen. NB. als de betaling is gedaan met een creditcard, heeft de creditcard-maatschappij daarvan een commissie van ca. 3&nbsp;%  afgetrokken. Dit verrekenen we met de volgende betaling.</p>\n";
		break;
	case 'transfer':
		$message .= "<p>Je inschrijving wordt direct verwerkt als we de betaling van de aanbetaling hebben ontvangen op onze bankrekening <strong>NL60 BUNQ 2177 4957 25</strong> ten name van La Pellegrina, Utrecht. Voor bankoverschrijvingen van buiten de EU: BIC BUNQ NL2A. De aanbetaling bedraagt {$cursus['inschrijfgeld']} of de helft van het totaal verschuldigde cursusbedrag als dat lager is dan {$cursus['inschrijfgeld']} </p>\n";
		break;
	case 'failed':
	case 'expired':
	case 'canceled':
		$message .= "<p>Je betaling via Mollie is niet geslaagd. We hebben je aanbetaling niet ontvangen. Je inschrijving wordt verwerkt zodra we de aanbetaling van {$cursus['inschrijfgeld']} hebben ontvangen op rekening <strong>NL60 BUNQ 2177 4957 25</strong> ten name van La Pellegrina, Utrecht (BIC BUNQ NL2A). Neem bij vragen contact op met <a href=\"mailto:aanmelding@pellegrina.net\">aanmelding@pellegrina.net</a>.</p>\n";
		break;
	default:
		$message .= "<p>We hebben je aanbetaling nog niet bevestigd.<br>
			Je inschrijving wordt direct verwerkt als we de betaling van de aanbetaling van {$cursus['inschrijfgeld']} hebben ontvangen op onze bankrekening <strong>NL60 BUNQ 2177 4957 25</strong> ten name van La Pellegrina, Utrecht. Voor bankoverschrijvingen van buiten de EU: BIC BUNQ NL2A. Tsjechische deelnemers kunnen hun aanbetaling in CZK overmaken op <strong>rekening 375170575/0300 van ČSOB</strong> ten name van Horringa Dirk Johannes.</p>\n";
		break;
}

$message .=
	<<<MESSAGE
	<p>Omdat bij het samenstellen van de groep wordt gekeken naar een evenwichtig geheel qua bezetting en niveau, kan definitieve bevestiging van deelname pas later, uiterlijk op {$cursus['datum_beslissing']}, gegeven worden. Als je niet geplaatst zou kunnen worden, ontvang je uiteraard je aanbetaling terug. Het volledige cursusgeld moet uiteindelijk betaald zijn uiterlijk op {$cursus['datum_betaling']}.</p>
	<p>Als je je wilt <b>inschrijven voor meer dan één project </b>, vul dan voor elk project het formulier in. Als je je persoonlijke inlogcode &quot;<strong>{$dlnmr['password']}</strong>&quot; invult onder &quot;zoek de gegevens van vorig jaar&quot; en op de knop klikt, wordt het formulier vooraf gevuld met je persoonlijke gegevens. <b>Gebruik het formulier niet met je persoonlijke inlogcode voor iemand anders,</b> want dan wordt de informatie beschadigd.</p>
	<p>Muzikale groeten,</p>
	<p>Dirkjan Horringa<br>
	<em>La Pellegrina</em>
	</p>
MESSAGE;

$message .= '<p class="facebook">P.S. Wist je dat <em>La Pellegrina</em> ook actief is op Facebook? <a title="La Pellegrina op Facebook" href="https://www.facebook.com/pellegrina.net" target="_blank"><img src="https://www.pellegrina.net/Images/Logos/facebook_logo.png" alt="La Pellegrina op Facebook" width="25" height="25" class="geenlijn w3-image"></a> <a title="La Pellegrina op facebook" href="http://www.facebook.com/pellegrina.net" target="_blank">www.facebook.com/pellegrina.net</a>. We zijn erg blij als je op de \'Vind ik leuk\' knop klikt en het cursusnieuws deelt met je muzikale vrienden</p>';


$mail_text_file = ($_SERVER['DOCUMENT_ROOT'] . '/bevestiging/briefhoofd_NL.htm');
$mail_text = file_get_contents($mail_text_file);

$mail_text = str_replace("</html>", stripslashes($message) . "</body></html>", $mail_text);

d($to, $naam, $subject, $mail_text);

$mail_sent_dir = $_SERVER['DOCUMENT_ROOT'] . '/mail_sent';
$mail_sent_file = $booking_reference !== '' ? $mail_sent_dir . '/' . $booking_reference . '.sent' : '';
$mollie_id = (string) ($dlnmr['Mollie_ID'] ?? '');
$is_mollie_registration = preg_match('/^tr_[A-Za-z0-9]+$/', $mollie_id) === 1;
$payment_confirmation_file = $is_mollie_registration
	? $mail_sent_dir . '/payment-confirmation-' . preg_replace('/[^A-Za-z0-9_-]/', '', $mollie_id) . '.sent'
	: '';

$db_mail_already_sent = isset($dlnmr['dankmail_verzonden']) && !empty($dlnmr['dankmail_verzonden']) && $dlnmr['dankmail_verzonden'] !== '0000-00-00' && $dlnmr['dankmail_verzonden'] !== '0000-00-00 00:00:00' && $dlnmr['dankmail_verzonden'] !== '0';
$file_mail_already_sent = $mail_sent_file !== '' && file_exists($mail_sent_file);

$mail_already_sent = $db_mail_already_sent || $file_mail_already_sent
	|| ($payment_confirmation_file !== '' && file_exists($payment_confirmation_file));
$payment_mail_lock = false;
$payment_mail_lock_failed = false;

if ($mail_sent_file !== '' && !is_dir($mail_sent_dir) && !mkdir($mail_sent_dir, 0775, true) && !is_dir($mail_sent_dir)) {
	error_log('Map voor dankmailstatus kon niet worden aangemaakt.');
	if (!empty($confirmation_internal)) return;
	exit('De e-mail kon niet worden verzonden.');
}

if ($is_mollie_registration) {
	$payment_mail_lock = fopen($payment_confirmation_file . '.lock', 'c');
	if ($payment_mail_lock === false || !flock($payment_mail_lock, LOCK_EX)) {
		if (is_resource($payment_mail_lock)) fclose($payment_mail_lock);
		$payment_mail_lock = false;
		$payment_mail_lock_failed = true;
		error_log('Bevestigingsmail kon niet worden vergrendeld voor betaling ' . $mollie_id);
	} else {
		$mail_already_sent = file_exists($payment_confirmation_file)
			|| ($mail_sent_file !== '' && file_exists($mail_sent_file))
			|| LPconfirmationSent((int) $dlnmr['InschId']);
	}
}

// bericht ter bevestiging:
if ($payment_mail_lock_failed) {
	if (empty($confirmation_internal)) echo "De email is niet verzonden!<br>";
} elseif (!$mail_already_sent) {
	if (!empty($dlnmr) && !empty($to)) {
		$mail_verstuurd = LPmail($to, $naam, $subject, $mail_text, 'aanmelding@pellegrina.net', 'LP Aanmelding');
		if (!$mail_verstuurd) {
			error_log('Dankmail kon niet worden verzonden voor boeking ' . $booking_reference);
			if (empty($confirmation_internal)) echo "De email is niet verzonden!<br>";
		} else {
			$marker_saved = $mail_sent_file !== '' && file_put_contents($mail_sent_file, time(), LOCK_EX) !== false;
			$db_saved = false;
			if (isset($dlnmr['InschId']) && !empty($dlnmr['InschId'])) {
				$db_saved = exec_query("UPDATE inschrijving SET dankmail_verzonden = NOW() WHERE InschId = " . intval($dlnmr['InschId']));
			}
			if ($payment_confirmation_file !== '' && file_put_contents($payment_confirmation_file, date('c'), LOCK_EX) === false) {
				error_log('Bevestigingsmail verzonden maar Mollie-marker kon niet worden opgeslagen voor betaling ' . $mollie_id);
			}
			if (!$marker_saved || !$db_saved) error_log('Verzendstatus van dankmail kon niet volledig worden opgeslagen voor boeking ' . $booking_reference);
			$confirmation_success = $marker_saved || $db_saved;
		}
	} else {
		error_log('Ontvanger voor dankmail ontbreekt voor boeking ' . $booking_reference);
	}
} elseif ($mail_already_sent) {
	$confirmation_success = true;
}
if (is_resource($payment_mail_lock)) {
	flock($payment_mail_lock, LOCK_UN);
	fclose($payment_mail_lock);
}
if (!empty($confirmation_internal)) return;
if (empty($confirmation_success) && !$payment_mail_lock_failed && !empty($mail_verstuurd)) {
	echo "De verzendstatus van de e-mail kon niet worden opgeslagen.<br>";
}
?>
<!DOCTYPE HTML>
<html>

<head>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta charset="utf-8">
	<link rel="stylesheet" href="/css/pellegrina_stijlen.css" type="text/css">
	<title>Hartelijk dank voor je inschrijving!</title>
	<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/metatags+javascript.NL.php'; ?>
	<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/GA_code.php'; ?>
</head>

<body>
	<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/GA_tagmanager.php'; ?>
	<div id="inhoud">
		<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/header.NL.php'; ?>
		<div id="main"> <?php echo $message; ?> <h2> <a
					href="javascript: history.go(-1)">Terug</a></h2>
			<p>&nbsp;</p>
		</div>
	</div>
	<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php'; ?>
</body>

</html>