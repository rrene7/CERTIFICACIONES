<?php
function matrix_load_catalogos(PDO $pdo): array {
  $cat = ['unidades'=>[], 'zonas'=>[], 'rangos'=>[], 'tsangre'=>[]];
  try{ $st=$pdo->query("SELECT id, COALESCE(nombre,guid) FROM cat_unidades ORDER BY nombre IS NULL, nombre"); while($r=$st->fetch(PDO::FETCH_NUM)){ $cat['unidades'][(int)$r[0]]=(string)$r[1]; } }catch(Throwable $e){}
  try{ $st=$pdo->query("SELECT id, nombre FROM cat_zonas WHERE activo=1 ORDER BY nombre"); while($r=$st->fetch(PDO::FETCH_NUM)){ $cat['zonas'][(int)$r[0]]=(string)$r[1]; } }catch(Throwable $e){}
  try{ $st=$pdo->query("SELECT id, nombre FROM cat_rangos WHERE activo=1 ORDER BY nombre"); while($r=$st->fetch(PDO::FETCH_NUM)){ $cat['rangos'][(int)$r[0]]=(string)$r[1]; } }catch(Throwable $e){}
  try{ $st=$pdo->query("SELECT id, nombre FROM cat_tipos_sangre WHERE activo=1 ORDER BY nombre"); while($r=$st->fetch(PDO::FETCH_NUM)){ $cat['tsangre'][(int)$r[0]]=(string)$r[1]; } }catch(Throwable $e){}
  return $cat;
}
?>
