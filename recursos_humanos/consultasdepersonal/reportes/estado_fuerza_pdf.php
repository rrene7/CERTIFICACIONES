<?php
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
$url = $scheme.'://'.$host.$base.'/estado_fuerza.php?'.http_build_query($_GET + ['print'=>'1','export'=>null]);
$candidates = [
  'C:\\Program Files\\wkhtmltopdf\\bin\\wkhtmltopdf.exe',
  'C:\\Program Files (x86)\\wkhtmltopdf\\bin\\wkhtmltopdf.exe',
  'wkhtmltopdf.exe'
];
$wk = null; foreach ($candidates as $c) { if (is_file($c)) { $wk = $c; break; } }
if ($wk) {
  $tmp = tempnam(sys_get_temp_dir(), 'ef_'); $out = $tmp.'.pdf'; @unlink($tmp);
  $cmd = '"'. $wk .'" --quiet --print-media-type --page-size A4 --encoding utf-8 '
       . ' --margin-top 12mm --margin-right 12mm --margin-bottom 12mm --margin-left 12mm '
       . escapeshellarg($url) .' '. escapeshellarg($out);
  $desc = [1 => ['pipe','w'], 2 => ['pipe','w']];
  $proc = proc_open($cmd, $desc, $pipes);
  if (is_resource($proc)) { $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]); $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]); $code = proc_close($proc); }
  else { $code = 1; $stderr = 'No se pudo ejecutar wkhtmltopdf.'; }
  if ($code === 0 && is_file($out)) { header('Content-Type: application/pdf'); header('Content-Disposition: attachment; filename="estado_fuerza_'.date('Ymd_His').'.pdf"'); header('Content-Length: '.filesize($out)); readfile($out); @unlink($out); exit; }
  else { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); echo "Error generando PDF (código $code)\n"; echo $stderr; exit; }
} else { header('Content-Type: text/html; charset=utf-8'); ?><!doctype html><html><body style="font-family:Arial;padding:20px"><h3>No hay wkhtmltopdf</h3><p>Instálalo o usa Imprimir → PDF.</p></body></html><?php }
