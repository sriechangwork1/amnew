<?php

declare(strict_types=1);

// Stand-in for ThaID (php -S router). The "code" is base64url JSON: claims for the id_token, plus "_bad_key" to sign with an unknown key.
use Firebase\JWT\JWT;

require dirname(__DIR__) . '/vendor/autoload.php';

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = (string) getenv('IDP_KEY');
$pem = (string) file_get_contents($file);
$b64 = static fn (string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
header('Content-Type: application/json');

if ($path === '/jwks/') {
    $ec = openssl_pkey_get_details(openssl_pkey_get_private($pem))['ec'];
    $pad = static fn (string $v): string => str_pad($v, 32, "\0", STR_PAD_LEFT);
    echo json_encode(['keys' => [['kid' => 'a+b/c=', 'kty' => 'EC', 'use' => 'sig', 'alg' => 'ES256', 'crv' => 'P-256', 'x' => $b64($pad($ec['x'])), 'y' => $b64($pad($ec['y']))]]]);
    return;
}
$ok = $path === '/api/v2/oauth2/token/' && ($_SERVER['PHP_AUTH_USER'] ?? '') === 'test-client' && ($_SERVER['PHP_AUTH_PW'] ?? '') === 'test-secret'
    && ($_POST['grant_type'] ?? '') === 'authorization_code' && str_ends_with($_POST['redirect_uri'] ?? '', '/auth/thaid/callback');
$claims = json_decode((string) base64_decode(strtr($_POST['code'] ?? '', '-_', '+/')), true);
if (!$ok || !is_array($claims)) {
    http_response_code(400);
    echo '{"error":"invalid_grant"}';
    return;
}
$key = $pem;
if (isset($claims['_bad_key'])) {
    openssl_pkey_export(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']), $key);
}
$issuer = 'http://' . $_SERVER['HTTP_HOST'];
$claims = array_filter(array_diff_key($claims, ['_bad_key' => 1]) + ['iss' => $issuer, 'aud' => 'test-client', 'sub' => 's', 'iat' => time(), 'exp' => time() + 300], static fn ($v) => $v !== null);
echo json_encode(['access_token' => 'x', 'token_type' => 'Bearer', 'id_token' => JWT::encode($claims, $key, 'ES256', 'a+b/c=')]);
