<?php

declare(strict_types=1);

// Stand-in for Zoom (php -S router). Every meeting call is appended to ZOOM_LOG. ZOOM_LOG.down makes the API answer 400, ZOOM_LOG.started refuses key changes.
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$log = (string) getenv('ZOOM_LOG');
header('Content-Type: application/json');
$answer = static function (int $status, array $data): void {
    http_response_code($status);
    echo $status === 204 ? '' : json_encode($data);
};
if ($path === '/oauth/token') {
    $ok = ($_SERVER['PHP_AUTH_USER'] ?? '') === 'test-client' && ($_SERVER['PHP_AUTH_PW'] ?? '') === 'test-secret'
        && $_POST === ['grant_type' => 'account_credentials', 'account_id' => 'test-account'];
    $answer($ok ? 200 : 400, $ok ? ['access_token' => 'tok'] : ['reason' => 'Bad Request']);
    return;
}
$body = json_decode((string) file_get_contents('php://input'), true);
file_put_contents($log, json_encode([$_SERVER['REQUEST_METHOD'], rawurldecode($path), $body]) . "\n", FILE_APPEND);
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer tok' || is_file($log . '.down')) {
    $answer(400, ['code' => 4711, 'message' => 'Invalid access token, does not contain scopes']);
} elseif ($_SERVER['REQUEST_METHOD'] === 'PATCH' && is_file($log . '.started')) {
    $answer(400, ['code' => 300, 'message' => 'User cannot update host key for a meeting that has already started.']);
} elseif (in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'PATCH'], true)) {
    $answer(204, []);
} else {
    $answer(201, ['id' => 98765432101, 'join_url' => 'https://zoom.us/j/98765432101?pwd=abc', 'start_url' => 'https://zoom.us/s/98765432101?zak=SECRET', 'password' => $body['password']]);
}
