<?php
// Upload-endpoint voor afbeeldingen in de mailingeditor (CKEditor 4).
// Geplakte, gesleepte of via het Image-dialoog geüploade afbeeldingen worden
// opgeslagen in /mailing-img/ en in de mail opgenomen als absolute URL, zodat
// ontvangers ze kunnen zien zonder dat de mail zelf groter wordt.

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

// Twee antwoordformaten: JSON voor de uploadimage-plugin (plakken/slepen) en
// een callFunction-script voor de upload-tab van het Image-dialoog.
$ckeditorFuncNum = isset($_GET['CKEditorFuncNum']) ? (int) $_GET['CKEditorFuncNum'] : null;

function upload_afgewezen(string $melding, int $statusCode = 400): void
{
	global $ckeditorFuncNum;
	http_response_code($statusCode);
	if ($ckeditorFuncNum !== null) {
		header('Content-Type: text/html; charset=utf-8');
		echo '<script>window.parent.CKEDITOR.tools.callFunction(' . $ckeditorFuncNum . ', "", '
			. json_encode($melding, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ');</script>';
	} else {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['uploaded' => 0, 'error' => ['message' => $melding]]);
	}
	exit;
}

function upload_geslaagd(string $bestandsnaam, string $url): void
{
	global $ckeditorFuncNum;
	if ($ckeditorFuncNum !== null) {
		header('Content-Type: text/html; charset=utf-8');
		echo '<script>window.parent.CKEDITOR.tools.callFunction(' . $ckeditorFuncNum . ', '
			. json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ', "");</script>';
	} else {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['uploaded' => 1, 'fileName' => $bestandsnaam, 'url' => $url]);
	}
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	upload_afgewezen('Alleen POST-aanvragen zijn toegestaan.', 405);
}

if (empty($_SESSION['mailing_authenticated'])) {
	upload_afgewezen('Niet aangemeld bij het mailingbeheer.', 403);
}

// Extra bescherming tegen cross-site uploads naast de SameSite-cookie.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && strcasecmp(parse_url($origin, PHP_URL_HOST) ?? '', $_SERVER['HTTP_HOST'] ?? '') !== 0) {
	upload_afgewezen('Upload vanaf een andere website is niet toegestaan.', 403);
}

$bestand = $_FILES['upload'] ?? null;
if (!is_array($bestand) || ($bestand['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($bestand['tmp_name'] ?? '')) {
	upload_afgewezen('Er is geen afbeelding ontvangen.');
}

$maxBytes = 8 * 1024 * 1024;
if (($bestand['size'] ?? 0) > $maxBytes) {
	upload_afgewezen('De afbeelding is groter dan 8 MB.');
}

// De extensie volgt uitsluitend uit het werkelijke bestandstype, nooit uit de
// aangeleverde bestandsnaam; zo kan er geen uitvoerbaar bestand terechtkomen.
$toegestaneTypes = [
	'image/jpeg' => 'jpg',
	'image/png' => 'png',
	'image/gif' => 'gif',
	'image/webp' => 'webp',
];
$mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($bestand['tmp_name']);
if (!isset($toegestaneTypes[$mime]) || getimagesize($bestand['tmp_name']) === false) {
	upload_afgewezen('Alleen JPEG-, PNG-, GIF- of WebP-afbeeldingen zijn toegestaan.');
}

$map = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/\\') . DIRECTORY_SEPARATOR . 'mailing-img';
if (!is_dir($map) && !mkdir($map, 0755, true) && !is_dir($map)) {
	upload_afgewezen('De map voor mailingafbeeldingen kon niet worden aangemaakt.', 500);
}

$bestandsnaam = date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $toegestaneTypes[$mime];
if (!move_uploaded_file($bestand['tmp_name'], $map . DIRECTORY_SEPARATOR . $bestandsnaam)) {
	upload_afgewezen('De afbeelding kon niet worden opgeslagen.', 500);
}

// Absolute URL, zodat de afbeelding ook in verzonden mails zichtbaar is.
upload_geslaagd($bestandsnaam, 'https://pellegrina.net/mailing-img/' . $bestandsnaam);
