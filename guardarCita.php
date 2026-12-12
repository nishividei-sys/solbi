<?php
session_start();
date_default_timezone_set('America/Mexico_City');
if (($_SESSION['rol'] ?? '') !== 'cliente') { header('Location: inicioS.html'); exit; }
require_once 'conexion.php';
// Compatibilidad con bases de datos creadas antes de habilitar las fotografías.
$columnaFoto = $conexion->query("SHOW COLUMNS FROM citas LIKE 'imagen_mascota'");
if ($columnaFoto && $columnaFoto->num_rows === 0) {
    if (!$conexion->query("ALTER TABLE citas ADD COLUMN imagen_mascota VARCHAR(255) NULL AFTER fecha_solicitud")) {
        error_log('No se pudo preparar la columna imagen_mascota: ' . $conexion->error);
        header('Location: agendarCita.php?error=bd'); exit;
    }
}
$conexion->query("ALTER TABLE citas ADD COLUMN IF NOT EXISTS especie VARCHAR(60) NOT NULL DEFAULT 'No especificada' AFTER mascota");
$id = (int)($_SESSION['idcliente'] ?? 0);
$fecha = $_POST['fecha'] ?? '';
$hora = $_POST['hora'] ?? '';
$mascota = trim($_POST['mascota'] ?? '');
$especie = trim($_POST['especie'] ?? '');
$especiesPermitidas = ['Perro','Gato','Ave','Conejo','Hámster','Pez','Reptil','Otro'];
$raza = trim($_POST['raza'] ?? '');
$tipo = trim($_POST['tipo'] ?? '');
$motivo = trim($_POST['motivo'] ?? '');
if (!$id || !$fecha || !$hora || !$mascota || !in_array($especie, $especiesPermitidas, true) || !$raza || !$tipo) { header('Location: agendarCita.php?error=1'); exit; }
$fechaHora = $fecha . ' ' . $hora . ':00';
// Validar usando la hora local de México, igual que la que el cliente selecciona.
try {
    $fechaSeleccionada = new DateTimeImmutable($fechaHora, new DateTimeZone('America/Mexico_City'));
    $ahoraLocal = new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City'));
    if ($fechaSeleccionada <= $ahoraLocal) {
        header('Location: agendarCita.php?error=fecha');
        exit;
    }
} catch (Exception $e) {
    header('Location: agendarCita.php?error=fecha');
    exit;
}
$imagen = null;
if (isset($_FILES['imagen_mascota']) && $_FILES['imagen_mascota']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['imagen_mascota']['error'] !== UPLOAD_ERR_OK || $_FILES['imagen_mascota']['size'] > 3 * 1024 * 1024) { header('Location: agendarCita.php?error=imagen'); exit; }
    $tmp = $_FILES['imagen_mascota']['tmp_name'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $extensiones = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
    if (!isset($extensiones[$mime]) || @getimagesize($tmp) === false) { header('Location: agendarCita.php?error=imagen'); exit; }
    $carpeta = __DIR__ . '/uploads/mascotas';
    if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true)) { header('Location: agendarCita.php?error=imagen'); exit; }
    $nombreArchivo = bin2hex(random_bytes(16)) . '.' . $extensiones[$mime];
    if (!move_uploaded_file($tmp, $carpeta . '/' . $nombreArchivo)) { header('Location: agendarCita.php?error=imagen'); exit; }
    $imagen = 'uploads/mascotas/' . $nombreArchivo;
}
$s = $conexion->prepare("INSERT INTO citas(idcliente,mascota,especie,raza,tipo,fecha_hora,motivo,estado,imagen_mascota) VALUES(?,?,?,?,?,?,?,'Pendiente',?)");
$s->bind_param('isssssss', $id, $mascota, $especie, $raza, $tipo, $fechaHora, $motivo, $imagen);
if (!$s->execute()) { if ($imagen && is_file(__DIR__ . '/' . $imagen)) unlink(__DIR__ . '/' . $imagen); header('Location: agendarCita.php?error=1'); exit; }
$idcita = $conexion->insert_id;
header('Location: comprobanteCita.php?id=' . $idcita);
exit;
