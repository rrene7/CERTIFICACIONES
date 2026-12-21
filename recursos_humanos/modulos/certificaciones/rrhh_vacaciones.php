<?php
declare(strict_types=1);

/** Consulta institucional sin persistir saldos ni proyecciones. */
function cert_rrhh_vacaciones(PDO $pdo, int $employeeId): array {
    if ($employeeId < 1 || $pdo->inTransaction()) {
        throw new RuntimeException('Identidad inválida o conexión ocupada.');
    }
    $root = realpath(getenv('CERT_RRHH_ROOT') ?: dirname(__DIR__,4).'/rrhh2029');
    if (!$root) throw new RuntimeException('Instalación RRHH2029 no disponible.');
    $loader = static function(string $class) use ($root): void {
        if (!str_starts_with($class, 'App\\')) return;
        $relative = substr($class, 4);
        foreach (explode('\\', $relative) as $part) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part)) return;
        }
        $path = $root.'/app/'.str_replace('\\', '/', $relative).'.php';
        if (is_file($path)) require_once $path;
    };
    $zone = date_default_timezone_get();
    spl_autoload_register($loader);
    try {
        date_default_timezone_set('America/Panama');
        $pdo->exec('START TRANSACTION READ ONLY');
        try {
            $service = new \App\Services\ServiceTimeService($pdo);
            $time = $service->previewForEmployee($employeeId);
            $vacation = new \App\Services\VacationService($pdo);
            $balance = $vacation->previewForEmployee($employeeId);
            if (!empty($balance['review_required'])) throw new RuntimeException('Saldo pendiente de revisión histórica.');
            $usage = $vacation->usageSummary($employeeId);
            $rules = $vacation->rules();
            $projection = (new \App\Services\RetirementProjectionService($pdo))->calculateForEmployee($employeeId, null, false);
            if (!$projection || !empty($projection['blocked_reason']) || !empty($projection['review_required'])) {
                throw new RuntimeException('Proyección institucional no disponible o pendiente de revisión.');
            }
            $q = $pdo->prepare("SELECT a.id,a.action_date,a.start_date,a.end_date,a.duration_value,a.duration_unit,a.legacy_acampo,a.ogd_number FROM employee_actions a JOIN action_types t ON t.id=a.action_type_id WHERE a.employee_id=? AND a.deleted_at IS NULL AND t.legacy_code='15' AND a.action_date >= COALESCE((SELECT MAX(ep.start_date) FROM employee_employment_periods ep WHERE ep.employee_id=a.employee_id),'1000-01-01') ORDER BY a.action_date DESC,a.id DESC");
            $q->execute([$employeeId]);
            return ['service'=>$time,'balance'=>$balance,'usage'=>$usage,'rules'=>$rules,'projection'=>$projection,'retirement_actions'=>$q->fetchAll(PDO::FETCH_ASSOC),'as_of'=>date('Y-m-d')];
        } finally {
            if ($pdo->inTransaction()) $pdo->rollBack();
        }
    } finally {
        spl_autoload_unregister($loader);
        date_default_timezone_set($zone);
    }
}
