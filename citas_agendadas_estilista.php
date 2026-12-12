<?php
session_start();
if (!isset($_SESSION['usuario']) || ($_SESSION['rol'] ?? '') !== 'empleado' || ($_SESSION['puesto'] ?? '') !== 'Estilista') {
    header('Location: inicioS.html'); exit;
}
require_once 'conexion.php';
$tipoNormalizado = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(c.tipo,''),'á','a'),'é','e'),'í','i'),'ó','o'),'ñ','n'))";
$esEstetica = "($tipoNormalizado LIKE '%estet%' OR $tipoNormalizado LIKE '%bano%' OR $tipoNormalizado LIKE '%corte%' OR $tipoNormalizado LIKE '%arreglo%')";
$sql = "SELECT c.idcita,c.mascota,c.tipo,c.fecha_hora,c.estado,c.motivo,cl.nombre,cl.apellidos,cl.telefono
        FROM citas c JOIN clientes cl ON cl.idcliente=c.idcliente
        WHERE $esEstetica AND c.estado IN ('Pendiente','Confirmada','En proceso')
        ORDER BY c.fecha_hora ASC";
$citas = $conexion->query($sql);
?>
<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Citas agendadas | Patitas</title><link rel="stylesheet" href="estilo.css"><link rel="stylesheet" href="paneles.css"><style>
body{background:#fffafd}.page-head{max-width:1120px;margin:28px auto 18px;padding:0 20px}.page-head h1{color:#bd4f80}.page-head p{color:#866477}.table-card{max-width:1120px;margin:0 auto 40px;background:#fff;border:1px solid #f4d3e0;border-radius:24px;padding:18px;box-shadow:0 12px 35px #a94f7612}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{padding:12px 10px;border-bottom:1px solid #f4d6e2;text-align:left}th{background:#fff3f8;color:#b64f7b}td{color:#76566a}.back-link{display:inline-block;margin-top:8px;color:#a94f76;font-weight:600;text-decoration:none}.estado{display:inline-block;padding:5px 10px;border-radius:20px;background:#fff0f6;color:#a94f76;font-weight:600}
</style></head><body><nav class="navbar"><a class="navbar-brand" href="Empleados.php"><img src="pink.jpg" alt="">Patitas ♡</a><a class="nav-link" href="cerrarSesion.php">Cerrar sesión</a></nav>
<header class="page-head"><h1>📅 Citas agendadas</h1><p>Aquí aparecen las citas de baño y estética pendientes, confirmadas o en proceso.</p><a class="back-link" href="Empleados.php">← Volver al panel del estilista</a></header>
<main class="table-card"><div class="table-wrap"><table><thead><tr><th>Cliente</th><th>Teléfono</th><th>Mascota</th><th>Servicio</th><th>Fecha y hora</th><th>Motivo</th><th>Estado</th></tr></thead><tbody>
<?php if ($citas instanceof mysqli_result && $citas->num_rows): while ($c=$citas->fetch_assoc()): ?><tr><td><?=htmlspecialchars($c['nombre'].' '.$c['apellidos'])?></td><td><?=htmlspecialchars($c['telefono'] ?? '—')?></td><td><?=htmlspecialchars($c['mascota'])?></td><td><?=htmlspecialchars($c['tipo'])?></td><td><?=htmlspecialchars(date('d/m/Y H:i',strtotime($c['fecha_hora'])))?></td><td><?=htmlspecialchars($c['motivo'] ?? '—')?></td><td><span class="estado"><?=htmlspecialchars($c['estado'])?></span></td></tr><?php endwhile; else: ?><tr><td colspan="7">No hay citas agendadas de estética en este momento.</td></tr><?php endif; ?>
</tbody></table></div></main><footer class="footer">Veterinaria Patitas · Cuidamos con amor ♡</footer></body></html>
