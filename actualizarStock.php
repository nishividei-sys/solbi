<?php
session_start();
if (!isset($_SESSION['usuario']) || ($_SESSION['rol'] ?? '') !== 'administrador') {
    http_response_code(403);
    exit('No tienes permiso para modificar el inventario.');
}
require_once 'conexion.php';

$idarticulo = filter_input(INPUT_POST, 'idarticulo', FILTER_VALIDATE_INT);
$cantidad = filter_input(INPUT_POST, 'cantidad_agregar', FILTER_VALIDATE_INT);

if (!$idarticulo || !$cantidad || $cantidad < 1 || $cantidad > 100000) {
    header('Location: productos.php?stock_error=1');
    exit;
}

$stmt = $conexion->prepare('UPDATE articulos SET stock = stock + ? WHERE idarticulo = ? AND stock = 0');
$stmt->bind_param('ii', $cantidad, $idarticulo);
$stmt->execute();

if ($stmt->affected_rows === 1) {
    header('Location: productos.php?stock_actualizado=1');
} else {
    header('Location: productos.php?stock_error=1');
}
$stmt->close();
exit;
