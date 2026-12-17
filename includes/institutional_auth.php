<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/cert_session.php';
require_once __DIR__ . '/cert_sso.php';

// Diagnóstico por etapa. Nunca registrar credenciales, cookies, tokens, nombres ni respuestas completas.
function cert_institutional_diag(string $stage,array $details=[]): void {
    $GLOBALS['cert_auth_diagnostic']=['stage'=>$stage]+$details;
    error_log('[CERT-AUTH] '.json_encode($GLOBALS['cert_auth_diagnostic'],JSON_UNESCAPED_SLASHES));
}

function cert_institutional_local_diagnostic(): string {
    // Display only on direct loopback; never trust forwarded headers.
    if(!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true))return '';
    $d=$GLOBALS['cert_auth_diagnostic']??[];
    if(!$d)return '';
    return 'Diagnóstico local: '.json_encode($d,JSON_UNESCAPED_SLASHES);
}

function cert_institutional_request(array $fields, ?string $rrhhSessionId = null): ?string {
    $url = trim((string) CERT_INSTITUTIONAL_AUTH_URL);
    $mode=($fields['grant_type']??'')==='session'?'session':'password';
    if ($url === '' || parse_url($url, PHP_URL_SCHEME) !== 'https' || !function_exists('curl_init')) {cert_institutional_diag('config_invalid',['mode'=>$mode]);return null;}
    $handle = curl_init($url);
    curl_setopt_array($handle, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($fields), CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>10, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_HTTPHEADER=>['Accept: application/json']]);
    $caFile = trim((string) CERT_INSTITUTIONAL_CA_FILE);
    if ($caFile !== '') { if (!is_file($caFile)) { curl_close($handle);cert_institutional_diag('ca_missing',['mode'=>$mode]); return null; } curl_setopt($handle, CURLOPT_CAINFO, $caFile); }
    if ($rrhhSessionId !== null) curl_setopt($handle, CURLOPT_COOKIE, 'RRHH2029SESSID=' . $rrhhSessionId);
    $body = curl_exec($handle); $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE); $errno=curl_errno($handle); curl_close($handle);
    $response=is_string($body)?json_decode($body,true):null;
    $hasToken=is_array($response)&&is_string($response['token']??null)&&$response['token']!=='';
    // Only a fixed allowlist of machine error codes, never arbitrary messages.
    $reason=is_array($response)?($response['code']??$response['error']??''):'';
    $reason=is_string($reason)&&in_array($reason,['invalid_session','session_expired','invalid_credentials','invalid_grant','invalid_request','unauthorized','forbidden','access_denied','invalid_audience','user_inactive','user_not_found','invalid_token'],true)?$reason:null;
    cert_institutional_diag('issuer_response',['mode'=>$mode,'http'=>$status,'curl_errno'=>$errno,'json'=>is_array($response),'token_present'=>$hasToken,'reason'=>$reason]);
    return $status===200&&$hasToken?$response['token']:null;
}

function cert_institutional_password_token(string $username, string $password): ?string {
    return cert_institutional_request(['grant_type'=>'password','audience'=>'certificaciones','username'=>$username,'password'=>$password]);
}

function cert_institutional_session_token(): ?string {
    $cookie = $_COOKIE['RRHH2029SESSID'] ?? '';
    if (!is_string($cookie) || !preg_match('/^[A-Za-z0-9,-]{16,256}$/D', $cookie)) {cert_institutional_diag('cookie_missing_or_invalid');return null;}
    return cert_institutional_request(['grant_type'=>'session','audience'=>'certificaciones'], $cookie);
}

function cert_institutional_claims(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 2) {cert_institutional_diag('token_format_invalid');return null;}
    [$encoded, $signature] = $parts;
    $payload = cert_institutional_b64decode($encoded); $sig = cert_institutional_b64decode($signature);
    $key = cert_institutional_public_key();
    if ($payload === null || $sig === null || $key === false) {cert_institutional_diag('token_encoding_or_key_invalid');return null;}
    if(openssl_verify($encoded,$sig,$key,OPENSSL_ALGO_SHA256)!==1){cert_institutional_diag('signature_invalid');return null;}
    $claims = json_decode($payload, true);
    if (!is_array($claims)) {cert_institutional_diag('claims_invalid');return null;}
    if(($claims['iss']??'')!==CERT_INSTITUTIONAL_ISSUER){cert_institutional_diag('issuer_mismatch');return null;}
    if(($claims['aud']??'')!=='certificaciones'){cert_institutional_diag('audience_mismatch');return null;}
    if ((int)($claims['exp'] ?? 0) < time() || (int)($claims['iat'] ?? 0) > time() + 60) {cert_institutional_diag('token_time_invalid');return null;}
    if((int)($claims['sub']??0)<1||(int)($claims['employee_id']??0)<1){cert_institutional_diag('token_identity_invalid');return null;}
    cert_institutional_diag('token_verified');
    return $claims;
}

function cert_institutional_login(mysqli $db, string $token): bool {
    $claims = cert_institutional_claims($token); if (!$claims) return false;
    if(!cert_directory_role_eligible((int)$claims['employee_id'])){cert_institutional_diag('employee_not_eligible');return false;}
    cert_access_install($db);
    try{$uid = cert_sso_reference($db, ['id'=>(int)$claims['sub'], 'employee_id'=>(int)$claims['employee_id'], 'name'=>(string)$claims['name']]);}
    catch(DomainException $ex){cert_institutional_diag('identity_access_rejected');throw $ex;}
    catch(Throwable $ex){cert_institutional_diag('identity_link_failed',['type'=>get_class($ex),'code'=>(string)$ex->getCode()]);throw $ex;}
    cert_institutional_diag('identity_linked');
    cert_session_start(); session_regenerate_id(true); $_SESSION=[];
    $_SESSION['usuario_id']=$uid; $_SESSION['usuario_nombre']=(string)$claims['name'];
    $_SESSION['usuario_rol']=cert_sso_role($db, (int)$claims['employee_id'], $uid);
    $_SESSION['cert_auth_source']='institutional_token'; $_SESSION['cert_employee_id']=(int)$claims['employee_id'];
    $_SESSION['cert_rrhh_user_id']=(int)$claims['sub']; $_SESSION['cert_username']=(string)$claims['username'];
    cert_institutional_diag('login_success');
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
