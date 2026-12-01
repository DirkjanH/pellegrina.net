<script>
  function ToggleText(id) {
    var box = document.getElementById(id + "_checkbox");
    var questions = document.getElementById(id + "_vragen");
    questions.style.display = box.checked ? "table" : "none";
  }

  document.addEventListener("DOMContentLoaded", function () {
    ["instr", "solozang", "zang"].forEach(function (id) {
      var box = document.getElementById(id + "_checkbox");
      var questions = document.getElementById(id + "_vragen");
      if (!box || !questions) return;

      var select = questions.querySelector("select");
      var closeTimer;

      function open() {
        clearTimeout(closeTimer);
        questions.style.display = "table";
      }

      function closeIfUnused() {
        clearTimeout(closeTimer);
        closeTimer = setTimeout(function () {
          if (!box.checked && !box.matches(":hover") && !questions.matches(":hover")
              && document.activeElement !== box && !questions.contains(document.activeElement)) {
            questions.style.display = "none";
          }
        }, 300);
      }

      function selectRole() {
        if (select.selectedOptions.length > 0) {
          box.checked = true;
          open();
        }
      }

      if (box.checked) open();
      box.addEventListener("mouseenter", open);
      box.addEventListener("mouseleave", closeIfUnused);
      box.addEventListener("blur", closeIfUnused);
      questions.addEventListener("mouseenter", open);
      questions.addEventListener("mouseleave", closeIfUnused);
      questions.addEventListener("focusin", function () { clearTimeout(closeTimer); });
      questions.addEventListener("focusout", closeIfUnused);
      select.addEventListener("change", selectRole);
      select.addEventListener("click", selectRole);
    });
  });
</script>
