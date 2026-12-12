<?php
session_start();
if (($_SESSION['rol'] ?? '') !== 'cliente') {
    header('Location: inicioS.html');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: agendarCita.php');
    exit;
}
if (empty($_SESSION['csrf_citas']) || !hash_equals($_SESSION['csrf_citas'], $_POST['csrf'] ?? '')) {
    header('Location: agendarCita.php?error=seguridad');
    exit;
}
$idCita = filter_input(INPUT_POST, 'idcita', FILTER_VALIDATE_INT);
$idCliente = (int)($_SESSION['idcliente'] ?? 0);
if (!$idCita || !$idCliente) {
    header('Location: agendarCita.php?error=eliminar');
    exit;
}
require_once 'conexion.php';
$stmt = $conexion->prepare('DELETE FROM citas WHERE idcita = ? AND idcliente = ?');
$stmt->bind_param('ii', $idCita, $idCliente);
if ($stmt->execute() && $stmt->affected_rows === 1) {
    header('Location: agendarCita.php?eliminada=1');
} else {
    header('Location: agendarCita.php?error=eliminar');
}
$stmt->close();
$conexion->close();
exit;
