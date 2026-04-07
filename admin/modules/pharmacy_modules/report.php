<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
?>

<div class="medicine-management" id="pharmacyReportRoot"></div>
<script src="modules/pharmacy_modules/pharmacy-client.js"></script>
<script>
(function(){
  if (!window.PharmacyClient) return;
  const root = document.getElementById('pharmacyReportRoot');
  if (root) window.PharmacyClient.mountReport(root);
})();
</script>

