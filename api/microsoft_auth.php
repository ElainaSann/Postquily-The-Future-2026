<?php
require_once __DIR__ . '/../includes/config.php';

$code_verifier = bin2hex(random_bytes(32));
$_SESSION['microsoft_code_verifier'] = $code_verifier;

$code_challenge = rtrim(strtr(base64_encode(hash('sha256', $code_verifier, true)), '+/', '-_'), '=');

$params = http_build_query([
    'client_id' => MICROSOFT_CLIENT_ID,
    'response_type' => 'code',
    'redirect_uri' => MICROSOFT_REDIRECT_URI,
    'scope' => 'openid email profile',
    'code_challenge_method' => 'S256',
    'code_challenge' => $code_challenge,
    'response_mode' => 'query',
]);

header('Location: https://login.microsoftonline.com/' . MICROSOFT_TENANT_ID . '/oauth2/v2.0/authorize?' . $params);
exit;
