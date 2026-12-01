<?php //Connection statement
require_once('../connections/inschrijf_oud.php');

//Aditional Functions
require_once('../includes/functions.inc.php');
require_once dirname(__DIR__) . '/includes/telefoonnummers.php';

// begin Recordset
$colname__Recordset1 = '-1';
if (isset($_GET['InschId'])) {
  $colname__Recordset1 = $_GET['InschId'];
}
$query_Recordset1 = sprintf("SELECT * FROM inschrijvingen WHERE InschId = %s", $colname__Recordset1);
$Recordset1 = $inschrijf->SelectLimit($query_Recordset1) or die($inschrijf->ErrorMsg());
$totalRows_Recordset1 = $Recordset1->RecordCount();
// end Recordset

if (isset($_POST['telefoon']) || isset($_POST['mobiel'])) {
  $tel = telefoonSamenvoegen($_POST['telefoon'] ?? '', $_POST['mobiel'] ?? '');
}
if (isset($_POST['email']) and $_POST['email'] !== "") $email = $_POST['email'];
if (isset($_POST['land']) and $_POST['land'] !== "") $land = $_POST['land'];

// build the form action
$editFormAction = $_SERVER['PHP_SELF'] . (isset($_SERVER['QUERY_STRING']) ? "?" . $_SERVER['QUERY_STRING'] : "");

if (isset($_POST['bewerk']) && $_POST['bewerk'] === 'bewerk') {
  $tel = telefoonFormatteren($tel ?? '');
}

if ((isset($_POST["bewaar"])) && ($_POST["bewaar"] == "bewaar")) {
  $kolom = $inschrijf->Execute("SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inschrijvingen' AND COLUMN_NAME = 'telefoon'") or die($inschrijf->ErrorMsg());
  $lengte = $kolom->Fields('CHARACTER_MAXIMUM_LENGTH');
  if (!is_numeric($lengte)) die('De maximale lengte van het telefoonveld kon niet worden bepaald.');
  try {
    $telefoonPast = telefoonPastBinnenLengte($tel ?? '', (int) $lengte);
  } catch (InvalidArgumentException $exception) {
    exit('Het telefoonveld bevat ongeldige tekst. De gegevens zijn niet opgeslagen.');
  }
  if (!$telefoonPast) die('Het telefoonveld is te lang. De gegevens zijn niet opgeslagen.');

  $updateSQL = sprintf("UPDATE inschrijvingen SET telefoon=%s, mobiel=%s, email=%s, land=%s WHERE InschId=%s",
                       GetSQLValueString($tel ?? '', "text"),
                       GetSQLValueString('', "text"),
                       GetSQLValueString($_POST['email'], "text"),
                       GetSQLValueString($_POST['land'], "text"),
                       GetSQLValueString($_GET['InschId'], "int"));

  $Result1 = $inschrijf->Execute($updateSQL) or die($inschrijf->ErrorMsg());
}

?>

<!DOCTYPE HTML>
<?php //PHP ADODB document - made with PHAkt 3.5.1?>
<html>
   <meta name="viewport" content="width=device-width, initial-scale=1">
   <meta charset="utf-8">

   <link rel="stylesheet" href="/css/pellegrina_stijlen.css" type="text/css">

<head>
<title>Untitled Document</title>
<?php require_once $_SERVER['DOCUMENT_ROOT'].'/includes/metatags+javascript.EN.php'; ?>
<?php require_once $_SERVER['DOCUMENT_ROOT'].'/includes/GA_code.php'; ?>
</head>
<body>
<?php require_once $_SERVER['DOCUMENT_ROOT'].'/includes/GA_tagmanager.php'; ?>
<div class="inhoud">
  <div id="main"> 
<form id="zoek" name="zoek" method="get" action="<?php echo $editFormAction; ?>">
   Id:
   <input name="InschId" type="text" value="<?php if (isset($_GET['InschId'])) echo $_GET['InschId']; ?>" size="5" />
   <input type="submit" name="Submit" value="Zoek">
</form>
<form method="POST" id="form1" action="<?php echo $editFormAction; ?>">
   <table align="left">
      <tr valign="baseline">
         <td nowrap align="right">Naam </td>
         <td><?php echo $Recordset1->Fields('naam'); ?></td>
      </tr>
      <tr valign="baseline">
         <td nowrap align="right">Telefoon:</td>
         <td><input type="text" name="telefoon" value="<?php echo htmlspecialchars($tel ?? telefoonSamenvoegen($Recordset1->Fields('telefoon'), $Recordset1->Fields('mobiel')), ENT_QUOTES, 'UTF-8'); ?>" size="32" /></td>
      </tr>
      <tr valign="baseline">
         <td nowrap align="right">Email:</td>
         <td><input type="text" name="email" value="<?php if (!isset($email)) echo $Recordset1->Fields('email'); else echo $email; ?>" size="32" /></td>
      </tr>
      <tr valign="baseline">
         <td nowrap align="right">Land:</td>
         <td><input name="land" type="text" value="<?php if (!isset($land)) echo $Recordset1->Fields('land'); else echo $land; ?>" size="32"></td>
      </tr>
      <tr valign="baseline">
         <td nowrap align="right"><input name="bewerk" type="submit" id="bewerk" value="bewerk" /></td>
         <td><input name="bewaar" type="submit" id="bewaar" value="bewaar" /></td>
      </tr>
   </table>
</form>
  </div>
</div>
<?php require_once $_SERVER['DOCUMENT_ROOT'].'/includes/footer.php'; ?>
</body>
</html>
<?php
$Recordset1->Close();
?>