<?php
session_start();
if (!isset($_SESSION['usuario']) || ($_SESSION['rol'] ?? '') !== 'empleado') {
    header('Location: inicioS.html'); exit;
}
require_once 'conexion.php';
$puesto = $_SESSION['puesto'] ?? '';
if (!in_array($puesto, ['Veterinario', 'Recepcionista', 'Estilista'], true)) {
    http_response_code(403); die('Tu cuenta no tiene un puesto válido. Solicita al administrador que revise tu registro.');
}
// Separar las agendas por especialidad: estética/baño solo corresponde al estilista.
$tipoNormalizado = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(c.tipo,''),'á','a'),'é','e'),'í','i'),'ó','o'),'ñ','n'))";
$esEstetica = "($tipoNormalizado LIKE '%estet%' OR $tipoNormalizado LIKE '%bano%' OR $tipoNormalizado LIKE '%corte%' OR $tipoNormalizado LIKE '%arreglo%')";
// Campos adicionales del flujo de estética (compatibles con bases ya creadas).
$columnas = [];
$rCols = $conexion->query("SHOW COLUMNS FROM citas");
if ($rCols) { while ($col = $rCols->fetch_assoc()) $columnas[] = $col['Field']; }
if (!in_array('especie', $columnas, true)) $conexion->query("ALTER TABLE citas ADD COLUMN especie VARCHAR(60) NOT NULL DEFAULT 'No especificada' AFTER mascota");
if (!in_array('notas_estetica', $columnas, true)) $conexion->query('ALTER TABLE citas ADD COLUMN notas_estetica TEXT NULL');
if (!in_array('productos_estetica', $columnas, true)) $conexion->query('ALTER TABLE citas ADD COLUMN productos_estetica VARCHAR(255) NULL');
if (!in_array('foto_antes', $columnas, true)) $conexion->query('ALTER TABLE citas ADD COLUMN foto_antes VARCHAR(255) NULL');
if (!in_array('foto_despues', $columnas, true)) $conexion->query('ALTER TABLE citas ADD COLUMN foto_despues VARCHAR(255) NULL');
if (!in_array('costo_estetica', $columnas, true)) $conexion->query('ALTER TABLE citas ADD COLUMN costo_estetica DECIMAL(10,2) NULL');
foreach (['diagnostico_veterinario'=>'TEXT NULL','costo_consulta'=>'DECIMAL(10,2) NOT NULL DEFAULT 0','medicamentos_veterinario'=>'TEXT NULL','costo_medicamentos'=>'DECIMAL(10,2) NOT NULL DEFAULT 0','notas_veterinario'=>'TEXT NULL','servicio_veterinario_publicado'=>'TINYINT(1) NOT NULL DEFAULT 0'] as $campo=>$def) { if (!in_array($campo,$columnas,true)) $conexion->query("ALTER TABLE citas ADD COLUMN $campo $def"); }
$conexion->query("CREATE TABLE IF NOT EXISTS medicamentos_utilizados (idregistro INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,idmedicamento INT UNSIGNED NULL,idcita INT UNSIGNED NULL,nombre_medicamento VARCHAR(140) NOT NULL,cantidad DECIMAL(10,2) NOT NULL,precio_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,costo_total DECIMAL(10,2) NOT NULL DEFAULT 0,unidad VARCHAR(30) NOT NULL,registrado_por VARCHAR(100) NOT NULL,fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_med_fecha(fecha_registro)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conexion->query("CREATE TABLE IF NOT EXISTS inventario_medicamentos (idmedicamento INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,nombre VARCHAR(140) NOT NULL,marca VARCHAR(100) NULL,presentacion VARCHAR(100) NOT NULL,descripcion TEXT NULL,existencia DECIMAL(10,2) NOT NULL DEFAULT 0,costo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0,unidad VARCHAR(30) NOT NULL DEFAULT 'piezas',existencia_minima DECIMAL(10,2) NOT NULL DEFAULT 1,fecha_caducidad DATE NULL,actualizado TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,creado TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$medicamentosDisponibles=[]; $rMed=$conexion->query("SELECT idmedicamento,nombre,presentacion,existencia,unidad,costo_unitario FROM inventario_medicamentos WHERE existencia>0 ORDER BY nombre"); if($rMed){while($m=$rMed->fetch_assoc()){$medicamentosDisponibles[]=$m;}}
$conexion->query("CREATE TABLE IF NOT EXISTS opiniones_estetica (idopinion INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, idcliente INT UNSIGNED NOT NULL, mascota VARCHAR(120) NOT NULL, calificacion TINYINT UNSIGNED NOT NULL, comentario TEXT NULL, fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_opinion_cliente FOREIGN KEY (idcliente) REFERENCES clientes(idcliente) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conexion->query("ALTER TABLE citas MODIFY estado ENUM('Pendiente','Confirmada','En proceso','Atendida','Cancelada') NOT NULL DEFAULT 'Pendiente'");
$sqlCitas = "SELECT c.*, cl.nombre, cl.apellidos, cl.telefono FROM citas c JOIN clientes cl ON cl.idcliente=c.idcliente";
if ($puesto === 'Estilista') { $sqlCitas .= ' WHERE ' . $esEstetica . " AND c.estado <> 'Atendida'"; }
elseif ($puesto === 'Veterinario') { $sqlCitas .= ' WHERE NOT COALESCE(' . $esEstetica . ", 0) AND c.estado <> 'Atendida'"; }
else { $sqlCitas .= " WHERE c.estado <> 'Atendida'"; }
$sqlCitas .= ' ORDER BY c.fecha_hora ASC';
$citas = $conexion->query($sqlCitas);
$historial = ($puesto === 'Estilista') ? $conexion->query("SELECT c.mascota,c.tipo,c.fecha_hora,c.estado,c.productos_estetica,c.notas_estetica,c.costo_estetica,c.foto_antes,c.foto_despues,cl.nombre,cl.apellidos FROM citas c JOIN clientes cl ON cl.idcliente=c.idcliente WHERE $esEstetica AND c.estado='Atendida' ORDER BY c.fecha_hora DESC LIMIT 50") : false;
$conexion->query("CREATE TABLE IF NOT EXISTS productos_bano_realizados (
 idregistro INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, idproducto INT UNSIGNED NULL, idcita INT UNSIGNED NULL,
 nombre_producto VARCHAR(120) NOT NULL, cantidad DECIMAL(10,2) NOT NULL, unidad VARCHAR(30) NOT NULL,
 registrado_por VARCHAR(100) NOT NULL, fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_prod_bano_fecha(fecha_registro)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$productosRealizados = ($puesto === 'Estilista') ? $conexion->query("SELECT r.*,c.mascota FROM productos_bano_realizados r LEFT JOIN citas c ON c.idcita=r.idcita ORDER BY r.fecha_registro DESC LIMIT 50") : false;
$opiniones = ($puesto === 'Estilista') ? $conexion->query('SELECT o.*,cl.nombre,cl.apellidos FROM opiniones_estetica o JOIN clientes cl ON cl.idcliente=o.idcliente ORDER BY o.fecha DESC LIMIT 30') : false;
$resHoy = ($puesto === 'Estilista') ? $conexion->query("SELECT COUNT(*) AS total FROM citas c WHERE $esEstetica AND DATE(c.fecha_hora)=CURDATE()") : false;
$hoy = ($resHoy instanceof mysqli_result) ? (int)($resHoy->fetch_assoc()['total'] ?? 0) : 0;
$resTerminados = ($puesto === 'Estilista') ? $conexion->query("SELECT COUNT(*) AS total FROM citas c WHERE $esEstetica AND c.estado='Atendida'") : false;
$terminados = ($resTerminados instanceof mysqli_result) ? (int)($resTerminados->fetch_assoc()['total'] ?? 0) : 0;
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Panel de empleado | Patitas</title><link rel="stylesheet" href="estilo.css"><link rel="stylesheet" href="paneles.css">
<style>.stats-est{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px}.stat-est{background:#fff4f8;border:1px solid #f3d2df;border-radius:16px;padding:18px}.stat-est strong{display:block;font-size:25px;color:#a94f76}.photo-field{display:block;margin:8px 0}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:700px}th,td{padding:10px;border-bottom:1px solid #f4d6e2;text-align:left}th{background:#fff3f8;color:#a94f76}.role-tag{display:inline-block;background:#fff0f6;color:#a94f76;padding:7px 12px;border-radius:20px;font-weight:bold}.dashboard-card{margin:20px 0}.dashboard-form textarea{width:100%;padding:10px;border:1px solid #efc4d5;border-radius:10px} 
.stylist-heading{display:flex;align-items:center;justify-content:space-between;gap:18px;margin:30px 0 18px;padding:8px 4px}
.stylist-heading h2{margin:7px 0;color:#a94470;font-size:clamp(1.45rem,3vw,2rem);font-weight:900}
.stylist-heading p{margin:0;color:#927181}
.stylist-paw{width:66px;height:66px;display:grid;place-items:center;border-radius:22px;background:#fff0f6;font-size:34px;box-shadow:0 8px 20px #b94f7c16}
.stylist-menu{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-bottom:34px}
.stylist-tile{position:relative;display:flex;flex-direction:column;align-items:flex-start;min-height:245px;padding:26px 28px;border:1px solid #f3d8e4;border-radius:25px;background:linear-gradient(145deg,#fff 15%,#fff5f9);box-shadow:0 12px 30px rgba(185,79,124,.09);overflow:hidden;transition:transform .2s,box-shadow .2s}
.stylist-tile:after{content:"";position:absolute;width:145px;height:145px;border-radius:50%;right:-48px;top:-54px;background:#fce2ed;opacity:.75}
.stylist-tile:hover{transform:translateY(-5px);box-shadow:0 18px 34px rgba(185,79,124,.16)}
.tile-icon{position:relative;z-index:1;width:58px;height:58px;display:grid;place-items:center;border-radius:18px;background:#ffe8f1;font-size:28px;margin-bottom:15px}
.tile-label{font-size:.68rem;letter-spacing:1.5px;font-weight:900;color:#c47798}
.stylist-tile h2{position:relative;z-index:1;color:#a94470;font-size:1.35rem;margin:7px 0}
.stylist-tile p{position:relative;z-index:1;max-width:390px;margin:0 0 18px;color:#876b7b;line-height:1.65}
.tile-action{position:relative;z-index:1;margin-top:auto;color:#b94f7c;font-weight:900}
.tile-action b{font-size:1.2rem;margin-left:8px}
.tile-inventory .tile-icon{background:#fcefe4}.tile-used .tile-icon{background:#eaf7f5}.tile-calendar .tile-icon{background:#f0edff}
@media(max-width:650px){.stylist-menu{grid-template-columns:1fr}.stylist-tile{min-height:220px}.stylist-heading{align-items:flex-start}.stylist-paw{flex:0 0 56px;width:56px;height:56px}}

.vet-appointments{display:grid;gap:22px;margin-top:18px}.vet-appointment{display:grid;grid-template-columns:minmax(260px,.85fr) minmax(320px,1.15fr);gap:24px;padding:22px;border:1px solid #f0d3df;border-radius:20px;background:linear-gradient(135deg,#fff 65%,#fff6fa);box-shadow:0 8px 24px rgba(169,79,118,.07);align-items:start}.vet-appointment-info{display:flex;gap:18px;align-items:flex-start;min-width:0}.vet-pet-photo{width:150px;height:150px;flex:0 0 150px;object-fit:cover;border-radius:17px;border:1px solid #f0d3df;background:#fff0f6}.vet-photo-placeholder{object-fit:contain;padding:8px}.vet-pet-details{display:grid;gap:5px;min-width:0;overflow-wrap:anywhere}.vet-pet-details strong{color:#634b58}.vet-label{font-size:12px;font-weight:800;color:#a94f76;margin-top:5px}.vet-species{display:inline-block;width:max-content;max-width:100%;padding:4px 10px;border-radius:20px;background:#fff0f6;color:#a94f76;font-size:13px}.vet-appointment-form{padding:16px;border-radius:15px;background:#fff;border:1px solid #f4dce6}.vet-appointment-form label{display:block;margin:10px 0 5px}.vet-appointment-form input,.vet-appointment-form select,.vet-appointment-form textarea{width:100%;box-sizing:border-box}.vet-appointment-form button{margin-top:14px}.vet-no-appointments{padding:18px;background:#fff5f9;border-radius:14px;color:#8b6878}@media(max-width:850px){.vet-appointment{grid-template-columns:1fr}.vet-appointment-info{align-items:flex-start}}@media(max-width:520px){.vet-appointment{padding:14px}.vet-appointment-info{flex-direction:column}.vet-pet-photo{width:120px;height:120px;flex-basis:120px}}
</style></head>
<body><nav class="navbar"><a class="navbar-brand" href="index.html"><img src="pink.jpg" alt="">Patitas ♡</a><a class="nav-link" href="cerrarSesion.php">Cerrar sesión</a></nav>
<main class="dashboard-wrap">
<section class="dashboard-welcome"><div class="welcome-copy"><span class="eyebrow">Panel de trabajo</span><h1>¡Hola, <?=htmlspecialchars($_SESSION['usuario'])?>! 🐾</h1><p>Tu función asignada es: <span class="role-tag"><?=htmlspecialchars($puesto)?></span></p><p style="margin-top:12px"><a class="btn-lightpink" href="archivo_atenciones.php">📁 Documentos de mascotas atendidas</a></p>
<?php if($puesto==='Veterinario'): ?><p>Desde aquí puedes revisar las citas, atender a las mascotas y registrar observaciones de la consulta.</p>
<?php elseif($puesto==='Recepcionista'): ?><p>Desde aquí puedes organizar la atención en recepción, revisar las citas, confirmar horarios y apoyar con el catálogo de productos.</p><?php else: ?><p>Desde aquí puedes revisar las citas de estética, baño y corte, y actualizar el estado del servicio de cada mascota.</p><?php endif; ?>
<a class="btn-lightpink" href="productos.php">Ver catálogo y registrar ventas</a></div><img class="welcome-image" src="cute.webp" alt="Ilustración de mascotas en la veterinaria"></section>
<?php if($puesto==='Recepcionista'): ?>
<section class="dashboard-grid"><article class="dashboard-card"><img class="card-image" src="cutes.png" alt="Mascotas para atención veterinaria"><div class="card-icon">📅</div><h2>Agenda de citas</h2><p>Consulta las citas de los clientes y confirma o cancela las solicitudes.</p><a class="btn-pink" href="#citas">Administrar citas</a><p style="margin-top:12px"><a class="btn-lightpink" href="productos.php">🛒 Vender productos a clientes</a></p><p><a class="btn-lightpink" href="ventas_inventario.php">🧴💊 Vender artículos de baño y medicamentos</a></p></article>
<article class="dashboard-card"><img class="card-image" src="pink.jpg" alt="Mascota y productos de cuidado"><div class="card-icon">📦</div><h2>Registrar productos</h2><p>Agrega artículos al catálogo y actualiza sus existencias.</p><form action="guardarProductos.php" method="POST" class="dashboard-form"><label>Nombre del producto</label><input name="titulo" maxlength="120" required><label>Descripción</label><textarea name="descripcion" rows="2"></textarea><div class="form-two"><div><label>Precio</label><input name="precio" type="number" min="0.01" step="0.01" required></div><div><label>Existencias</label><input name="stock" type="number" min="0" required></div></div><label>Categoría</label><input name="categoria" required><label>Imagen (opcional)</label><input name="imagen"><button class="btn-pink" type="submit">Guardar producto</button></form></article></section>
<?php elseif($puesto==='Veterinario'): ?>
<section class="stylist-heading">
<div><span class="eyebrow">Tu espacio de trabajo</span><h2>¿Qué deseas administrar hoy?</h2><p>Accede a tus consultas, medicamentos y herramientas de atención veterinaria.</p></div>
<div class="stylist-paw">🩺</div>
</section>
<section class="stylist-menu">
<a class="stylist-tile tile-appointments" href="#citas"><span class="tile-icon">🐾</span><span class="tile-label">ATENCIÓN MÉDICA</span><h2>Consultas veterinarias</h2><p>Revisa las citas médicas y registra las observaciones de cada mascota.</p><span class="tile-action">Ver consultas <b>→</b></span></a>
<a class="stylist-tile tile-inventory" href="inventario_medicamentos.php"><span class="tile-icon">💊</span><span class="tile-label">CONTROL DE EXISTENCIAS</span><h2>Inventario de medicamentos</h2><p>Consulta las existencias, registra los medicamentos utilizados y controla sus costos.</p><span class="tile-action">Ver inventario <b>→</b></span></a>
<a class="stylist-tile tile-used" href="inventario_medicamentos.php#usados"><span class="tile-icon">🧾</span><span class="tile-label">REGISTRO DE CONSUMO</span><h2>Medicamentos utilizados</h2><p>Consulta los medicamentos registrados durante las atenciones veterinarias.</p><span class="tile-action">Consultar registro <b>→</b></span></a>
<a class="stylist-tile tile-calendar" href="productos.php"><span class="tile-icon">🛍️</span><span class="tile-label">CATÁLOGO Y VENTAS</span><h2>Venta de productos</h2><p>Consulta el catálogo y registra ventas a los clientes con descuento automático de existencias.</p><span class="tile-action">Vender productos <b>→</b></span></a>
</section>
<?php else: ?>
<section class="stylist-heading">
<div><span class="eyebrow">Tu espacio de trabajo</span><h2>¿Qué deseas administrar hoy?</h2><p>Accede directamente a cada herramienta de estética y cuidado.</p></div>
<div class="stylist-paw">🐾</div>
</section>
<section class="stylist-menu">
<a class="stylist-tile tile-appointments" href="citas_estetica.php">
  <span class="tile-icon">✂️</span><span class="tile-label">AGENDA Y SERVICIOS</span>
  <h2>Citas de estética</h2><p>Organiza los baños, cortes y arreglos. Actualiza el avance de cada servicio.</p><span class="tile-action">Ver citas <b>→</b></span>
</a>
<a class="stylist-tile tile-inventory" href="inventario_bano.php">
  <span class="tile-icon">🧴</span><span class="tile-label">CONTROL DE EXISTENCIAS</span>
  <h2>Inventario de baño</h2><p>Revisa los productos de higiene y consulta las existencias disponibles.</p><span class="tile-action">Ver inventario <b>→</b></span>
</a>
<a class="stylist-tile tile-used" href="productos_bano_realizados.php">
  <span class="tile-icon">🫧</span><span class="tile-label">REGISTRO DE CONSUMO</span>
  <h2>Productos utilizados</h2><p>Consulta los champús, acondicionadores y artículos utilizados en los servicios.</p><span class="tile-action">Consultar registro <b>→</b></span>
</a>
<a class="stylist-tile tile-calendar" href="citas_agendadas_estilista.php">
  <span class="tile-icon">📅</span><span class="tile-label">PROGRAMACIÓN</span>
  <h2>Citas agendadas</h2><p>Consulta de forma rápida los próximos servicios de estética y baño.</p><span class="tile-action">Ver agenda <b>→</b></span>
</a>
</section>
<?php endif; ?>
<?php if($puesto!=='Estilista'): ?>
<section class="dashboard-card" id="citas">
<?php if(!empty($_SESSION['mensaje_vet'])): ?><p style="padding:12px;background:#fff1f6;border-radius:10px;color:#a33"><?=htmlspecialchars($_SESSION['mensaje_vet']); unset($_SESSION['mensaje_vet']);?></p><?php endif; ?>
<h2><?=($puesto==='Veterinario'?'Citas para atención médica':'Control de agenda y recepción')?></h2>
<?php if($puesto==='Veterinario'): ?>
<div class="vet-appointments">
<?php if($citas instanceof mysqli_result && $citas->num_rows): while($c=$citas->fetch_assoc()): ?>
<article class="vet-appointment">
 <div class="vet-appointment-info">
  <?php if(!empty($c['imagen_mascota'])): ?><img class="vet-pet-photo" src="<?=htmlspecialchars($c['imagen_mascota'])?>" alt="Foto de <?=htmlspecialchars($c['mascota'])?>">
  <?php else: ?><img class="vet-pet-photo vet-photo-placeholder" src="cutes.png" alt="Mascota sin fotografía registrada"><?php endif; ?>
  <div class="vet-pet-details">
   <span class="vet-label">Cliente</span><strong><?=htmlspecialchars($c['nombre'].' '.$c['apellidos'])?></strong>
   <span class="vet-label">Teléfono</span><span><?=htmlspecialchars($c['telefono'])?></span>
   <span class="vet-label">Mascota</span><strong><?=htmlspecialchars($c['mascota'])?></strong>
   <span class="vet-label">Especie</span><span class="vet-species"><?=htmlspecialchars(trim((string)($c['especie']??''))!=='' ? $c['especie'] : 'No especificada')?></span>
   <span class="vet-label">Servicio</span><span><?=htmlspecialchars($c['tipo'])?></span>
   <span class="vet-label">Fecha y hora</span><span><?=htmlspecialchars(date('d/m/Y H:i',strtotime($c['fecha_hora'])))?></span>
   <span class="vet-label">Motivo</span><span><?=htmlspecialchars($c['motivo']??'—')?></span>
  </div>
 </div>
 <form action="actualizarCitaEmpleado.php" method="POST" class="dashboard-form vet-appointment-form">
  <input type="hidden" name="idcita" value="<?=(int)$c['idcita']?>"><input type="hidden" name="estado" value="Atendida">
  <label>Diagnóstico / atención realizada</label><textarea name="diagnostico_veterinario" rows="2" placeholder="Describe la consulta o tratamiento" required></textarea>
  <label>Mano de obra / procedimiento veterinario</label>
  <select name="procedimiento_veterinario" class="procedimiento-vet" onchange="actualizarCostoVet(this)" required>
   <option value="" data-costo="">Selecciona el procedimiento</option>
   <option value="Consulta general" data-costo="200">Consulta general · $200.00</option><option value="Revisión médica" data-costo="120">Revisión médica · $120.00</option><option value="Curación de heridas" data-costo="150">Curación de heridas · $150.00</option><option value="Aplicación de vacuna" data-costo="100">Aplicación de vacuna · $100.00</option><option value="Desparasitación" data-costo="100">Desparasitación · $100.00</option><option value="Aplicación de inyección" data-costo="80">Aplicación de inyección · $80.00</option><option value="Limpieza de oídos" data-costo="80">Limpieza de oídos · $80.00</option><option value="Retiro de puntos" data-costo="150">Retiro de puntos · $150.00</option><option value="Control y seguimiento" data-costo="100">Control y seguimiento · $100.00</option><option value="Estudio / valoración" data-costo="180">Estudio / valoración · $180.00</option>
  </select>
  <label>Costo de mano de obra ($)</label><input type="number" name="costo_consulta" min="0" step="0.01" value="0" required oninput="actualizarTotalVet(this.form)">
  <label>Medicamento utilizado (opcional)</label><select name="idmedicamento" onchange="actualizarTotalVet(this.form)"><option value="0">No se utilizó medicamento</option><?php foreach($medicamentosDisponibles as $med): ?><option value="<?=(int)$med['idmedicamento']?>" data-costo="<?=htmlspecialchars((string)$med['costo_unitario'])?>"><?=htmlspecialchars($med['nombre'].' · '.$med['presentacion'].' · Existencia: '.$med['existencia'].' '.$med['unidad'].' · $'.number_format((float)$med['costo_unitario'],2))?></option><?php endforeach; ?></select>
  <label>Cantidad utilizada (artículos)</label><input type="number" name="cantidad_medicamento" min="1" step="1" value="1" placeholder="Ej. 1 artículo" oninput="actualizarTotalVet(this.form)">
  <label>Total de la atención ($)</label><input type="number" class="total-atencion-vet" value="0.00" readonly style="font-weight:bold;background:#fff0f6;color:#a94470">
  <label>Notas y recomendaciones para el cliente</label><textarea name="notas_veterinario" rows="2" placeholder="Cuidados, indicaciones y seguimiento"></textarea>
  <button class="btn-pink" type="submit"><?=!empty($c['servicio_veterinario_publicado'])?'Actualizar y reenviar al cliente':'Enviar atención al cliente ♡'?></button>
 </form>
</article>
<?php endwhile; else: ?><p class="vet-no-appointments">No hay citas registradas.</p><?php endif; ?>
</div>
<script>
function actualizarCostoVet(select){const costo=select.options[select.selectedIndex].dataset.costo;const formulario=select.closest('form');if(costo!==undefined&&costo!=='')formulario.querySelector('[name="costo_consulta"]').value=costo;actualizarTotalVet(formulario)}
function actualizarTotalVet(formulario){const manoObra=parseFloat(formulario.querySelector('[name="costo_consulta"]').value)||0;const medicamento=formulario.querySelector('[name="idmedicamento"]');const opcion=medicamento.options[medicamento.selectedIndex];const precio=parseFloat(opcion?.dataset.costo||0);const cantidad=medicamento.value==='0'?0:Math.max(0,parseInt(formulario.querySelector('[name="cantidad_medicamento"]').value,10)||0);formulario.querySelector('.total-atencion-vet').value=(manoObra+precio*cantidad).toFixed(2)}
document.querySelectorAll('.vet-appointment-form').forEach(f=>actualizarTotalVet(f));
</script>
<?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Cliente</th><th>Teléfono</th><th>Mascota</th><th>Servicio</th><th>Fecha y hora</th><th>Motivo</th><th>Estado y acciones</th></tr></thead><tbody>
<?php if($citas instanceof mysqli_result && $citas->num_rows): while($c=$citas->fetch_assoc()): ?><tr><td><?=htmlspecialchars($c['nombre'].' '.$c['apellidos'])?></td><td><?=htmlspecialchars($c['telefono'])?></td><td><?=htmlspecialchars($c['mascota'])?></td><td><?=htmlspecialchars($c['tipo'])?></td><td><?=htmlspecialchars(date('d/m/Y H:i',strtotime($c['fecha_hora'])))?></td><td><?=htmlspecialchars($c['motivo']??'—')?></td><td><form action="actualizarCitaEmpleado.php" method="POST" class="dashboard-form"><input type="hidden" name="idcita" value="<?=(int)$c['idcita']?>"><select name="estado"><option value="Pendiente">Pendiente</option><option value="Confirmada">Confirmada</option><option value="Cancelada">Cancelada</option></select><button class="btn-pink" type="submit">Actualizar cita</button></form></td></tr><?php endwhile; else: ?><tr><td colspan="7">No hay citas registradas.</td></tr><?php endif; ?>
</tbody></table></div>
<?php endif; ?>
</section>
<?php endif; ?>
</main><footer class="footer">Veterinaria Patitas · Cuidamos con amor ♡</footer></body></html>
