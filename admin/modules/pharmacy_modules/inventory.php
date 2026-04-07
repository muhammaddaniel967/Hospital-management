<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
?>
<div class="medicine-management" id="pharmacyInventoryRoot"></div>
<script src="modules/pharmacy_modules/pharmacy-client.js"></script>
<script>
  (function(){
    if (!window.PharmacyClient) return;
    const root = document.getElementById('pharmacyInventoryRoot');
    if (root) window.PharmacyClient.mountInventory(root);
})();
</script>
