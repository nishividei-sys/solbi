<?php
session_start();
if (($_SESSION['rol'] ?? '') !== 'administrador') { header('Location: inicioS.html'); exit; }
require_once 'conexion.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: Administrador.php'); exit; }
$nombre=trim($_POST['nombre']??''); $apellidos=trim($_POST['apellidos']??''); $telefono=trim($_POST['telefono']??''); $correo=trim($_POST['correo']??''); $direccion=trim($_POST['direccion']??''); $puesto=trim($_POST['puesto']??''); $usuario=trim($_POST['usuario']??''); $pass=$_POST['contrasena']??''; $confirmar=$_POST['confirmar']??'';
if (!$nombre||!$apellidos||!$telefono||!filter_var($correo,FILTER_VALIDATE_EMAIL)||!$direccion||!in_array($puesto,['Veterinario','Recepcionista','Estilista'],true)||!$usuario||strlen($pass)<8||$pass!==$confirmar) { header('Location: Administrador.php?error=datos'); exit; }
try { $conexion->begin_transaction(); $hash=password_hash($pass,PASSWORD_DEFAULT); $s=$conexion->prepare("INSERT INTO usuarios(nombreusuario,contrasena,rol,idcliente) VALUES(?,?,'empleado',NULL)"); $s->bind_param('ss',$usuario,$hash); $s->execute(); $id=$conexion->insert_id; $e=$conexion->prepare('INSERT INTO empleados(idusuario,nombre,apellidos,telefono,correo,direccion,puesto) VALUES(?,?,?,?,?,?,?)'); $e->bind_param('issssss',$id,$nombre,$apellidos,$telefono,$correo,$direccion,$puesto); $e->execute(); $conexion->commit(); header('Location: Administrador.php?creado=1'); }
catch(Throwable $x){$conexion->rollback(); header('Location: Administrador.php?error=duplicado');} exit;
