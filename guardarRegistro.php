<?php
require_once 'conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: registro.html');
    exit;
}

$nombre = trim($_POST['nombre'] ?? '');
$apellidos = trim($_POST['apellidos'] ?? '');
$telefono = trim($_POST['telefono'] ?? '');
$correo = trim($_POST['correo'] ?? '');
$direccion = trim($_POST['direccion'] ?? '');
$usuario = trim($_POST['user'] ?? '');
$contrasena = $_POST['contrasena'] ?? '';
$confirmar = $_POST['confirmar'] ?? '';

function volverRegistro(string $mensaje): void {
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><script>alert(' . json_encode($mensaje) . ');location.href="registro.html";</script></html>';
    exit;
}

if (!$nombre || !$apellidos || !$telefono || !$correo || !$direccion || !$usuario || !$contrasena) {
    volverRegistro('Completa todos los campos.');
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    volverRegistro('Escribe un correo electrónico válido.');
}
if (strlen($contrasena) < 8) {
    volverRegistro('La contraseña debe tener al menos 8 caracteres.');
}
if ($contrasena !== $confirmar) {
    volverRegistro('Las contraseñas no coinciden.');
}

try {
    $conexion->begin_transaction();
    $stmt = $conexion->prepare('INSERT INTO clientes (nombre, apellidos, telefono, correo, direccion) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('sssss', $nombre, $apellidos, $telefono, $correo, $direccion);
    $stmt->execute();
    $idCliente = $conexion->insert_id;

    $hash = password_hash($contrasena, PASSWORD_DEFAULT);
    $rol = 'cliente';
    $stmtUsuario = $conexion->prepare('INSERT INTO usuarios (nombreusuario, contrasena, rol, idcliente) VALUES (?, ?, ?, ?)');
    $stmtUsuario->bind_param('sssi', $usuario, $hash, $rol, $idCliente);
    $stmtUsuario->execute();
    $conexion->commit();

    echo '<!doctype html><html lang="es"><meta charset="utf-8"><script>alert("¡Cuenta creada! Ya puedes iniciar sesión.");location.href="inicioS.html";</script></html>';
} catch (mysqli_sql_exception $e) {
    $conexion->rollback();
    volverRegistro('No se pudo crear la cuenta. Verifica que el usuario o correo no estén registrados.');
}
