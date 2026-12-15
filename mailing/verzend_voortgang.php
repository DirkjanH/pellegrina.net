<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
date_default_timezone_set('Europe/Amsterdam');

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

function mailingVoortgangJson(int $status, array $response): void
{
	http_response_code($status);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($response, JSON_THROW_ON_ERROR);
	exit;
}

function mailingVoortgangGegevens(PDO $db, int $mailingId): array
{
	$stmt = $db->prepare('SELECT status, volgende_poging, laatste_fout FROM mailing_verzendtaken WHERE mailing_id = ?');
	$stmt->execute([$mailingId]);
	$taak = $stmt->fetch(PDO::FETCH_ASSOC);
	if ($taak === false) {
		throw new OutOfBoundsException('De mailing staat niet in de verzendwachtrij.');
	}

	$verzendStatus = mailingAfmeldVerzendStatus($db, $mailingId);
	$stmt = $db->prepare("SELECT COUNT(*) FROM mailing_adressen WHERE mailingId_FK = ? AND tijd_verzonden IS NOT NULL AND tijd_verzonden <> ''");
	$stmt->execute([$mailingId]);
	$verzonden = (int) $stmt->fetchColumn();
	$resterend = (int) ($verzendStatus['resterend'] ?? 0);
	$ongeldig = (int) ($verzendStatus['ongeldig'] ?? 0);
	$totaal = $verzonden + $resterend + $ongeldig;
	$afgehandeld = $verzonden + $ongeldig;
	$percentage = $totaal > 0 ? (int) round(($afgehandeld / $totaal) * 100) : 100;
	$retryAfter = 0;
	if ($taak['status'] === 'wacht') {
		$volgendeBlok = $db->query('SELECT volgende_blok FROM mailing_verzendklok WHERE id = 1')->fetchColumn();
		$volgendePoging = max(strtotime($taak['volgende_poging']), strtotime((string) $volgendeBlok));
		$retryAfter = max(0, $volgendePoging - time());
	}

	return [
		'ok' => true,
		'status' => $taak['status'],
		'verzonden' => $verzonden,
		'ongeldig' => $ongeldig,
		'totaal' => $totaal,
		'percentage' => $percentage,
		'opnieuw_na' => $retryAfter,
		'fout' => $taak['laatste_fout'],
	];
}

if (empty($_SESSION['mailing_authenticated'])) {
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		mailingVoortgangJson(401, ['ok' => false, 'error' => 'De beheersessie is verlopen. Meld je opnieuw aan.']);
	}
	http_response_code(401);
	exit('Meld je aan bij mailingbeheer om de voortgang te bekijken.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
	http_response_code(405);
	header('Allow: GET, POST');
	exit('Methode niet toegestaan.');
}

$mailingId = filter_var(
	$_GET['mailing'] ?? $_POST['mailing'] ?? null,
	FILTER_VALIDATE_INT,
	['options' => ['min_range' => 1]]
);
if ($mailingId === false || $mailingId === null) {
	if ($_SERVER['REQUEST_METHOD'] === 'POST') {
		mailingVoortgangJson(400, ['ok' => false, 'error' => 'Ongeldige mailing.']);
	}
	http_response_code(400);
	exit('Ongeldige mailing.');
}
$mailingId = (int) $mailingId;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$csrfToken = $_SESSION['mailing_send_csrf'] ?? null;
	$submittedToken = $_POST['csrf_token'] ?? '';
	if (!is_string($csrfToken) || !is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
		mailingVoortgangJson(403, ['ok' => false, 'error' => 'Ongeldige beveiligingstoken.']);
	}
	$actie = $_POST['actie'] ?? '';
	if (!is_string($actie) || !in_array($actie, ['voortgang', 'annuleren'], true)) {
		mailingVoortgangJson(400, ['ok' => false, 'error' => 'Ongeldige voortgangsaanvraag.']);
	}
	session_write_close();

	ini_set('max_execution_time', '0');
	require_once $_SERVER['DOCUMENT_ROOT'] . '/connections/connect_PDO.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/mailfuncties.inc.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/mailing_afmelden.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/mailing_verzenden.php';

	if ($actie === 'annuleren') {
		try {
			mailingAnnuleerWachtrij($db, $mailingId);
			mailingVoortgangJson(200, mailingVoortgangGegevens($db, $mailingId));
		} catch (PDOException $exception) {
			error_log('Mailing annuleren mislukt voor mailing ' . $mailingId . ': ' . $exception->getMessage());
			mailingVoortgangJson(500, ['ok' => false, 'error' => 'De mailing kon niet worden geannuleerd.']);
		} catch (RuntimeException $exception) {
			mailingVoortgangJson(409, ['ok' => false, 'error' => $exception->getMessage()]);
		} catch (Throwable $exception) {
			error_log('Mailing annuleren mislukt voor mailing ' . $mailingId . ': ' . $exception->getMessage());
			mailingVoortgangJson(500, ['ok' => false, 'error' => 'De mailing kon niet worden geannuleerd.']);
		}
	}

	try {
		mailingVerwerkWachtrij($db, static fn() => new LPmailer(), $mailingId);
		mailingVoortgangJson(200, mailingVoortgangGegevens($db, $mailingId));
	} catch (Throwable $exception) {
		error_log('Mailingvoortgang mislukt voor mailing ' . $mailingId . ': ' . $exception->getMessage());
		mailingVoortgangJson(500, [
			'ok' => false,
			'error' => $exception->getMessage(),
		]);
	}
}

