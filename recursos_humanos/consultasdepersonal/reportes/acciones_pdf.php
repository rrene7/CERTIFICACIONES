<?php
// Genera PDF del reporte de acciones usando wkhtmltopdf si está instalado.
$qs = $_SERVER['QUERY_STRING'] ?? '';
parse_str($qs, $params);
$params['print'] = '1';
$params['export'] = null; // evitar Excel
$id_empleado = isset($params['id_empleado']) ? (int)$params['id_empleado'] : null;

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$url = $scheme.'://'.$host.$base.'/acciones.php?'.http_build_query(array_filter($params, fn($v)=>$v!==null));

$candidates = [
  'C:\\Program Files\\wkhtmltopdf\\bin\\wkhtmltopdf.exe',
  'C:\\Program Files (x86)\\wkhtmltopdf\\bin\\wkhtmltopdf.exe',
  'wkhtmltopdf.exe'
];
$wk = null; foreach ($candidates as $c) { if (is_file($c)) { $wk = $c; break; } }

if ($wk) {
  $tmp = tempnam(sys_get_temp_dir(), 'rp_'); $out = $tmp.'.pdf'; @unlink($tmp);
  $cmd = '"'. $wk .'" --quiet --print-media-type --page-size A4 --encoding utf-8 '
       . ' --margin-top 12mm --margin-right 12mm --margin-bottom 12mm --margin-left 12mm '
       . escapeshellarg($url) .' '. escapeshellarg($out);
  $desc = [1 => ['pipe','w'], 2 => ['pipe','w']];
  $proc = proc_open($cmd, $desc, $pipes);
  if (is_resource($proc)) { $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]); $code = proc_close($proc); }
  else { $code = 1; $stderr = 'No se pudo ejecutar wkhtmltopdf.'; }
  if ($code === 0 && is_file($out)) {
    header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="reporte_acciones_'.date('Ymd_His').'.pdf"'); header('Content-Length: '.filesize($out)); readfile($out); @unlink($out); exit;
  } else { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); echo "Error generando PDF (código $code)\n"; echo $stderr; exit; }
} else {
  header('Content-Type: text/html; charset=utf-8');
  ?>
  <!doctype html><html lang="es"><head><meta charset="utf-8"><title>Exportar PDF</title>
  <style>body{font-family:Arial,sans-serif;padding:20px} a.btn{display:inline-block;padding:10px 14px;border:1px solid #0b5ed7;color:#fff;background:#0b5ed7;border-radius:6px;text-decoration:none;margin-right:8px}</style>
  </head><body>
  <h3>Generación de PDF no disponible</h3>
  <p>No se encontró <code>wkhtmltopdf</code>. Usa “Imprimir” → “Guardar como PDF” o instala la herramienta.</p>
  <p><a class="btn" href="acciones.php?<?= htmlspecialchars(http_build_query($params)) ?>">Volver al reporte</a></p>
  </body></html>
  <?php
  exit;
}
