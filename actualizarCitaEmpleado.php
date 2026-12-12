<?php
session_start();
if (!isset($_SESSION['usuario']) || ($_SESSION['rol'] ?? '') !== 'empleado') { header('Location: inicioS.html'); exit; }
require_once 'conexion.php';
// Asegura las columnas necesarias en instalaciones con una base anterior.
$required = [
 'servicio_publicado' => 'TINYINT(1) NOT NULL DEFAULT 0',
 'servicio_veterinario_publicado' => 'TINYINT(1) NOT NULL DEFAULT 0',
 'mano_obra_estetica' => 'VARCHAR(160) NULL',
 'productos_estetica' => 'TEXT NULL',
 'costo_estetica' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
 'costo_productos' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
 'notas_estetica' => 'TEXT NULL',
 'foto_antes' => 'VARCHAR(255) NULL',
 'foto_despues' => 'VARCHAR(255) NULL',
 'diagnostico_veterinario' => 'TEXT NULL',
 'costo_consulta' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
 'medicamentos_veterinario' => 'TEXT NULL',
 'costo_medicamentos' => 'DECIMAL(10,2) NOT NULL DEFAULT 0',
 'notas_veterinario' => 'TEXT NULL'
];
$existing=[]; $cr=$conexion->query('SHOW COLUMNS FROM citas');
if($cr){while($cc=$cr->fetch_assoc()) $existing[]=$cc['Field'];}
foreach($required as $col=>$def){if(!in_array($col,$existing,true)){$conexion->query("ALTER TABLE citas ADD COLUMN `$col` $def");}}
$conexion->query("CREATE TABLE IF NOT EXISTS productos_bano_realizados (idregistro INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,idproducto INT UNSIGNED NULL,idcita INT UNSIGNED NULL,nombre_producto VARCHAR(120) NOT NULL,cantidad INT UNSIGNED NOT NULL,precio_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,costo_total DECIMAL(10,2) NOT NULL DEFAULT 0,unidad VARCHAR(30) NOT NULL DEFAULT 'artículos',registrado_por VARCHAR(100) NOT NULL,fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_prod_bano_fecha(fecha_registro)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conexion->query("CREATE TABLE IF NOT EXISTS medicamentos_utilizados (idregistro INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,idmedicamento INT UNSIGNED NULL,idcita INT UNSIGNED NULL,nombre_medicamento VARCHAR(140) NOT NULL,cantidad INT UNSIGNED NOT NULL,precio_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,costo_total DECIMAL(10,2) NOT NULL DEFAULT 0,unidad VARCHAR(30) NOT NULL DEFAULT 'artículos',registrado_por VARCHAR(100) NOT NULL,fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_med_fecha(fecha_registro)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Completa tablas antiguas que se crearon antes de guardar precios por artículo.
foreach ([
 'productos_bano_realizados' => ['precio_unitario'=>'DECIMAL(10,2) NOT NULL DEFAULT 0','costo_total'=>'DECIMAL(10,2) NOT NULL DEFAULT 0'],
 'medicamentos_utilizados' => ['precio_unitario'=>'DECIMAL(10,2) NOT NULL DEFAULT 0','costo_total'=>'DECIMAL(10,2) NOT NULL DEFAULT 0']
] as $tabla=>$campos) {
 $presentes=[]; $rr=$conexion->query("SHOW COLUMNS FROM `$tabla`");
 if($rr){while($xx=$rr->fetch_assoc()) $presentes[]=$xx['Field'];}
 foreach($campos as $campo=>$def){if(!in_array($campo,$presentes,true)) $conexion->query("ALTER TABLE `$tabla` ADD COLUMN `$campo` $def");}
}
$puesto=$_SESSION['puesto']??''; $id=(int)($_POST['idcita']??0); $estado=$_POST['estado']??'';
// El botón de envío del estilista publica la atención; no depende del valor del selector de estado.
$publicarEstetica = ($puesto==='Estilista' && ($_POST['accion_estetica']??'')==='publicar');
if ($publicarEstetica) { $estado='Atendida'; }
if($id<1){header('Location: Empleados.php#citas');exit;}
// Bloquea también por servidor que el veterinario modifique citas de estética.
$tipoStmt=$conexion->prepare('SELECT tipo,estado,servicio_publicado,servicio_veterinario_publicado FROM citas WHERE idcita=? LIMIT 1');
$tipoStmt->bind_param('i',$id); $tipoStmt->execute(); $citaTipo=$tipoStmt->get_result()->fetch_assoc();
$tipoCita=mb_strtolower((string)($citaTipo['tipo']??''),'UTF-8');
$esCitaEstetica=(mb_strpos($tipoCita,'estet')!==false || mb_strpos($tipoCita,'baño')!==false || mb_strpos($tipoCita,'bano')!==false || mb_strpos($tipoCita,'corte')!==false || mb_strpos($tipoCita,'arreglo')!==false);
if(!$citaTipo || ($puesto==='Veterinario' && $esCitaEstetica) || ($puesto==='Estilista' && !$esCitaEstetica)){ 
  header('Location: Empleados.php#citas'); exit;
}
function guardarFoto($campo,$id){
 if(empty($_FILES[$campo]['name']) || ($_FILES[$campo]['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) return null;
 if($_FILES[$campo]['error']!==UPLOAD_ERR_OK || $_FILES[$campo]['size']>4*1024*1024) return null;
 $info=getimagesize($_FILES[$campo]['tmp_name']); if(!$info) return null;
 $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$info['mime']??'']??null; if(!$ext)return null;
 $dir=__DIR__.'/uploads/estetica'; if(!is_dir($dir))mkdir($dir,0755,true);
 $name='cita_'.$id.'_'.$campo.'_'.bin2hex(random_bytes(4)).'.'.$ext;
 if(move_uploaded_file($_FILES[$campo]['tmp_name'],$dir.'/'.$name)) return 'uploads/estetica/'.$name; return null;
}
if($puesto==='Estilista' && in_array($estado,['Pendiente','Confirmada','En proceso','Atendida','Cancelada'],true)){
 if($estado!=='Atendida'){
  $st=$conexion->prepare('UPDATE citas SET estado=? WHERE idcita=? AND servicio_publicado=0');
  $st->bind_param('si',$estado,$id); $st->execute();
  header('Location: citas_estetica.php'); exit;
 }
 if(!empty($citaTipo['servicio_publicado'])){ $_SESSION['mensaje_estetica']='Esta atención ya fue enviada y está guardada en el archivo de mascotas atendidas.'; header('Location: citas_estetica.php'); exit; }
 $servicios=['Baño raza pequeña'=>100.00,'Baño raza mediana'=>150.00,'Baño raza grande'=>200.00,'Corte de pelo raza pequeña'=>150.00,'Corte de pelo raza mediana'=>200.00,'Corte de pelo raza grande'=>250.00,'Baño y corte raza pequeña'=>220.00,'Baño y corte raza mediana'=>280.00,'Baño y corte raza grande'=>350.00,'Corte de uñas'=>50.00,'Corte de uñas y limado'=>60.00,'Limpieza de oídos'=>40.00,'Cepillado y desenredado'=>80.00,'Deslanado'=>100.00,'Arreglo higiénico'=>70.00,'Limpieza de patitas'=>50.00];
 $manoObra=trim($_POST['mano_obra_estetica']??'');
 if(!isset($servicios[$manoObra])) $manoObra='';
 $costo=$manoObra!==''?$servicios[$manoObra]:0.00;
 $notas=trim($_POST['notas_estetica']??'');
 $antes=guardarFoto('foto_antes',$id); $despues=guardarFoto('foto_despues',$id);
 try {
  $conexion->begin_transaction();
  // Verifica que la cita exista y evita registrar consumos duplicados si no se seleccionó producto.
  $ver=$conexion->prepare('SELECT idcita FROM citas WHERE idcita=? FOR UPDATE');$ver->bind_param('i',$id);$ver->execute();if(!$ver->get_result()->fetch_assoc())throw new Exception('No se encontró la cita.');
  // Cada producto seleccionado se registra una sola vez; se pueden agregar varios productos distintos.
  $productosIds=array_values(array_unique(array_filter(array_map('intval',$_POST['productos_ids']??[]),fn($v)=>$v>0)));
  // Compatibilidad con formularios antiguos que enviaban un solo producto.
  if(!$productosIds && (int)($_POST['producto_id']??0)>0)$productosIds[]=(int)$_POST['producto_id'];
  foreach($productosIds as $productoId){
   $sp=$conexion->prepare('SELECT nombre,existencia,costo_unitario FROM inventario_bano WHERE idproducto=? FOR UPDATE');$sp->bind_param('i',$productoId);$sp->execute();$prod=$sp->get_result()->fetch_assoc();
   if(!$prod || (float)$prod['existencia']<1)throw new Exception('No hay existencia disponible de uno de los productos seleccionados.');
   $upd=$conexion->prepare('UPDATE inventario_bano SET existencia=existencia-1 WHERE idproducto=? AND existencia>=1');$upd->bind_param('i',$productoId);$upd->execute();if($upd->affected_rows!==1)throw new Exception('No se pudo descontar uno de los productos seleccionados.');
   $precio=(float)$prod['costo_unitario'];$costoTotal=$precio;$usuario=(string)($_SESSION['usuario']??'Estilista');
   $ins=$conexion->prepare('INSERT INTO productos_bano_realizados(idproducto,idcita,nombre_producto,cantidad,precio_unitario,costo_total,unidad,registrado_por) VALUES(?,?,?,?,?,?,?,?)');
   $nombreProducto=(string)$prod['nombre'];$cantidadProducto=1;$unidadProducto='producto';
   $ins->bind_param('iisiddss',$productoId,$id,$nombreProducto,$cantidadProducto,$precio,$costoTotal,$unidadProducto,$usuario);$ins->execute();
  }
  $sum=$conexion->prepare("SELECT GROUP_CONCAT(nombre_producto ORDER BY idregistro SEPARATOR ', ') AS lista, COALESCE(SUM(costo_total),0) AS total FROM productos_bano_realizados WHERE idcita=?");$sum->bind_param('i',$id);$sum->execute();$tot=$sum->get_result()->fetch_assoc();
  $lista=$tot['lista']??'';$costoProductos=(float)($tot['total']??0);
  $sql="UPDATE citas SET estado=?,mano_obra_estetica=?,productos_estetica=?,costo_estetica=?,costo_productos=?,notas_estetica=?,foto_antes=COALESCE(?,foto_antes),foto_despues=COALESCE(?,foto_despues),servicio_publicado=1 WHERE idcita=?";
  $st=$conexion->prepare($sql);$st->bind_param('sssddsssi',$estado,$manoObra,$lista,$costo,$costoProductos,$notas,$antes,$despues,$id);$st->execute();
  $conexion->commit();
  // La cita queda atendida, desaparece de la agenda activa y se publica en Mis atenciones del cliente.
  $_SESSION['mensaje_estetica']='Servicio enviado correctamente al cliente. La cita salió de la agenda y quedó guardada en el historial.';
 } catch(Throwable $e){$conexion->rollback();$_SESSION['mensaje_estetica']=$e->getMessage();}
} elseif($puesto==='Recepcionista' && in_array($estado,['Pendiente','Confirmada','Cancelada'],true)){
 $st=$conexion->prepare('UPDATE citas SET estado=? WHERE idcita=?');$st->bind_param('si',$estado,$id);$st->execute();
} elseif($puesto==='Veterinario' && $estado==='Atendida'){
 if(!empty($citaTipo['servicio_veterinario_publicado'])){ $_SESSION['mensaje_vet']='Esta atención ya fue enviada y está guardada en el archivo de mascotas atendidas.'; header('Location: Empleados.php#citas'); exit; }
 $diagnostico=trim($_POST['diagnostico_veterinario']??'');$notas=trim($_POST['notas_veterinario']??'');$costoConsulta=(float)($_POST['costo_consulta']??0);$idmed=(int)($_POST['idmedicamento']??0);$cantidad=(int)($_POST['cantidad_medicamento']??0);
 if($diagnostico==='' || $costoConsulta<0){$_SESSION['mensaje_vet']='Completa el diagnóstico y revisa el costo.';header('Location: Empleados.php#citas');exit;}
 $uid=(int)($_SESSION['idusuario']??0);if($uid<1){$q=$conexion->prepare('SELECT idusuario FROM usuarios WHERE nombreusuario=? LIMIT 1');$q->bind_param('s',$_SESSION['usuario']);$q->execute();$uid=(int)($q->get_result()->fetch_assoc()['idusuario']??0);}
 try{
  $conexion->begin_transaction();
  if($idmed>0){if($cantidad<=0)throw new Exception('Indica una cantidad válida del medicamento.');$sm=$conexion->prepare('SELECT nombre,unidad,existencia,costo_unitario FROM inventario_medicamentos WHERE idmedicamento=? FOR UPDATE');$sm->bind_param('i',$idmed);$sm->execute();$med=$sm->get_result()->fetch_assoc();if(!$med||(float)$med['existencia']<$cantidad)throw new Exception('No hay existencias suficientes del medicamento.');$um=$conexion->prepare('UPDATE inventario_medicamentos SET existencia=existencia-? WHERE idmedicamento=? AND existencia>=?');$um->bind_param('iii',$cantidad,$idmed,$cantidad);$um->execute();if($um->affected_rows!==1)throw new Exception('No se pudo descontar el medicamento.');$precio=(float)$med['costo_unitario'];$total=round($precio*$cantidad,2);$usuario=(string)$_SESSION['usuario'];$im=$conexion->prepare('INSERT INTO medicamentos_utilizados(idmedicamento,idcita,nombre_medicamento,cantidad,precio_unitario,costo_total,unidad,registrado_por) VALUES(?,?,?,?,?,?,?,?)');$nombreMedicamento=(string)$med['nombre'];$unidadMedicamento=(string)$med['unidad'];
   $im->bind_param('iisiddss',$idmed,$id,$nombreMedicamento,$cantidad,$precio,$total,$unidadMedicamento,$usuario);$im->execute();}
  $sm=$conexion->prepare("SELECT GROUP_CONCAT(CONCAT(nombre_medicamento, ' (', cantidad, ' ', unidad, ')') ORDER BY idregistro SEPARATOR ', ') AS lista, COALESCE(SUM(costo_total),0) AS total FROM medicamentos_utilizados WHERE idcita=?");$sm->bind_param('i',$id);$sm->execute();$sum=$sm->get_result()->fetch_assoc();$lista=$sum['lista']??'';$costoMed=(float)($sum['total']??0);
  $up=$conexion->prepare('UPDATE citas SET estado=?,diagnostico_veterinario=?,costo_consulta=?,medicamentos_veterinario=?,costo_medicamentos=?,notas_veterinario=?,servicio_veterinario_publicado=1 WHERE idcita=?');
  $up->bind_param('ssdsdsi',$estado,$diagnostico,$costoConsulta,$lista,$costoMed,$notas,$id);$up->execute();
  $conexion->commit();
 }catch(Throwable $e){$conexion->rollback();$_SESSION['mensaje_vet']=$e->getMessage();}
}
header('Location: '.($puesto==='Estilista'?'citas_estetica.php':'Empleados.php#citas'));exit;
?>
