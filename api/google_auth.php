<?php
require_once __DIR__ . '/../includes/config.php';

$code_verifier = bin2hex(random_bytes(32));
$_SESSION['google_code_verifier'] = $code_verifier;

$state = bin2hex(random_bytes(16));
$_SESSION['google_oauth_state'] = $state;

$code_challenge = rtrim(strtr(base64_encode(hash('sha256', $code_verifier, true)), '+/', '-_'), '=');

$params = http_build_query([
    'client_id'             => GOOGLE_CLIENT_ID,
    'response_type'         => 'code',
    'redirect_uri'          => GOOGLE_REDIRECT_URI,
    'scope'                 => 'openid email profile',
    'state'                 => $state,
    'code_challenge_method' => 'S256',
    'code_challenge'        => $code_challenge,
    'access_type'           => 'offline',
    'prompt'                => 'consent',
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
exit;
