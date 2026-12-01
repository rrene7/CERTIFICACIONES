// Detectar si la tabla empleados tiene columna unidad
$hasUnidad = (bool)$pdo->query("
    SELECT COUNT(*) 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() 
      AND TABLE_NAME = 'empleados' 
      AND COLUMN_NAME = 'unidad'
")->fetchColumn();

// Detectar si la tabla empleados tiene columna ubicacion_txt
$hasUbicacionTxt = (bool)$pdo->query("
    SELECT COUNT(*) 
    FROM information_schema.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() 
      AND TABLE_NAME = 'empleados' 
      AND COLUMN_NAME = 'ubicacion_txt'
")->fetchColumn();
