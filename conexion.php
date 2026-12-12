<?php
$servidor = "localhost";
$basededatos = "veterinaria1";
$usuarioBD = "root";
$passwordBD = ""; // Configuración predeterminada de XAMPP

$conexion = new mysqli($servidor, $usuarioBD, $passwordBD, $basededatos);

if ($conexion->connect_error) {
    die("No se pudo conectar con la base de datos: " . $conexion->connect_error);
}

$conexion->set_charset("utf8mb4");
?>