if (($_GET['status'] ?? '') === '1') {
	session_write_close();
	require_once $_SERVER['DOCUMENT_ROOT'] . '/connections/connect_PDO.php';
	require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/mailing_afmelden.php';
	try {
		mailingVoortgangJson(200, mailingVoortgangGegevens($db, $mailingId));
	} catch (OutOfBoundsException $exception) {
		mailingVoortgangJson(404, ['ok' => false, 'error' => $exception->getMessage()]);
	} catch (Throwable $exception) {
		error_log('Mailingstatus niet beschikbaar voor mailing ' . $mailingId . ': ' . $exception->getMessage());
		mailingVoortgangJson(500, ['ok' => false, 'error' => 'De verzendstatus is tijdelijk niet beschikbaar.']);
	}
}

if (empty($_SESSION['mailing_send_csrf'])) {
	$_SESSION['mailing_send_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['mailing_send_csrf'];

require_once $_SERVER['DOCUMENT_ROOT'] . '/connections/connect_PDO.php';
$stmt = $db->prepare('SELECT subject FROM mailing_opdrachten WHERE mailingId = ?');
$stmt->execute([$mailingId]);
$subject = $stmt->fetchColumn();
if ($subject === false) {
	http_response_code(404);
	exit('Mailing bestaat niet.');
}
$stmt = $db->prepare('SELECT status FROM mailing_verzendtaken WHERE mailing_id = ?');
$stmt->execute([$mailingId]);
if (($taakStatus = $stmt->fetchColumn()) === false) {
	http_response_code(404);
	exit('De mailing staat niet in de verzendwachtrij.');
}
?>
<!DOCTYPE html>
<html lang="nl">

<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Mailing verzenden</title>
	<link rel="stylesheet" href="/css/pellegrina_stijlen.css">
	<style>
		.mailing-progress {
			max-width: 42rem;
			margin: 3rem auto;
			padding: 1.5rem;
		}

		.mailing-progress progress {
			display: block;
			width: 100%;
			height: 1.5rem;
			margin: 1rem 0;
		}

		.mailing-cancel {
			margin-bottom: 1rem;
			color: #a51f1f;
		}
	</style>
</head>

<body>
	<main class="w3-panel w3-card mailing-progress">
		<h1>Mailing wordt verzonden</h1>
		<p><?= htmlspecialchars((string) $subject, ENT_QUOTES, 'UTF-8') ?></p>
		<p id="verzend-status" role="status" aria-live="polite">Verzending wordt gestart…</p>
		<progress id="verzend-balk" max="100" value="0">0%</progress>
		<p id="verzend-aantal">Voortgang wordt opgehaald…</p>
		<?php if ($taakStatus === 'wacht'): ?>
			<button type="button" id="annuleer-verzending" class="mailing-cancel">Verzending annuleren</button>
		<?php endif; ?>
		<p><a href="statistiek_mailing.php?mailing=<?= $mailingId ?>">Naar de openingsstatistieken</a></p>
	</main>
	<script>
		(() => {
			const mailingId = <?= json_encode($mailingId, JSON_THROW_ON_ERROR) ?>;
			const csrfToken = <?= json_encode($csrfToken, JSON_THROW_ON_ERROR) ?>;
			const statusElement = document.getElementById('verzend-status');
			const countElement = document.getElementById('verzend-aantal');
			const progressElement = document.getElementById('verzend-balk');
			const cancelButton = document.getElementById('annuleer-verzending');
			const statisticsUrl = 'statistiek_mailing.php?mailing=' + encodeURIComponent(mailingId);
			let redirectScheduled = false;

			function schedule(delay) {
				window.setTimeout(startVerzending, delay);
			}

			function toonVoortgang(data, isVerzenden) {
				progressElement.value = data.percentage;
				countElement.textContent = (data.verzonden + data.ongeldig) + ' van ' + data.totaal
					+ ' ontvangers afgehandeld: ' + data.verzonden + ' verzonden, '
					+ data.ongeldig + ' ongeldig overgeslagen (' + data.percentage + '%).';

				if (cancelButton) cancelButton.hidden = data.status !== 'wacht';
				if (data.status === 'geannuleerd') {
					statusElement.textContent = 'De verzending is geannuleerd. Reeds verzonden mails kunnen niet worden teruggehaald.';
					return;
				}
				if (data.status === 'afgerond') {
					progressElement.value = 100;
					statusElement.textContent = 'De mailing is verzonden. De openingsgrafiek wordt geopend…';
					if (!redirectScheduled) {
						redirectScheduled = true;
						window.setTimeout(() => window.location.replace(statisticsUrl), 1000);
					}
					return;
				}
				if (data.status !== 'wacht') {
					statusElement.textContent = data.fout || 'De verzending is ' + data.status + '. Bekijk de statistieken voor details.';
					return;
				}

				if (isVerzenden) {
					statusElement.textContent = 'Bezig met verzenden…';
				} else if (data.opnieuw_na > 0) {
					const minuten = Math.ceil(data.opnieuw_na / 60);
					statusElement.textContent = 'Verzending loopt. Het volgende verzendblok start over ongeveer ' + minuten + ' minuten.';
				}
			}

			async function annuleerVerzending() {
				if (!window.confirm('De nog niet verzonden mails annuleren?')) return;
				cancelButton.disabled = true;
				statusElement.textContent = 'Annuleren wordt verwerkt…';
				try {
					const response = await fetch(window.location.href, {
						method: 'POST',
						credentials: 'same-origin',
						cache: 'no-store',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
						body: new URLSearchParams({
							mailing: String(mailingId),
							csrf_token: csrfToken,
							actie: 'annuleren'
						})
					});
					const data = await response.json();
					if (!response.ok) throw new Error(data.error || 'De mailing kon niet worden geannuleerd.');
					toonVoortgang(data, false);
				} catch (error) {
					statusElement.textContent = error.message || 'De mailing kon niet worden geannuleerd.';
					cancelButton.disabled = false;
				}
			}

			async function leesVoortgang() {
				const response = await fetch(window.location.pathname + '?mailing=' + encodeURIComponent(mailingId) + '&status=1', {
					credentials: 'same-origin',
					cache: 'no-store'
				});
				const data = await response.json();
				if (!response.ok) throw new Error(data.error || 'De voortgang kon niet worden opgehaald.');
				return data;
			}

			async function startVerzending() {
				statusElement.textContent = 'Verzendblok wordt verwerkt…';
				const polling = window.setInterval(async () => {
					try {
						const data = await leesVoortgang();
						toonVoortgang(data, true);
						if (data.status !== 'wacht') window.clearInterval(polling);
					} catch (error) {
						statusElement.textContent = error.message || 'De voortgang kon niet worden opgehaald.';
					}
				}, 1500);

				try {
					const response = await fetch(window.location.href, {
						method: 'POST',
						credentials: 'same-origin',
						cache: 'no-store',
						headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
						body: new URLSearchParams({
							mailing: String(mailingId),
							csrf_token: csrfToken,
							actie: 'voortgang'
						})
					});
					const data = await response.json();
					if (!response.ok) {
						throw new Error(data.error || 'De voortgang kon niet worden opgehaald.');
					}
					window.clearInterval(polling);
					toonVoortgang(data, false);
					if (data.status === 'wacht') schedule(Math.max(1500, data.opnieuw_na * 1000));
				} catch (error) {
					window.clearInterval(polling);
					statusElement.textContent = error.message || 'De voortgang kon niet worden opgehaald.';
					countElement.textContent = 'Probeer het over enkele seconden opnieuw.';
					schedule(5000);
				}
			}

			if (cancelButton) cancelButton.addEventListener('click', annuleerVerzending);
			startVerzending();
		})();
	</script>
</body>

</html>
