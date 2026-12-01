<?php
$ced = preg_replace('/[^0-9-]/','', $_GET['cedula'] ?? '');
if ($ced === '') { http_response_code(400); exit; }
$base = __DIR__.'/uploads/fotos/';
$candidates = [
  $base.str_replace('-','',$ced).'.jpg',
  $base.$ced.'.jpg',
  $base.str_replace('-','',$ced).'.jpeg',
  $base.$ced.'.jpeg',
  $base.str_replace('-','',$ced).'.png',
  $base.$ced.'.png',
];
foreach ($candidates as $p) {
  if (is_file($p)) {
    $ext = strtolower(pathinfo($p, PATHINFO_EXTENSION));
    $mime = $ext==='png' ? 'image/png' : 'image/jpeg';
    header('Content-Type: '.$mime);
    header('Cache-Control: public, max-age=86400');
    readfile($p);
    exit;
  }
}
http_response_code(404);
