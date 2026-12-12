<?php
session_start();
if (($_SESSION['rol'] ?? '') !== 'administrador') { header('Location: inicioS.html'); exit; }
require_once 'conexion.php';
$id = (int)($_POST['idcita'] ?? 0);
$estado = $_POST['estado'] ?? '';
// El administrador puede organizar la cita, pero NO marcarla como atendida:
// la atención solo se completa desde el panel del veterinario/estilista,
// donde se guarda el documento y se publica para el cliente.
if ($id > 0 && in_array($estado, ['Pendiente', 'Confirmada', 'Cancelada'], true)) {
    $st = $conexion->prepare('UPDATE citas SET estado=? WHERE idcita=?');
    $st->bind_param('si', $estado, $id);
    $st->execute();
}
header('Location: Administrador.php#citas');
exit;
?>