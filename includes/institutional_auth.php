<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/cert_session.php';
require_once __DIR__ . '/cert_sso.php';

function cert_institutional_request(array $fields, ?string $rrhhSessionId = null): ?string {
    $url = trim((string) CERT_INSTITUTIONAL_AUTH_URL);
    if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https' || !function_exists('curl_init')) return null;
    $handle = curl_init($url);
    curl_setopt_array($handle, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($fields), CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>10, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    $caFile = trim((string) CERT_INSTITUTIONAL_CA_FILE);
    if ($caFile !== '') { if (!is_file($caFile)) { curl_close($handle); return null; } curl_setopt($handle, CURLOPT_CAINFO, $caFile); }
    if ($rrhhSessionId !== null) curl_setopt($handle, CURLOPT_COOKIE, 'RRHH2029SESSID=' . $rrhhSessionId);
    $body = curl_exec($handle); $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE); curl_close($handle);
    if (!is_string($body) || $status !== 200) return null;
    $response = json_decode($body, true);
    return is_array($response) && is_string($response['token'] ?? null) ? $response['token'] : null;
}

function cert_institutional_password_token(string $username, string $password): ?string {
    return cert_institutional_request(['grant_type'=>'password','audience'=>'certificaciones','username'=>$username,'password'=>$password]);
}

function cert_institutional_session_token(): ?string {
    $cookie = $_COOKIE['RRHH2029SESSID'] ?? '';
    if (!is_string($cookie) || !preg_match('/^[A-Za-z0-9,-]{16,256}$/D', $cookie)) return null;
    return cert_institutional_request(['grant_type'=>'session','audience'=>'certificaciones'], $cookie);
}

function cert_institutional_claims(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 2) return null;
    [$encoded, $signature] = $parts;
    $payload = cert_institutional_b64decode($encoded); $sig = cert_institutional_b64decode($signature);
    $key = cert_institutional_public_key();
    if ($payload === null || $sig === null || $key === false || openssl_verify($encoded, $sig, $key, OPENSSL_ALGO_SHA256) !== 1) return null;
    $claims = json_decode($payload, true);
    if (!is_array($claims) || ($claims['iss'] ?? '') !== CERT_INSTITUTIONAL_ISSUER || ($claims['aud'] ?? '') !== 'certificaciones') return null;
    if ((int)($claims['exp'] ?? 0) < time() || (int)($claims['iat'] ?? 0) > time() + 60 || (int)($claims['sub'] ?? 0) < 1 || (int)($claims['employee_id'] ?? 0) < 1) return null;
    return $claims;
}

function cert_institutional_login(mysqli $db, string $token): bool {
    $claims = cert_institutional_claims($token); if (!$claims) return false;
    if(!cert_directory_role_eligible((int)$claims['employee_id']))return false;
    cert_access_install($db);
    $uid = cert_sso_reference($db, ['id'=>(int)$claims['sub'], 'employee_id'=>(int)$claims['employee_id'], 'name'=>(string)$claims['name']]);
    cert_session_start(); session_regenerate_id(true); $_SESSION=[];
    $_SESSION['usuario_id']=$uid; $_SESSION['usuario_nombre']=(string)$claims['name'];
    $_SESSION['usuario_rol']=cert_sso_role($db, (int)$claims['employee_id'], $uid);
    $_SESSION['cert_auth_source']='institutional_token'; $_SESSION['cert_employee_id']=(int)$claims['employee_id'];
    $_SESSION['cert_rrhh_user_id']=(int)$claims['sub']; $_SESSION['cert_username']=(string)$claims['username'];
    return true;
}

function cert_institutional_public_key(): \OpenSSLAsymmetricKey|false {
    $configured = trim((string) CERT_INSTITUTIONAL_PUBLIC_KEY); if ($configured === '') return false;
    $material = is_file($configured) ? (string) file_get_contents($configured) : $configured;
    return $material === '' ? false : openssl_pkey_get_public($material);
}
function cert_institutional_b64decode(string $value): ?string {
    if (!preg_match('/^[A-Za-z0-9_-]+$/D', $value)) return null;
    $decoded=base64_decode(strtr($value, '-_', '+/'), true); return $decoded === false ? null : $decoded;
}
