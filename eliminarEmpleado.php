<?php
session_start();
if (!isset($_SESSION['usuario']) || ($_SESSION['rol'] ?? '') !== 'administrador') {
    header('Location: inicioS.html');
    exit;
}
require_once 'conexion.php';

$idusuario = filter_input(INPUT_POST, 'idusuario', FILTER_VALIDATE_INT);
if (!$idusuario || $idusuario <= 0) {
    header('Location: Administrador.php?error=eliminar');
    exit;
}

// Solo permite eliminar cuentas cuyo rol sea empleado.
$stmt = $conexion->prepare("DELETE FROM usuarios WHERE idusuario = ? AND rol = 'empleado'");
$stmt->bind_param('i', $idusuario);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    // La ficha de empleados se elimina automáticamente por la llave foránea ON DELETE CASCADE.
    header('Location: Administrador.php?eliminado=1#empleados');
} else {
    header('Location: Administrador.php?error=eliminar#empleados');
}
exit;
