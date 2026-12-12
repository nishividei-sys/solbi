<?php
session_start();
if (($_SESSION['rol'] ?? '') !== 'administrador') { http_response_code(403); exit('Acceso no autorizado.'); }
require_once 'conexion.php';
$col = $conexion->query("SHOW COLUMNS FROM ventas LIKE 'idarticulo'");
if ($col && $col->num_rows === 0) { $conexion->query("ALTER TABLE ventas ADD COLUMN idarticulo INT UNSIGNED NULL AFTER idventa"); }
$idventa = filter_input(INPUT_POST, 'idventa', FILTER_VALIDATE_INT);
if (!$idventa || $idventa < 1) { header('Location: Administrador.php?error=venta#compras'); exit; }
try {
    $conexion->begin_transaction();
    $consulta = $conexion->prepare('SELECT idarticulo, cantidad FROM ventas WHERE idventa = ? FOR UPDATE');
    $consulta->bind_param('i', $idventa); $consulta->execute();
    $venta = $consulta->get_result()->fetch_assoc();
    if (!$venta) throw new Exception('Venta no encontrada.');
    if (!empty($venta['idarticulo'])) {
        $stock = $conexion->prepare('UPDATE articulos SET stock = stock + ? WHERE idarticulo = ?');
        $stock->bind_param('ii', $venta['cantidad'], $venta['idarticulo']); $stock->execute();
    }
    $borrar = $conexion->prepare('DELETE FROM ventas WHERE idventa = ?');
    $borrar->bind_param('i', $idventa); $borrar->execute();
    $conexion->commit();
    header('Location: Administrador.php?venta_eliminada=1#compras'); exit;
} catch (Throwable $e) {
    $conexion->rollback(); error_log('Error al eliminar venta: '.$e->getMessage());
    header('Location: Administrador.php?error=venta#compras'); exit;
}
