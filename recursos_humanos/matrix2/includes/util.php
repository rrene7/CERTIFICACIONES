<?php
declare(strict_types=1);

/* ============================================================
   BOOTSTRAP DEL UTIL - CARGA CONFIG Y SECURITY UNA SOLA VEZ
   ============================================================ */
if (!defined('MATRIX_UTIL_BOOTSTRAPPED')) {
    define('MATRIX_UTIL_BOOTSTRAPPED', true);

    // __DIR__ => recursos_humanos/matrix2/includes
    // Subimos 3 niveles -> rendicion_cuentas/
    $base = dirname(__DIR__, 3);
    $inc  = $base . DIRECTORY_SEPARATOR . 'includes';

    if (is_dir($inc)) {
        $cfg = $inc . DIRECTORY_SEPARATOR . 'config.php';
        if (file_exists($cfg)) require_once $cfg;

        $sec = $inc . DIRECTORY_SEPARATOR . 'security.php';
        if (file_exists($sec)) require_once $sec;
    }
}

/* ============================================================
   HELPERS DE ROLES Y ACCESO
   ============================================================ */
function matrix_has_cap(array $roles): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }
    $role = strtolower(trim($_SESSION['usuario_rol'] ?? ''));
    if ($role === '') { return false; }
    foreach ($roles as $r) {
        if ($role === strtolower((string)$r)) { return true; }
    }
    if (function_exists('has_cap')) {
        foreach ($roles as $cap) {
            if (has_cap((string)$cap)) { return true; }
        }
    }
    return false;
}

function matrix_abort_403(): void {
    http_response_code(403);
    echo '<div class="container mt-4"><div class="alert alert-danger">Acceso denegado.</div></div>';
    exit;
}

function matrix_abort(string $message, int $code=500): void {
    http_response_code($code);
    echo '<div class="container mt-4"><div class="alert alert-danger">' . qstr($message) . '</div></div>';
    exit;
}

/* ============================================================
   CONEXION A BASE DE DATOS - SIEMPRE VIA config.php
   ============================================================ */
function matrix_db(): ?PDO {
    static $pdo = null;

    if ($pdo instanceof PDO) return $pdo;
    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) return $GLOBALS['pdo'];
    if (function_exists('db')) {
        $tmp = db();
        if ($tmp instanceof PDO) return $pdo = $tmp;
    }

    $host = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
    $name = defined('DB_NAME') ? DB_NAME : (defined('DB_DATABASE') ? DB_DATABASE : 'rendicion_cuenta_recuperada');
    $user = defined('DB_USER') ? DB_USER : (defined('DB_USERNAME') ? DB_USERNAME : 'root');
    $pass = defined('DB_PASS') ? DB_PASS : (defined('DB_PASSWORD') ? DB_PASSWORD : '');

    $dsn  = "mysql:host={$host};dbname={$name};charset=utf8mb4";

    try {
        return $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
    } catch (Throwable $e) {
        return null;
    }
}

/* ============================================================
   FUNCIONES GENERALES
   ============================================================ */
function qstr(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function get_qs(string $key, $default=null) {
    return isset($_GET[$key]) && $_GET[$key] !== '' ? $_GET[$key] : $default;
}

function get_date(?string $key): ?string {
    if (!$key) return null;
    $v = get_qs($key);
    if (!$v) return null;
    $ts = strtotime($v);
    return $ts === false ? null : date('Y-m-d', $ts);
}

/* ============================================================
   CSRF NATIVO PARA MATRIX
   ============================================================ */
function matrix_csrf_token(): string {
    if (function_exists('csrf_token')) return csrf_token();

    if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
    if (empty($_SESSION['mx_csrf'])) $_SESSION['mx_csrf'] = bin2hex(random_bytes(16));

    return $_SESSION['mx_csrf'];
}

function matrix_csrf_check(?string $t): bool {
    if (function_exists('csrf_verify')) return csrf_verify($t ?? '');

    if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
    return isset($_SESSION['mx_csrf']) && hash_equals($_SESSION['mx_csrf'], (string)$t);
}

/* ============================================================
   FETCH PARES key => value
   ============================================================ */
function matrix_fetch_pairs(PDO $pdo, string $sql, array $params=[]): array {
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_NUM);

        $out = [];
        foreach ($rows as $r) {
            $out[(string)$r[0]] = (string)$r[1];
        }
        return $out;

    } catch (Throwable $e) {
        return []; // Evitar fatales si la BD esta vacia
    }
}

/* ============================================================
   PAGINACION
   ============================================================ */
function matrix_paginate(): array {
    $page = max(1, (int)(get_qs('page', 1)));
    $per  = min(200, max(10, (int)(get_qs('per_page', 25))));
    $off  = ($page - 1) * $per;
    return [$page, $per, $off];
}

/* ============================================================
   EXPORTACION CSV
   ============================================================ */
function matrix_csv_download(string $filename, array $headers, iterable $rows): void {
    header('Content-Type: text/csv; charset=UTF-8');
    header("Content-Disposition: attachment; filename={$filename}");

    $out = fopen('php://output', 'w');

    fprintf($out, "\xEF\xBB\xBF"); // UTF-8 BOM
    fputcsv($out, $headers);

    foreach ($rows as $row) {
        fputcsv($out, $row);
    }

    fclose($out);
    exit;
}

/* ============================================================
   HEADER PERSONALIZADO - AHORA SI FUNCIONA
   ============================================================ */
function matrix_header(string $title='MATRIX 2.0'): void {
    $base = dirname(__DIR__, 3);

    // Rutas correctas
    $rootHdr = $base . DIRECTORY_SEPARATOR . 'header.php';
    $incHdr  = $base . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';

    if (file_exists($rootHdr)) {
        $GLOBALS['__page_title'] = $title;
        require $rootHdr;
        echo '<div class="container-fluid p-3"><h1 class="h4 mb-3">' . qstr($title) . '</h1>';
        return;
    }

    if (file_exists($incHdr)) {
        $GLOBALS['__page_title'] = $title;
        require $incHdr;
        echo '<div class="container-fluid p-3"><h1 class="h4 mb-3">' . qstr($title) . '</h1>';
        return;
    }

    // Fallback
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . qstr($title) . '</title>';
    echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">';
    echo '</head><body><div class="container-fluid p-3"><h1 class="h4 mb-3">' . qstr($title) . '</h1>';
}

/* ============================================================
   FOOTER PERSONALIZADO
   ============================================================ */
function matrix_footer(): void {
    $base = dirname(__DIR__, 3);

    $rootFtr = $base . DIRECTORY_SEPARATOR . 'footer.php';
    $incFtr  = $base . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php';

    echo '</div>'; // Cierre del container del header

    if (file_exists($rootFtr)) { require $rootFtr; return; }
    if (file_exists($incFtr))  { require $incFtr;  return; }

    // Fallback
    echo '</body></html>';
}
?>
