<?php
// AJAX endpoint to refresh the CAPTCHA without reloading the whole page.
require_once __DIR__ . '/captcha.php';

header('Content-Type: application/json');

// Generate a new captcha in the current session.
captcha_reset();
$captcha = captcha_init();

echo json_encode([
    'success' => true,
    'captcha' => $captcha
]);
?>

