<?php
session_start();
if (($_SESSION['rol'] ?? '') !== 'cliente') { header('Location: inicioS.html'); exit; }
require_once 'conexion.php';
$idcliente = (int)($_SESSION['idcliente'] ?? 0);
$idcita = (int)($_GET['id'] ?? 0);
$stmt = $conexion->prepare("SELECT c.idcita,c.mascota,c.especie,c.raza,c.tipo,c.fecha_hora,c.motivo,c.estado,c.fecha_solicitud,c.imagen_mascota,cl.nombre,cl.apellidos,cl.telefono FROM citas c INNER JOIN clientes cl ON cl.idcliente=c.idcliente WHERE c.idcita=? AND c.idcliente=? LIMIT 1");
$stmt->bind_param('ii', $idcita, $idcliente);
$stmt->execute();
$cita = $stmt->get_result()->fetch_assoc();
if (!$cita) { http_response_code(404); die('No se encontró el comprobante de esta cita.'); }
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$fecha = date('d/m/Y', strtotime($cita['fecha_hora']));
$hora = date('h:i A', strtotime($cita['fecha_hora']));
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Comprobante de cita | Patitas</title>
<link rel="stylesheet" href="estilo.css"><link rel="stylesheet" href="paneles.css">
<style>
@page{size:auto;margin:8mm}
.comprobante{max-width:620px;margin:22px auto;background:#fff;padding:22px;border:1.5px dashed #e8a9c2;border-radius:14px;box-shadow:0 5px 18px #00000010;font-size:13px}
.comprobante h1{text-align:center;color:#bd668d;font-size:24px;margin:4px 0 8px}
.comprobante h2{text-align:center;font-size:18px;margin:6px 0 14px}
.folio{text-align:center;background:#fff0f6;padding:9px;border-radius:10px;font-weight:bold;margin:12px 0}
.datos{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin:15px 0}
.dato{padding:9px;background:#fff7fa;border-radius:9px;overflow-wrap:anywhere}
.dato small{display:block;color:#80566a;margin-bottom:4px;font-size:11px}
.acciones{display:flex;gap:12px;justify-content:center;margin:16px auto}
.nota{text-align:center;color:#765b68;font-size:12px}
.foto-mascota{display:block;max-width:150px;max-height:130px;object-fit:contain;margin:6px auto;border-radius:10px}
@media(max-width:600px){.datos{grid-template-columns:1fr}.comprobante{margin:10px;padding:15px}}
@media print{body{background:#fff!important}.navbar,.acciones,.no-print{display:none!important}.dashboard-wrap{padding:0!important;margin:0!important}.comprobante{margin:0 auto;padding:15px;box-shadow:none;border:1px dashed #999;max-width:100%;font-size:11px;break-inside:avoid}.comprobante h1{font-size:20px}.comprobante h2{font-size:15px}.datos{gap:6px;margin:10px 0}.dato{padding:7px}.foto-mascota{max-width:110px;max-height:95px}}
</style></head><body>
<main class="dashboard-wrap"><section class="comprobante">
<h1>Veterinaria Patitas 🐾</h1><h2 style="text-align:center">Comprobante de solicitud de cita</h2>
<p class="folio">Folio de cita: PAT-<?=str_pad((string)$cita['idcita'],6,'0',STR_PAD_LEFT)?></p>
<p>Este comprobante confirma que tu solicitud de cita fue registrada en nuestro sistema.</p>
<div class="datos">
<div class="dato"><small>Nombre del cliente</small><strong><?=e($cita['nombre'].' '.$cita['apellidos'])?></strong></div>
<div class="dato"><small>Teléfono</small><strong><?=e($cita['telefono'])?></strong></div>
<div class="dato"><small>Nombre de la mascota</small><strong><?=e($cita['mascota'])?></strong></div>
<div class="dato"><small>Especie</small><strong><?=e($cita['especie'] ?: 'No especificada')?></strong></div>
<div class="dato"><small>Raza</small><strong><?=e($cita['raza'] ?: 'No especificada')?></strong></div>
<div class="dato"><small>Servicio solicitado</small><strong><?=e($cita['tipo'])?></strong></div>
<div class="dato"><small>Fecha</small><strong><?=e($fecha)?></strong></div>
<div class="dato"><small>Hora</small><strong><?=e($hora)?></strong></div>
<div class="dato"><small>Estado</small><strong><?=e($cita['estado'])?></strong></div>
<div class="dato"><small>Fecha de solicitud</small><strong><?=e(date('d/m/Y H:i',strtotime($cita['fecha_solicitud'])))?></strong></div>
</div>
<?php if(!empty($cita['imagen_mascota'])): ?><div class="dato" style="text-align:center;margin-bottom:16px"><small>Fotografía de la mascota</small><img src="<?=e($cita['imagen_mascota'])?>" alt="Fotografía de <?=e($cita['mascota'])?>" class="foto-mascota"></div><?php endif; ?>
<div class="dato"><small>Motivo o comentarios</small><?=nl2br(e($cita['motivo'] ?: 'Sin comentarios'))?></div>
<p class="nota">La cita queda registrada como pendiente hasta que el personal confirme su atención.</p>
</section><div class="acciones"><button class="btn-pink" onclick="window.print()">Imprimir comprobante</button><a class="btn-lightpink" href="agendarCita.php">Volver a mis citas</a></div></main></body></html>
