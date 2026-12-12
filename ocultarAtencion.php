<?php
session_start();
if (!isset($_SESSION['usuario']) || ($_SESSION['rol'] ?? '') !== 'cliente') {
    header('Location: inicioS.html');
    exit;
}
require_once 'conexion.php';
$idcliente = (int)($_SESSION['idcliente'] ?? 0);
$idcita = (int)($_POST['idcita'] ?? 0);
if ($idcliente < 1 || $idcita < 1 || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: mis_atenciones.php');
    exit;
}
$conexion->query("ALTER TABLE citas ADD COLUMN IF NOT EXISTS oculto_cliente TINYINT(1) NOT NULL DEFAULT 0");
$st = $conexion->prepare("UPDATE citas SET oculto_cliente=1 WHERE idcita=? AND idcliente=? AND (servicio_publicado=1 OR servicio_veterinario_publicado=1)");
$st->bind_param('ii', $idcita, $idcliente);
$st->execute();
$_SESSION['mensaje_atenciones'] = $st->affected_rows > 0
    ? 'La atención se quitó de tu historial. El documento sigue guardado en la veterinaria.'
    : 'No se pudo quitar la atención o ya no está disponible.';
header('Location: mis_atenciones.php');
exit;
?>
