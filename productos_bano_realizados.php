<?php
session_start();
$rol = $_SESSION['rol'] ?? '';
$puesto = $_SESSION['puesto'] ?? '';
if (!isset($_SESSION['usuario']) || !($rol === 'administrador' || ($rol === 'empleado' && $puesto === 'Estilista'))) {
    http_response_code(403);
    exit('No tienes permiso para acceder.');
}
require_once 'conexion.php';
$volver = ($rol === 'administrador') ? 'Administrador.php' : 'Empleados.php';
$mensaje = '';

// Eliminar un registro de uso y devolver la cantidad al inventario.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar_registro') {
    $idregistro = (int)($_POST['idregistro'] ?? 0);
    if ($idregistro < 1) {
        $mensaje = 'No se recibió un registro válido.';
    } else {
        try {
            $conexion->begin_transaction();
            $buscar = $conexion->prepare('SELECT idproducto, idcita, cantidad FROM productos_bano_realizados WHERE idregistro = ? FOR UPDATE');
            if (!$buscar) throw new Exception('No se pudo preparar la consulta del registro.');
            $buscar->bind_param('i', $idregistro);
            $buscar->execute();
            $registro = $buscar->get_result()->fetch_assoc();
            if (!$registro) throw new Exception('El registro ya no existe o fue eliminado.');

            // Si el producto sigue en inventario, se reintegra la cantidad utilizada.
            if (!empty($registro['idproducto'])) {
                $devolver = $conexion->prepare('UPDATE inventario_bano SET existencia = existencia + ? WHERE idproducto = ?');
                if (!$devolver) throw new Exception('No se pudo preparar la actualización del inventario.');
                $devolver->bind_param('di', $registro['cantidad'], $registro['idproducto']);
                $devolver->execute();
            }

            $borrar = $conexion->prepare('DELETE FROM productos_bano_realizados WHERE idregistro = ?');
            if (!$borrar) throw new Exception('No se pudo preparar la eliminación.');
            $borrar->bind_param('i', $idregistro);
            $borrar->execute();
            // Actualizar automáticamente el detalle y costo de productos de la cita.
            $idcita = (int)($registro['idcita'] ?? 0);
            if ($idcita > 0) {
                $res = $conexion->prepare("SELECT GROUP_CONCAT(CONCAT(nombre_producto, ' (', cantidad, ' ', unidad, ')') ORDER BY idregistro SEPARATOR ', ') AS lista, COALESCE(SUM(costo_total),0) AS total FROM productos_bano_realizados WHERE idcita=?");
                $res->bind_param('i', $idcita); $res->execute(); $datos = $res->get_result()->fetch_assoc();
                $up = $conexion->prepare('UPDATE citas SET productos_estetica=?, costo_productos=? WHERE idcita=?');
                $lista = $datos['lista'] ?? ''; $total = (float)($datos['total'] ?? 0);
                $up->bind_param('sdi', $lista, $total, $idcita); $up->execute();
            }
            $conexion->commit();
            $mensaje = 'Registro eliminado. La cantidad se devolvió al inventario y se actualizó el costo de la cita.';
        } catch (Throwable $e) {
            $conexion->rollback();
            $mensaje = 'No se pudo eliminar el registro: ' . $e->getMessage();
        }
    }
}

$registros = $conexion->query("SELECT r.*, c.mascota FROM productos_bano_realizados r LEFT JOIN citas c ON c.idcita=r.idcita ORDER BY r.fecha_registro DESC LIMIT 300");
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Productos realizados | Patitas</title>
<link rel="stylesheet" href="estilo.css"><link rel="stylesheet" href="paneles.css">
<style>
.wrap{max-width:1100px;margin:35px auto;padding:0 18px}.box{background:white;border:1px solid #f2d5e0;border-radius:20px;padding:22px;box-shadow:0 8px 25px #dc78a01a}.table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{padding:12px;border-bottom:1px solid #f3dce5;text-align:left}th{background:#fff2f7;color:#a94f76}.mensaje{background:#fff1f6;border:1px solid #f2d5e0;border-radius:10px;padding:12px;color:#805065}.btn-delete{display:inline-flex;align-items:center;gap:6px;border:0;border-radius:999px;padding:10px 16px;background:#d94f78;color:#fff;font-weight:700;font-size:14px;cursor:pointer;box-shadow:0 3px 9px #d94f7833;white-space:nowrap}.btn-delete:hover{background:#b93660;transform:translateY(-1px)}.actions-cell{min-width:125px}.actions-cell form{margin:0}.back{display:inline-block;margin:12px 0;color:#a94f76;font-weight:bold}
</style>
</head>
<body>
<nav class="navbar"><a class="navbar-brand" href="<?=htmlspecialchars($volver)?>">🐾 Patitas</a><a class="nav-link" href="<?=htmlspecialchars($volver)?>">Volver al panel</a><a class="nav-link" href="cerrarSesion.php">Cerrar sesión</a></nav>
<main class="wrap"><h1>🛁 Productos realizados</h1><p>Registro de productos utilizados en los baños y servicios de estética.</p>
<?php if ($mensaje !== ''): ?><p class="mensaje"><?=htmlspecialchars($mensaje)?></p><?php endif; ?>
<section class="box"><div class="table-wrap"><table><thead><tr><th>Producto</th><th>Cantidad</th><th>Costo</th><th>Mascota</th><th>Registrado por</th><th>Fecha</th><th>Acciones</th></tr></thead><tbody>
<?php if ($registros instanceof mysqli_result && $registros->num_rows): while ($r = $registros->fetch_assoc()): ?>
<tr>
<td><?=htmlspecialchars($r['nombre_producto'])?></td>
<td><?=htmlspecialchars($r['cantidad'].' '.$r['unidad'])?></td>
<td>$<?=number_format((float)($r['costo_total']??0),2)?></td>
<td><?=htmlspecialchars($r['mascota'] ?: 'Sin cita específica')?></td>
<td><?=htmlspecialchars($r['registrado_por'])?></td>
<td><?=htmlspecialchars(date('d/m/Y H:i', strtotime($r['fecha_registro'])))?></td>
<td class="actions-cell"><form method="post" onsubmit="return confirm('¿Deseas eliminar este registro? Si el producto aún existe en el inventario, se devolverá la cantidad utilizada.');"><input type="hidden" name="accion" value="eliminar_registro"><input type="hidden" name="idregistro" value="<?= (int)$r['idregistro'] ?>"><button class="btn-delete" type="submit">🗑 Eliminar</button></form></td>
</tr>
<?php endwhile; else: ?><tr><td colspan="7">Todavía no hay productos utilizados registrados.</td></tr><?php endif; ?>
</tbody></table></div></section></main></body></html>
