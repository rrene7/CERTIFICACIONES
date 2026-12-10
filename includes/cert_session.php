<?php
declare(strict_types=1);

function cert_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    // RRHH usa la cookie RRHH2029SESSID; esta sesión conserva el mecanismo local
    // para no invalidar el respaldo existente durante la transición.
    session_start();
}
