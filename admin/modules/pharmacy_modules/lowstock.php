<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
?>

<div class="medicine-management" id="pharmacyLowStockRoot"></div>
<script src="modules/pharmacy_modules/pharmacy-client.js"></script>
<script>
(function(){
  if (!window.PharmacyClient) return;
  const root = document.getElementById('pharmacyLowStockRoot');
  if (root) window.PharmacyClient.mountLowStock(root);
})();
</script>

