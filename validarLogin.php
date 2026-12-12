<?php
session_start();
require_once 'conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: inicioS.html');
    exit;
}

$usuario = trim($_POST['usuario'] ?? '');
$contrasena = $_POST['contrasena'] ?? '';
$rolEsperado = $_POST['rol_esperado'] ?? 'cliente';
$rolesPermitidos = ['cliente', 'empleado', 'administrador'];
if (!in_array($rolEsperado, $rolesPermitidos, true)) { header('Location: inicioS.html?error=1'); exit; }
$stmt = $conexion->prepare('SELECT u.nombreusuario, u.contrasena, u.rol, u.idcliente, e.puesto FROM usuarios u LEFT JOIN empleados e ON e.idusuario=u.idusuario WHERE u.nombreusuario = ? LIMIT 1');
$stmt->bind_param('s', $usuario);
$stmt->execute();
$fila = $stmt->get_result()->fetch_assoc();

$valida = false;
if ($fila) {
    $guardada = (string)$fila['contrasena'];
    $valida = password_verify($contrasena, $guardada);
    // Compatibilidad temporal con cuentas antiguas que aún tengan contraseña sin hash.
    if (!$valida && hash_equals($guardada, (string)$contrasena)) {
        $valida = true;
        $nuevoHash = password_hash($contrasena, PASSWORD_DEFAULT);
        $actualizar = $conexion->prepare('UPDATE usuarios SET contrasena = ? WHERE nombreusuario = ?');
        $actualizar->bind_param('ss', $nuevoHash, $usuario);
        $actualizar->execute();
        $actualizar->close();
    }
}

if ($valida && in_array($fila['rol'], $rolesPermitidos, true) && $fila['rol'] === $rolEsperado) {
    session_regenerate_id(true);
    $_SESSION['usuario'] = $fila['nombreusuario'];
    $_SESSION['rol'] = $fila['rol'];
    $_SESSION['idcliente'] = $fila['idcliente'];
    $_SESSION['puesto'] = isset($fila['puesto']) ? ucfirst(mb_strtolower(trim((string)$fila['puesto']), 'UTF-8')) : ''; 

    $destinos = [
        'cliente' => 'Clientes.php',
        'empleado' => 'Empleados.php',
        'administrador' => 'Administrador.php'
    ];
    header('Location: ' . $destinos[$fila['rol']]);
    exit;
}

header('Location: inicioS.html?error=1');
exit;
