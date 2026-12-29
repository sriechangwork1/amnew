<?php

declare(strict_types=1);

// ThaID (กรมการปกครอง) แบบ OpenID Connect ค่าปลายทางตรงกับ {issuer}/.well-known/openid-configuration
$issuer = rtrim(($_ENV['THAID_ISSUER'] ?? '') ?: 'https://imauth.bora.dopa.go.th', '/');

return [
    'enabled'       => filter_var($_ENV['THAID_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'client_id'     => $_ENV['THAID_CLIENT_ID'] ?? '',
    'client_secret' => $_ENV['THAID_CLIENT_SECRET'] ?? '',
    'redirect_uri'  => ($_ENV['THAID_REDIRECT_URI'] ?? '') ?: rtrim($_ENV['APP_URL'] ?? '', '/') . '/auth/thaid/callback',
    // กุญแจสำหรับแปลงเลขบัตรประชาชนก่อนบันทึก ถ้าเปลี่ยนหรือหาย ต้องผูก ThaID ใหม่ทุกคน
    'pid_key'       => $_ENV['THAID_PID_KEY'] ?? '',
    'issuer'        => $issuer,
    'authorize_url' => $issuer . '/api/v2/oauth2/auth/',
    'token_url'     => $issuer . '/api/v2/oauth2/token/',
    'jwks_url'      => $issuer . '/jwks/',
];
