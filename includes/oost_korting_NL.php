<tr>
  <td class="linkerkolom"><input name="oost" type="checkbox" id="oost" value="1"
      <?php if (isset($_POST['oost']) and $_POST['oost'] == 1) echo 'checked'; ?>></td>
  <td><label for="oost">Ik ben burger van een Oost-Europees land en wil graag het gereduceerde tarief aanvragen.</label><br>
    <span class="nadruk">
      CE: <?php echo euro($cursusdata['prijs_ce']); ?>; studenten/tot en met 35 jaar: <?php echo euro($cursusdata['prijs_ce_student']); ?><br>
      CZ (Tsjechië/Slowakije): <?php echo czk($cursusdata['prijs_cr']); ?>; studenten/tot en met 35 jaar: <?php echo czk($cursusdata['prijs_cr_student']); ?><br>
      Vroegboeking: CE <?php echo euro($cursusdata['prijs_ce'] - $cursusdata['korting_vroeg']); ?>; studenten/tot en met 35 jaar <?php echo euro($cursusdata['prijs_ce_student'] - $cursusdata['korting_vroeg']); ?>;
      CZ <?php echo czk($cursusdata['prijs_cr'] - $cursusdata['korting_vroeg_cr']); ?>; studenten/tot en met 35 jaar <?php echo czk($cursusdata['prijs_cr_student'] - $cursusdata['korting_vroeg_cr']); ?>.<br>
      Kortingen zijn afhankelijk van beschikbaarheid en goedkeuring. Zie <a href="/algemeen/CE_prijzen.php" target="_blank">CE prices</a> of <a href="/algemeen/CZ_prijzen.php" target="_blank">České ceny</a> voor meer informatie.
    </span>
  </td>
</tr>
