<?php
session_start();
require_once 'conexion.php';
$rol = $_SESSION['rol'] ?? '';
if (!in_array($rol, ['administrador', 'empleado', 'cliente'], true)) {
    http_response_code(403); exit;
}
$idcita = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$idcita) { http_response_code(400); exit; }
if ($rol === 'cliente') {
    $idcliente = (int)($_SESSION['idcliente'] ?? 0);
    $stmt = $conexion->prepare("SELECT imagen_mascota FROM citas WHERE idcita=? AND idcliente=? LIMIT 1");
    $stmt->bind_param('ii', $idcita, $idcliente);
} else {
    $stmt = $conexion->prepare("SELECT imagen_mascota FROM citas WHERE idcita=? LIMIT 1");
    $stmt->bind_param('i', $idcita);
}
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
if (!$row || empty($row['imagen_mascota'])) { http_response_code(404); exit; }
$relative = str_replace('\\', '/', $row['imagen_mascota']);
// Only serve files inside uploads/mascotas; reject traversal and absolute paths.
if (strpos($relative, 'uploads/mascotas/') !== 0 || strpos($relative, '..') !== false) { http_response_code(404); exit; }
$file = __DIR__ . '/' . $relative;
if (!is_file($file)) { http_response_code(404); exit; }
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
$allowed = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowed, true)) { http_response_code(415); exit; }
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=300');
readfile($file);
