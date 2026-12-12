<?php
session_start();
$rol = strtolower(trim((string)($_SESSION['rol'] ?? '')));
$puesto = mb_strtolower(trim((string)($_SESSION['puesto'] ?? '')), 'UTF-8');
if (!isset($_SESSION['usuario']) || !(($rol === 'administrador') || ($rol === 'empleado' && in_array($puesto, ['estilista', 'estilista para mascotas'], true)))) {
    http_response_code(403); exit('No tienes permiso para acceder a este inventario.');
}
require_once 'conexion.php';
$conexion->query("CREATE TABLE IF NOT EXISTS inventario_bano (
 idproducto INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(120) NOT NULL,
 marca VARCHAR(100) NULL,
 tipo VARCHAR(80) NOT NULL,
 descripcion TEXT NULL,
 existencia DECIMAL(10,2) NOT NULL DEFAULT 0,
 costo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,
 unidad VARCHAR(30) NOT NULL DEFAULT 'piezas',
 existencia_minima DECIMAL(10,2) NOT NULL DEFAULT 1,
 fecha_caducidad DATE NULL,
 actualizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_bano_tipo(tipo), INDEX idx_bano_nombre(nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
// Agregar columna de fotografía en instalaciones existentes.
$colsFoto = $conexion->query("SHOW COLUMNS FROM inventario_bano LIKE 'foto_producto'");
if ($colsFoto && $colsFoto->num_rows === 0) { $conexion->query("ALTER TABLE inventario_bano ADD COLUMN foto_producto VARCHAR(255) NULL AFTER descripcion"); }
$conexion->query("CREATE TABLE IF NOT EXISTS productos_bano_realizados (
 idregistro INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 idproducto INT UNSIGNED NULL,
 idcita INT UNSIGNED NULL,
 nombre_producto VARCHAR(120) NOT NULL,
 cantidad DECIMAL(10,2) NOT NULL,
 precio_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,
 costo_total DECIMAL(10,2) NOT NULL DEFAULT 0,
 unidad VARCHAR(30) NOT NULL,
 registrado_por VARCHAR(100) NOT NULL,
 fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_prod_bano_fecha(fecha_registro),
 CONSTRAINT fk_pbr_producto FOREIGN KEY (idproducto) REFERENCES inventario_bano(idproducto) ON DELETE SET NULL ON UPDATE CASCADE,
 CONSTRAINT fk_pbr_cita FOREIGN KEY (idcita) REFERENCES citas(idcita) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
// Migraciones automáticas para instalaciones que ya tenían inventario.
foreach ([
  'inventario_bano' => ['costo_unitario' => 'DECIMAL(10,2) NOT NULL DEFAULT 0'],
  'productos_bano_realizados' => ['precio_unitario' => 'DECIMAL(10,2) NOT NULL DEFAULT 0', 'costo_total' => 'DECIMAL(10,2) NOT NULL DEFAULT 0']
] as $tabla => $campos) {
  foreach ($campos as $campo => $def) {
    $check = $conexion->query("SHOW COLUMNS FROM `$tabla` LIKE '$campo'");
    if ($check && $check->num_rows === 0) $conexion->query("ALTER TABLE `$tabla` ADD COLUMN `$campo` $def");
  }
}
$conexion->query("ALTER TABLE citas ADD COLUMN IF NOT EXISTS costo_productos DECIMAL(10,2) NOT NULL DEFAULT 0");
$esAdmin = $rol === 'administrador';
$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $accion = $_POST['accion'] ?? '';
  try {
    if ($accion === 'agregar' && $esAdmin) {
      $nombre=trim($_POST['nombre']??''); $marca=trim($_POST['marca']??''); $tipo=trim($_POST['tipo']??''); $descripcion=trim($_POST['descripcion']??'');
      $existencia=(float)($_POST['existencia']??0); $costoUnitario=(float)($_POST['costo_unitario']??0); $unidad=trim($_POST['unidad']??'piezas'); $min=(float)($_POST['existencia_minima']??1); $cad=trim($_POST['fecha_caducidad']??'');
      if($nombre===''||$tipo===''||$existencia<0||$min<0||$costoUnitario<0) throw new Exception('Revisa los datos del producto.');
      // Se guarda el vínculo de la imagen, no se sube un archivo al servidor.
      $fotoRuta = trim($_POST['foto_producto'] ?? '');
      if ($fotoRuta !== '') {
        if (!filter_var($fotoRuta, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($fotoRuta, PHP_URL_SCHEME)), ['http','https'], true)) {
          throw new Exception('Escribe un vínculo válido de imagen que comience con https:// o http://.');
        }
      } else { $fotoRuta = null; }
      $s=$conexion->prepare("INSERT INTO inventario_bano(nombre,marca,tipo,descripcion,foto_producto,existencia,costo_unitario,unidad,existencia_minima,fecha_caducidad) VALUES(?,?,?,?,?,?,?,?,?,NULLIF(?,''))");
      $s->bind_param('sssssddsds',$nombre,$marca,$tipo,$descripcion,$fotoRuta,$existencia,$costoUnitario,$unidad,$min,$cad); $s->execute(); $mensaje='Producto de baño agregado.';
    } elseif ($accion === 'ajustar' && $esAdmin) {
      $id=(int)($_POST['idproducto']??0); $nueva=(float)($_POST['existencia']??-1);
      if($id<1||$nueva<0) throw new Exception('La existencia no puede ser negativa.');
      $s=$conexion->prepare('UPDATE inventario_bano SET existencia=? WHERE idproducto=?'); $s->bind_param('di',$nueva,$id); $s->execute(); $mensaje='Existencias actualizadas.';
    } elseif ($accion === 'consumir') {
      $id=(int)($_POST['idproducto']??0); $cantidad=(float)($_POST['cantidad']??0);
      if($id<1||$cantidad<=0) throw new Exception('Indica una cantidad válida.');
      $idcita=(int)($_POST['idcita']??0);
      $conexion->begin_transaction();
      $s=$conexion->prepare('SELECT nombre,unidad,existencia,costo_unitario FROM inventario_bano WHERE idproducto=? FOR UPDATE');
      $s->bind_param('i',$id); $s->execute(); $prod=$s->get_result()->fetch_assoc();
      if(!$prod || (float)$prod['existencia'] < $cantidad) throw new Exception('No hay existencias suficientes para agregar este producto al baño.');
      $u=$conexion->prepare('UPDATE inventario_bano SET existencia=existencia-? WHERE idproducto=? AND existencia>=?'); $u->bind_param('did',$cantidad,$id,$cantidad); $u->execute(); if($u->affected_rows!==1) throw new Exception('No se pudo descontar el producto. Verifica las existencias disponibles.');
      $citaNull=$idcita>0?$idcita:null;
      $precio=(float)$prod['costo_unitario']; $costoTotal=round($precio*$cantidad,2);
      $l=$conexion->prepare('INSERT INTO productos_bano_realizados(idproducto,idcita,nombre_producto,cantidad,precio_unitario,costo_total,unidad,registrado_por) VALUES(?,?,?,?,?,?,?,?)');
      $usuarioRegistro=(string)($_SESSION['usuario']??'Estilista');
      $l->bind_param('iisdddss',$id,$citaNull,$prod['nombre'],$cantidad,$precio,$costoTotal,$prod['unidad'],$usuarioRegistro);
      $l->execute();
      if ($citaNull) {
        $res=$conexion->prepare("SELECT GROUP_CONCAT(CONCAT(nombre_producto, ' (', cantidad, ' ', unidad, ')') ORDER BY idregistro SEPARATOR ', ') AS lista, COALESCE(SUM(costo_total),0) AS total FROM productos_bano_realizados WHERE idcita=?");
        $res->bind_param('i',$citaNull); $res->execute(); $datos=$res->get_result()->fetch_assoc();
        $up=$conexion->prepare('UPDATE citas SET productos_estetica=?, costo_productos=? WHERE idcita=?');
        $lista=$datos['lista']??''; $total=(float)($datos['total']??0); $up->bind_param('sdi',$lista,$total,$citaNull); $up->execute();
      }
      $conexion->commit();
      $mensaje='Producto agregado a Productos realizados y existencia descontada.';
    } elseif ($accion === 'eliminar_realizado') {
      $idregistro=(int)($_POST['idregistro']??0);
      if($idregistro<1) throw new Exception('Registro no válido.');
      $conexion->begin_transaction();
      $buscar=$conexion->prepare('SELECT idproducto,idcita,cantidad FROM productos_bano_realizados WHERE idregistro=? FOR UPDATE');
      $buscar->bind_param('i',$idregistro); $buscar->execute(); $usado=$buscar->get_result()->fetch_assoc();
      if(!$usado) throw new Exception('El registro ya no existe.');
      if(!empty($usado['idproducto'])) {
        $devolver=$conexion->prepare('UPDATE inventario_bano SET existencia=existencia+? WHERE idproducto=?');
        $devolver->bind_param('di',$usado['cantidad'],$usado['idproducto']); $devolver->execute();
      }
      $borrar=$conexion->prepare('DELETE FROM productos_bano_realizados WHERE idregistro=?');
      $borrar->bind_param('i',$idregistro); $borrar->execute();
      $idcita=(int)($usado['idcita']??0);
      if($idcita>0) {
        $res=$conexion->prepare("SELECT GROUP_CONCAT(CONCAT(nombre_producto, ' (', cantidad, ' ', unidad, ')') ORDER BY idregistro SEPARATOR ', ') AS lista, COALESCE(SUM(costo_total),0) AS total FROM productos_bano_realizados WHERE idcita=?");
        $res->bind_param('i',$idcita); $res->execute(); $datos=$res->get_result()->fetch_assoc();
        $up=$conexion->prepare('UPDATE citas SET productos_estetica=?, costo_productos=? WHERE idcita=?');
        $lista=$datos['lista']??''; $total=(float)($datos['total']??0); $up->bind_param('sdi',$lista,$total,$idcita); $up->execute();
      }
      $conexion->commit(); $mensaje='Registro eliminado; la cantidad se devolvió al inventario y se actualizó el costo de la cita.';
    } elseif ($accion === 'eliminar' && $esAdmin) {
      $id=(int)($_POST['idproducto']??0); $s=$conexion->prepare('DELETE FROM inventario_bano WHERE idproducto=?'); $s->bind_param('i',$id); $s->execute(); $mensaje='Producto eliminado del inventario.';
    } else { throw new Exception('Acción no permitida.'); }
  } catch(Throwable $e) { try{$conexion->rollback();}catch(Throwable $ignorar){} $mensaje=$e->getMessage(); }
}
$productos=$conexion->query('SELECT * FROM inventario_bano ORDER BY tipo,nombre');
$citasDisponibles=$conexion->query("SELECT idcita,mascota,tipo,fecha_hora FROM citas WHERE LOWER(tipo) LIKE '%baño%' OR LOWER(tipo) LIKE '%bano%' OR LOWER(tipo) LIKE '%estet%' OR LOWER(tipo) LIKE '%corte%' ORDER BY fecha_hora DESC LIMIT 100");
$realizados=$conexion->query('SELECT r.*,c.mascota FROM productos_bano_realizados r LEFT JOIN citas c ON c.idcita=r.idcita ORDER BY r.fecha_registro DESC LIMIT 100');
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inventario de baño | Patitas</title><link rel="stylesheet" href="estilo.css"><link rel="stylesheet" href="paneles.css"><style>
.inv-wrap{max-width:1200px;margin:35px auto;padding:0 18px}.inv-card{background:#fff;border:1px solid #f2d5e0;border-radius:18px;padding:22px;margin:20px 0;box-shadow:0 5px 18px #dc78a01a}.inv-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}.inv-form label{display:block;color:#805065;font-weight:600}.inv-form input,.inv-form select,.inv-form textarea{width:100%;padding:10px;border:1px solid #efc4d5;border-radius:10px}.inv-form button,.inv-btn{border:0;border-radius:10px;padding:10px 15px;background:#e889ad;color:#fff;font-weight:700;cursor:pointer}.inv-table{width:100%;border-collapse:collapse;min-width:850px}.inv-table th,.inv-table td{padding:10px;border-bottom:1px solid #f3dce5;text-align:left}.inv-table th{background:#fff2f7;color:#a94f76}.inv-table input{max-width:90px;padding:6px;border:1px solid #efc4d5;border-radius:8px}.bajo{color:#bd365f;font-weight:bold}.ok{color:#43845a;font-weight:bold}.mensaje{padding:12px;background:#fff1f6;border-radius:10px;color:#914464}.acciones{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.admin-product-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:24px;padding:8px}.admin-product-card{background:#fff;border:1px solid #f4d8e3;border-radius:20px;padding:20px;text-align:center;box-shadow:0 8px 24px #d66b9417;display:flex;flex-direction:column;align-items:center;gap:12px;min-width:0}.admin-product-image{height:180px;width:100%;max-width:210px;background:#fff5f9;border-radius:16px;display:flex;align-items:center;justify-content:center;overflow:hidden}.admin-product-image img{width:100%;height:100%;object-fit:contain}.admin-product-image span{font-size:56px}.admin-product-card h3{margin:2px 0;color:#c65383;font-size:20px}.admin-desc{color:#806b78;min-height:42px;margin:0}.admin-badge{background:#ffdae5;color:#a83e68;padding:5px 10px;border-radius:8px;font-size:12px}.admin-price{font-size:25px;color:#d64f8a}.admin-stock{font-size:14px;color:#806b78}.admin-stock-form{width:100%;display:flex;align-items:end;gap:7px;justify-content:center;flex-wrap:wrap}.admin-stock-form label{font-size:12px;color:#806b78}.admin-stock-form input{width:90px;padding:8px;border:1px solid #efc4d5;border-radius:8px}.admin-product-card form:not(.admin-stock-form),.admin-product-card>a{width:100%}.admin-delete-btn,.admin-sell-btn{display:block;width:100%;box-sizing:border-box;border:0;border-radius:12px;padding:13px 10px;color:#fff;text-decoration:none;font-weight:700;cursor:pointer;font-size:15px}.admin-delete-btn{background:#bd5279}.admin-sell-btn{background:#e982aa}.admin-delete-btn:hover,.admin-sell-btn:hover{filter:brightness(.96)}@media(max-width:600px){.admin-product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;padding:0}.admin-product-card{padding:12px}.admin-product-image{height:130px}.admin-product-card h3{font-size:16px}.admin-price{font-size:21px}}
</style></head><body><nav class="navbar"><a class="navbar-brand" href="<?= $esAdmin?'Administrador.php':'Empleados.php' ?>">🐾 Patitas</a><a class="nav-link" href="<?= $esAdmin?'Administrador.php':'Empleados.php' ?>">Volver al panel</a><a class="nav-link" href="cerrarSesion.php">Cerrar sesión</a></nav>
<main class="inv-wrap"><h1>🧴 Inventario de productos de baño</h1><p>Control independiente de champús, acondicionadores, productos antipulgas y otros artículos utilizados en los servicios de higiene y estética.</p>
<?php if($mensaje!==''): ?><p class="mensaje"><?=htmlspecialchars($mensaje)?></p><?php endif; ?>
<?php if($esAdmin): ?><section class="inv-card"><h2>Agregar producto de baño</h2><form class="inv-form" method="POST"><input type="hidden" name="accion" value="agregar"><label>Nombre del producto<input name="nombre" maxlength="120" required></label><label>Marca<input name="marca" maxlength="100"></label><label>Tipo<select name="tipo" required><option value="Champú">Champú</option><option value="Acondicionador">Acondicionador</option><option value="Antipulgas">Antipulgas</option><option value="Higiene de oídos">Higiene de oídos</option><option value="Limpieza dental">Limpieza dental</option><option value="Perfume">Perfume</option><option value="Desenredante">Desenredante</option><option value="Otro">Otro</option></select></label><label>Existencia inicial<input type="number" name="existencia" min="0" step="0.01" value="0" required></label><label>Costo por unidad ($)<input type="number" name="costo_unitario" min="0" step="0.01" value="0" required></label><label>Unidad<select name="unidad"><option>piezas</option><option>litros</option><option>mililitros</option><option>kilogramos</option><option>gramos</option></select></label><label>Existencia mínima<input type="number" name="existencia_minima" min="0" step="0.01" value="1"></label><label>Caducidad (opcional)<input type="date" name="fecha_caducidad"></label><label>Vínculo de la imagen del producto<input type="url" name="foto_producto" placeholder="https://sitio.com/imagen.jpg"><small>Pega el enlace directo de la imagen.</small></label><label style="grid-column:1/-1">Descripción<textarea name="descripcion" rows="2"></textarea></label><button type="submit">Guardar producto</button></form></section><?php endif; ?>
<?php if($esAdmin): ?>
<section class="inv-card"><h2>Productos registrados</h2><div class="admin-product-grid">
<?php if($productos && $productos->num_rows): while($p=$productos->fetch_assoc()): ?>
<article class="admin-product-card">
  <div class="admin-product-image"><?php if(!empty($p['foto_producto'])): ?><img src="<?=htmlspecialchars($p['foto_producto'],ENT_QUOTES)?>" alt="<?=htmlspecialchars($p['nombre'],ENT_QUOTES)?>" onerror="this.style.display='none';this.parentElement.classList.add('sin-imagen')"><?php else: ?><span>🧴</span><?php endif; ?></div>
  <h3><?=htmlspecialchars($p['nombre'])?></h3><p class="admin-desc"><?=htmlspecialchars($p['descripcion']?:'Producto para baño y cuidado de mascotas.')?></p>
  <span class="admin-badge"><?=htmlspecialchars($p['tipo'])?></span>
  <strong class="admin-price">$<?=number_format((float)$p['costo_unitario'],2)?></strong>
  <span class="admin-stock">Disponibles: <?=htmlspecialchars(rtrim(rtrim(number_format((float)$p['existencia'],2,'.',''),'0'),'.').' '.$p['unidad'])?></span>
  <form method="POST" class="admin-stock-form"><input type="hidden" name="accion" value="ajustar"><input type="hidden" name="idproducto" value="<?=(int)$p['idproducto']?>"><label>Actualizar existencias<input aria-label="Nueva existencia" type="number" name="existencia" min="0" step="0.01" value="<?=htmlspecialchars((string)$p['existencia'])?>"></label><button class="inv-btn" type="submit">Actualizar</button></form>
  <form method="POST" onsubmit="return confirm('¿Eliminar este producto del inventario?')"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="idproducto" value="<?=(int)$p['idproducto']?>"><button class="admin-delete-btn" type="submit">Eliminar producto</button></form>
  <a class="admin-sell-btn" href="ventas_inventario.php?tipo=bano&amp;id=<?=(int)$p['idproducto']?>">🛍️ Vender a cliente</a>
</article>
<?php endwhile; else: ?><p>Aún no hay productos de baño registrados.</p><?php endif; ?></div></section>
<?php else: ?><section class="inv-card"><h2>Productos registrados</h2><div style="overflow-x:auto"><table class="inv-table"><thead><tr><th>Producto</th><th>Marca</th><th>Tipo</th><th>Existencia</th><th>Costo por unidad</th><th>Mínimo</th><th>Caducidad</th><th>Estado</th><th>Agregar para el baño</th></tr></thead><tbody>
<?php if($productos && $productos->num_rows): while($p=$productos->fetch_assoc()): ?><tr><td><?php if(!empty($p['foto_producto'])): ?><img src="<?=htmlspecialchars($p['foto_producto'])?>" alt="Fotografía de <?=htmlspecialchars($p['nombre'])?>" style="width:76px;height:76px;object-fit:cover;border-radius:12px;display:block;margin-bottom:6px"><?php endif; ?><strong><?=htmlspecialchars($p['nombre'])?></strong><br><small><?=htmlspecialchars($p['descripcion']??'')?></small></td><td><?=htmlspecialchars($p['marca']?:'—')?></td><td><?=htmlspecialchars($p['tipo'])?></td><td><?=htmlspecialchars(rtrim(rtrim(number_format((float)$p['existencia'],2,'.',''), '0'),'.'))?> <?=htmlspecialchars($p['unidad'])?></td><td>$<?=number_format((float)$p['costo_unitario'],2)?></td><td><?=htmlspecialchars((string)$p['existencia_minima'])?></td><td><?=htmlspecialchars($p['fecha_caducidad']?:'—')?></td><td><?=((float)$p['existencia'] <= (float)$p['existencia_minima'])?'<span class="bajo">Existencia baja</span>':'<span class="ok">Disponible</span>'?></td><td><div class="acciones"><?php if($esAdmin): ?><form method="POST"><input type="hidden" name="accion" value="ajustar"><input type="hidden" name="idproducto" value="<?=(int)$p['idproducto']?>"><input aria-label="Nueva existencia" type="number" name="existencia" min="0" step="0.01" value="<?=htmlspecialchars((string)$p['existencia'])?>"><button class="inv-btn">Actualizar</button></form><?php endif; ?><form method="POST"><input type="hidden" name="accion" value="consumir"><input type="hidden" name="idproducto" value="<?=(int)$p['idproducto']?>"><input aria-label="Cantidad utilizada" type="number" name="cantidad" min="0.01" step="0.01" placeholder="Cantidad" required><select name="idcita" aria-label="Cita relacionada"><option value="0">Sin cita específica</option><?php if($citasDisponibles): while($ct=$citasDisponibles->fetch_assoc()): ?><option value="<?=(int)$ct['idcita']?>"><?=htmlspecialchars($ct['mascota'].' · '.$ct['tipo'].' · '.date('d/m/Y',strtotime($ct['fecha_hora'])))?></option><?php endwhile; endif; ?></select><button class="inv-btn">Agregar para el baño</button></form><?php if($esAdmin): ?><form method="POST" onsubmit="return confirm('¿Eliminar este producto del inventario?')"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="idproducto" value="<?=(int)$p['idproducto']?>"><button class="inv-btn" style="background:#c94b70">Eliminar</button></form><?php endif; ?></div></td></tr><?php endwhile; else: ?><tr><td colspan="9">Aún no hay productos de baño registrados.<?php if(!$esAdmin): ?> Solicita al administrador que agregue productos.<?php endif; ?></td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; ?>
<section class="inv-card"><h2>🛁 Productos realizados</h2><p>Cada producto agregado para un baño o servicio queda registrado aquí y se descuenta del inventario.</p><div style="overflow-x:auto"><table class="inv-table"><thead><tr><th>Producto</th><th>Cantidad utilizada</th><th>Costo</th><th>Mascota</th><th>Registrado por</th><th>Fecha</th><th>Acciones</th></tr></thead><tbody><?php if($realizados && $realizados->num_rows): while($rr=$realizados->fetch_assoc()): ?><tr><td><?=htmlspecialchars($rr['nombre_producto'])?></td><td><?=htmlspecialchars((string)$rr['cantidad'].' '.$rr['unidad'])?></td><td>$<?=number_format((float)$rr['costo_total'],2)?></td><td><?=htmlspecialchars($rr['mascota']?:'Sin cita específica')?></td><td><?=htmlspecialchars($rr['registrado_por'])?></td><td><?=htmlspecialchars(date('d/m/Y H:i',strtotime($rr['fecha_registro'])))?></td><td><form method="POST" onsubmit="return confirm('¿Eliminar este producto utilizado? La cantidad se devolverá al inventario.');"><input type="hidden" name="accion" value="eliminar_realizado"><input type="hidden" name="idregistro" value="<?=(int)$rr['idregistro']?>"><button class="inv-btn" type="submit" style="background:#c94b70">🗑 Eliminar</button></form></td></tr><?php endwhile; else: ?><tr><td colspan="7">Todavía no hay productos agregados a servicios de baño.</td></tr><?php endif; ?></tbody></table></div></section></main></body></html>
