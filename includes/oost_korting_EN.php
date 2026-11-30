<tr>
  <td class="linkerkolom"><input name="oost" type="checkbox" id="oost" value="1"
      <?php if (isset($_POST['oost']) and $_POST['oost'] == 1) echo 'checked'; ?>></td>
  <td><label for="oost">I am an Eastern European citizen and would like to apply for the reduced price.</label><br>
    <span class="nadruk">
      CE: <?php echo euro_en($cursusdata['prijs_ce']); ?>; students/up to 35: <?php echo euro_en($cursusdata['prijs_ce_student']); ?><br>
      CZ (Czech/Slovak): <?php echo czk($cursusdata['prijs_cr']); ?>; students/up to 35: <?php echo czk($cursusdata['prijs_cr_student']); ?><br>
      Early registration: CE <?php echo euro_en($cursusdata['prijs_ce'] - $cursusdata['korting_vroeg']); ?>; students/up to 35 <?php echo euro_en($cursusdata['prijs_ce_student'] - $cursusdata['korting_vroeg']); ?>;
      CZ <?php echo czk($cursusdata['prijs_cr'] - $cursusdata['korting_vroeg_cr']); ?>; students/up to 35 <?php echo czk($cursusdata['prijs_cr_student'] - $cursusdata['korting_vroeg_cr']); ?>.<br>
      Reductions are subject to availability and approval. See <a href="/algemeen/CE_prijzen.php" target="_blank">CE prices</a> or <a href="/algemeen/CZ_prijzen.php" target="_blank">České ceny</a> for details.
    </span>
  </td>
</tr>
