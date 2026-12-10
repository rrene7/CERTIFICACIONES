<?php
require_once __DIR__ . '/cert_session.php';
cert_session_start();

function csrf_ensure_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_input() {
    $t = htmlspecialchars(csrf_ensure_token(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $t . '">';
}

function csrf_verify($token) {
    csrf_ensure_token();
    if (!is_string($token) || $token === '') { return false; }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// Capacidades por rol (archivo). Admin tiene todos los permisos por defecto.
if (!function_exists('has_cap')) {
    function has_cap($cap) {
        $role = strtolower(trim($_SESSION['usuario_rol'] ?? ''));
        if ($role === 'admin') { return true; }

        $perms = [];
        $file = __DIR__ . '/permissions.local.php';
        if (is_file($file)) {
            $arr = @include $file;
            if (is_array($arr)) { $perms = $arr; }
        }
        if (!$perms) {
            $perms = [
                'admin'     => ['ver_config','ver_rrhh','cert.ver','cert.export_csv','cert.export_excel','cert.cambiar_estado','cert.subir_pdf','cert.rechazar','ver_indicadores'],
                'direccion' => ['ver_rrhh','cert.ver','cert.cambiar_estado','cert.subir_pdf','cert.rechazar','ver_indicadores'],
                'rrhh'      => ['ver_rrhh','cert.ver','cert.cambiar_estado','cert.export_csv','cert.export_excel','ver_indicadores'],
                'analista'  => ['ver_rrhh','cert.ver','cert.cambiar_estado','ver_indicadores'],
                'usuario'   => ['ver_panel_usuario'],
            ];
        }
        $caps = $perms[$role] ?? [];
        return in_array($cap, $caps, true);
    }
}
?>
