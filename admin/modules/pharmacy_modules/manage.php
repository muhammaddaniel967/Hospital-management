<?php
require_once '../../config/database.php';
require_once '../../config/session.php';
requireAdmin();
?>
<div class="medicine-management" id="pharmacyManageRoot"></div>
<script src="modules/pharmacy_modules/pharmacy-client.js"></script>
<script>
  (function(){
    if (!window.PharmacyClient) return;
    const root = document.getElementById('pharmacyManageRoot');
    if (root) window.PharmacyClient.mountManage(root);
  })();
</script>
