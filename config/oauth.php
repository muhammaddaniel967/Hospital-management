<?php
// OAuth configuration for third-party login (Google)
// Fill these with your credentials from Google Cloud Console → Credentials → OAuth 2.0 Client IDs
// Authorized redirect URI should be: http://localhost/Med_system/auth/google_callback.php

define('GOOGLE_CLIENT_ID', getenv('GOOGLE_CLIENT_ID') ?: 'YOUR_GOOGLE_CLIENT_ID_HERE');
define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET') ?: 'YOUR_GOOGLE_CLIENT_SECRET_HERE');
define('GOOGLE_REDIRECT_URI', getenv('GOOGLE_REDIRECT_URI') ?: 'http://localhost/Med_system/auth/google_callback.php');

// Common scopes for basic sign-in
define('GOOGLE_OAUTH_SCOPES', 'openid email profile');

